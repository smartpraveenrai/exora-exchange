<?php

namespace App\Services\Order;

use App\Events\OrderBookUpdated;
use App\Events\WalletUpdated;
use App\Jobs\Market\MarketCapCalculationJob;
use App\Jobs\Order\CreateOrderJob;
use App\Models\Order\Order;
use App\Repositories\Order\OrderRepository;
use App\Services\Liquidity\Binance\BinanceApi;
use App\Services\Transaction\TransactionService;
use App\Services\Wallet\WalletService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Setting;

class OrderService {

    // fields properties
    protected $process_id, $market, $order, $cursorOrder, $cursorQuantity, $cursorFill, $cursorRemaining, $totalRemaining, $quickFill, $fee, $cursorFee, $stopMatching, $isBuyMarket, $initialQuantity;

    // service properties
    public $transactionService;
    public $walletService;

    // field arrays
    public $transactions = [];

    // Pending events for batch dispatch
    protected $pendingOrderBookEvents = [];
    protected $pendingWalletEvents = [];

    private $orderRepository;

    public function __construct(
        ?OrderRepository $orderRepository = null,
        ?WalletService $walletService = null
    ) {
        $this->orderRepository = $orderRepository ?? new OrderRepository();
        $this->walletService = $walletService ?? new WalletService();
    }

    /**
     * Process match orders.
     * Optimized: Uses iterative loop instead of recursion, reduced refresh calls,
     * batched event dispatching, and async job dispatch.
     *
     * @param $order
     * @return bool
     */
    public function processOrder(Order $order, $firstLoop = false, $withoutAdjust = false, $isSwap = false) {

        // Reset pending events for this order processing session
        $this->pendingOrderBookEvents = [];
        $this->pendingWalletEvents = [];
        
        // order that needs to be executed
        $this->order = $order;

        // If order is buy market
        $this->isBuyMarket = order_is_buy_market($this->order->type, $this->order->side);

        // Triggered Field
        $triggeredField = $this->isBuyMarket ? 'quote_quantity' : 'quantity';

        // Initial amount
        $this->initialQuantity = $this->order->{$triggeredField};

        // define initial order quantity
        $this->cursorRemaining = $this->totalRemaining = $this->initialQuantity;

        // assign transactions service (reuse if already created)
        if (!$this->transactionService) {
            $this->transactionService = new TransactionService();
        }

        // generate process id
        $this->process_id = Str::uuid();
        
        $this->stopMatching = false;
        $isFirstIteration = $firstLoop;
        $marketCapCalculated = false;

        // Iterative loop instead of recursion for better performance
        while (!$this->stopMatching) {
            try {
                // Find order with best rate
                $this->prepareOrderCursor($isSwap);

                // If order not found stop processing
                if(!$this->cursorOrder) {
                    if(!order_is_limit($this->order->type)) {
                        $this->revertPending();
                    } elseif($isFirstIteration && !$withoutAdjust) {
                        $this->adjustFee();
                    }

                    $this->stopMatching = true;
                    break;
                }

                // Calculate Market Cap only once per order (async dispatch)
                if (!$marketCapCalculated) {
                    MarketCapCalculationJob::dispatch($this->order->market)->onQueue('low');
                    $marketCapCalculated = true;
                }

                // Get current matched order quantity
                $this->cursorQuantity = $this->cursorOrder->quantity;

                // Check if the order will be filled immediately or partially
                if($this->isBuyMarket) {
                    $this->quickFill = $this->cursorQuantity >= math_divide($this->cursorRemaining, $this->cursorOrder->price);
                } else {
                    $this->quickFill = $this->cursorQuantity >= $this->cursorRemaining;
                }

                // Filled amount in quote currency
                if($this->isBuyMarket) {
                    $cursorFill = $this->quickFill ? math_divide($this->cursorRemaining, $this->cursorOrder->price) : $this->cursorOrder->quantity;
                } else {
                    $cursorFill = $this->quickFill ? $this->cursorRemaining : $this->cursorOrder->quantity;
                }

                $isOrderPriceGreater = $this->order->price > $this->cursorOrder->price;

                // Spent amount in base currency
                if($this->isBuyMarket) {
                    $convertedFill = $this->quickFill ? $this->totalRemaining : math_multiply($this->cursorOrder->quantity, $this->cursorOrder->price);
                } else {
                    $convertedFill = $this->quickFill ? $this->totalRemaining : $this->cursorOrder->quantity;
                }

                // Decrease filled amount
                $this->cursorRemaining = math_sub($this->cursorRemaining, $convertedFill);
                $this->totalRemaining = math_sub($this->totalRemaining, $convertedFill);

                // Decrease quantity of order (database update)
                $this->order->decrementField($triggeredField, $convertedFill);
                
                // Update local model value to avoid refresh
                $this->order->{$triggeredField} = math_sub($this->order->{$triggeredField}, $convertedFill);

                // Decrease fee
                if($this->isBuyMarket) {
                    $fee = math_percentage($convertedFill, $this->order->fee_rate);
                    $this->order->decrementField('fee', $fee);
                    $this->order->fee = math_sub($this->order->fee, $fee);
                }

                // Decrease filled quantity of matched order
                if($this->cursorOrder->id) {
                    $this->cursorOrder->decrementField('quantity', $cursorFill);
                    $this->cursorOrder->quantity = math_sub($this->cursorOrder->quantity, $cursorFill);
                } else {
                    $this->cursorOrder->quantity = math_sub($this->cursorOrder->quantity, $cursorFill);
                }

                // Queue orderbook events for batch dispatch
                $this->pendingOrderBookEvents[] = [
                    'order' => $this->order->toArray(),
                    'name' => $this->order->market->name,
                    'decimals' => $this->order->market->quote_precision,
                    'type' => 'update',
                    'quantity' => $convertedFill
                ];

                if($this->cursorOrder->id) {
                    $this->pendingOrderBookEvents[] = [
                        'order' => $this->cursorOrder->toArray(),
                        'name' => $this->cursorOrder->market->name,
                        'decimals' => $this->cursorOrder->market->quote_precision,
                        'type' => 'update',
                        'quantity' => $cursorFill
                    ];
                }

                // Process order transaction
                $this->transactionService->process([
                    'process_id' => $this->process_id,
                    'order' => $this->order,
                    'matched_order' => $this->cursorOrder,
                    'filled_quantity' => $convertedFill,
                    'cursor_quantity' => $cursorFill,
                    'triggeredField' => $triggeredField,
                    'initialQuantity' => $this->initialQuantity,
                    'is_order_price_greater' => $isOrderPriceGreater,
                    'cursor_remaining' => $this->cursorRemaining
                ]);

                // Check if we should continue matching
                if (!$this->processMatching()) {
                    if ($this->isBuyMarket) {
                        $this->revertPendingFee();
                    }
                    $this->stopMatching = true;
                }

                $isFirstIteration = false;

            } catch (\Exception $e) {
                Log::error($e);
                $this->revertPending();
                $this->dispatchPendingEvents();
                return false;
            }
        }

        // Dispatch all pending events at once
        $this->dispatchPendingEvents();
        $this->dispatchOrderbookCacheUpdate($this->order->market->name);
        
        return true;
    }
    
    /**
     * Dispatch all pending orderbook events in batch
     */
    protected function dispatchPendingEvents() {
        foreach ($this->pendingOrderBookEvents as $eventData) {
            event(new OrderBookUpdated([
                'order' => $eventData['order'],
                'name' => $eventData['name'],
                'decimals' => $eventData['decimals']
            ], $eventData['type'], $eventData['quantity']));
        }
        $this->pendingOrderBookEvents = [];
    }

    /**
     * Get the next found order by criteria.
     *
     * @return Order $cursorOrder
     */
    private function prepareOrderCursor($swapFixed = false) {

        if($swapFixed) {

            $quantity = $this->order->side == 'buy' ? $this->order->quote_quantity : $this->order->quantity;
            $side = $this->order->side == 'buy' ? 'sell' : 'buy';

            $this->cursorOrder = $this->orderRepository->getFixedOrder($quantity, market_get_stats($this->order->market->id, 'last'), $side);

        } else {
            $this->cursorOrder = $this->orderRepository->getMatchedOrder(
                $this->order->type,
                $this->order->side,
                $this->order->market->id,
                $this->order->price
            );
        }

        // If cursor order not found, then try to get it from the liquidity
        if(!$this->cursorOrder) {
            $liquidityOrder = null;
            $liquidityOrderSide = Order::SIDE_BUY;
            $liquidityEnabled = false;

            if(order_is_buy($this->order->side)) {

                $liquidity = Cache::get("markets_liquidity.{$this->order->market->name}.asks");

                if($liquidity && is_object($liquidity) && $liquidity->count()) {
                    $liquidityEnabled = true;
                }

		        if($liquidity) {
                    if(order_is_limit($this->order->type) && $this->order->price) {
                        $liquidityOrder = $liquidity->where('price', '<=', $this->order->price)->sortBy('price')->first();
                    } else {
                        $liquidityOrder = $liquidity->sortBy('price')->first();
                    }
                }

                $liquidityOrderSide = Order::SIDE_SELL;


            } else {

                $liquidity = Cache::get("markets_liquidity.{$this->order->market->name}.bids");

                if($liquidity && is_object($liquidity) && $liquidity->count()) {
                    $liquidityEnabled = true;
                }

                if($liquidity) {

                    if (order_is_limit($this->order->type) && $this->order->price) {
                        $liquidityOrder = $liquidity->where('price', '>=', $this->order->price)->sortByDesc('price')->first();
                    } else {
                        $liquidityOrder = $liquidity->sortByDesc('price')->first();
                    }

                }
            }

            if($liquidityOrder) {
                $this->cursorOrder = new Order();
                $this->cursorOrder->quantity = $liquidityOrder['quantity'];
                $this->cursorOrder->price = $liquidityOrder['price'];
                $this->cursorOrder->fee_rate = 0;
                $this->cursorOrder->side = $liquidityOrderSide;
                $this->cursorOrder->type = Order::TYPE_LIMIT;
            }

            // Send request to Binance to create an order
            if($liquidityEnabled && $liquidityOrder && !config('app.readonly')) {
                try {
                    $api = new BinanceApi();

                    if ($this->order->side == Order::SIDE_SELL) {

                        if($this->order->type == Order::TYPE_MARKET) {
                            $order = $api->marketSell($this->order->market->name, $this->order->quantity);
                        } else {
                            $order = $api->sell($this->order->market->name, $this->order->quantity, $this->order->price);
                        }

                    } else {

                        if($this->order->type == Order::TYPE_MARKET) {
                            $order = $api->marketBuy($this->order->market->name, $this->order->quote_quantity, ['isQuoteOrder' => true]);
                        } else {
                            $order = $api->buy($this->order->market->name, $this->order->quantity, $this->order->price);
                        }
                    }

                    if (isset($order['orderId'])) {
                        $this->order->liquidity_id = $order['orderId'];
                        $this->order->update();
                    }
                } catch (\Exception $e) {
                    Log::error('Error on matching order with Binance Liquidity Module.  Order #' . $this->order->id);
                    Log::error($e);
                }
            }
        }
    }

    /**
     * Check if order process is executable
     *
     * @return boolean
     */
    private function processMatching() {
        return $this->cursorRemaining > 0;
    }

    /**
     * Revert pending order balance to the wallet balance
     */
    private function revertPending() {

        $fee = 0;

        $revertedWallet = order_is_buy($this->order->side) ? $this->order->walletQuote : $this->order->walletBase;

        if(order_is_buy($this->order->side)) {
            $fee = $this->order->fee;
        }

        $this->walletService->revert($revertedWallet, $this->cursorRemaining, 'order', $fee);
        $this->order->delete();

        // Wallet Updated
        event(new WalletUpdated($revertedWallet));
    }

    /**
     * Revert pending fee for buy market order
     */
    private function revertPendingFee() {

        $wallet = $this->order->walletQuote;
        $fee = $this->order->fee;
        $this->walletService->revert($wallet, $fee, 'order');

        // Wallet Updated
        event(new WalletUpdated($wallet));
    }

    /**
     * @param $market_id
     */
    public function processStopLimitOrders($market_id) {

        // Get last price
        $last_price = market_get_stats($market_id, 'last');

        // Get matched stop limit orders
        $orders = $this->orderRepository->triggerStopLimitMatchedOrders($last_price);

        // Collect events for batch dispatch
        $pendingEvents = [];

        // Iterate Limit Orders
        foreach ($orders as $order) {

            // Update type to limit order
            $order->update([
                'type' => Order::TYPE_LIMIT
            ]);

            // Start matching orders (async dispatch for better performance)
            CreateOrderJob::dispatch($order)->onQueue('orders');

            // Queue orderbook event
            $pendingEvents[] = [
                'order' => $order->toArray(),
                'name' => $order->market->name,
                'decimals' => $order->market->quote_precision
            ];
        }

        // Dispatch all events after processing
        foreach ($pendingEvents as $eventData) {
            event(new OrderBookUpdated($eventData, 'store'));
        }
    }

    /*
     * Set maker fee instead of taker fee if user shares liquidity
     */
    public function adjustFee() {

        $fee_rate = Setting::get('trade.maker_fee', INITIAL_TRADE_MAKER_FEE);
        $this->order->fee_rate = $fee_rate;
        $this->order->update();

        if(!order_is_buy($this->order->side)) {
            return true;
        }

        $wallet = $this->order->walletQuote;

        $orderMakerFee = math_percentage(math_multiply($this->order->quantity, $this->order->price), $fee_rate);

        $feeDifference = math_sub($this->order->fee, $orderMakerFee);

        $this->order->fee = $feeDifference;
        $this->order->update();

        // Increase wallet balance
        $this->walletService->increase($wallet, $feeDifference, 'trade');

        // Increase wallet pending balance
        $this->walletService->decrease($wallet, $feeDifference, 'order');

        // Wallet Updated
        event(new WalletUpdated($wallet));
    }

    public function dispatchOrderbookCacheUpdate($market) {
        Cache::put("bidsModelCache.$market.updated", true);
        Cache::put("asksModelCache.$market.updated", true);
    }
}
