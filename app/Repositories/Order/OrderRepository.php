<?php

namespace App\Repositories\Order;

use App\Events\OrderBookUpdated;
use App\Events\WalletUpdated;
use App\Interfaces\Order\OrderRepositoryInterface;
use App\Jobs\Market\MarketCapCalculationJob;
use App\Jobs\Order\CreateOrderJob;
use App\Models\Market\Market;
use App\Models\Order\FuturesContract;
use App\Models\Order\Order;
use App\Repositories\Market\MarketRepository;
use App\Repositories\Wallet\WalletRepository;
use App\Services\Liquidity\Binance\BinanceApi;
use App\Services\MatchingEngine\RustMatchingEngineClient;
use App\Services\MatchingEngine\RustMatchingEngineOrderService;
use App\Services\Order\OrderService;
use App\Services\Wallet\WalletService;
use Auth;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Setting;

class OrderRepository implements OrderRepositoryInterface
{
    public
        $order,
        $market,
        $trigger_price,
        $trigger_condition,
        $walletService,
        $walletRepository,
        $orderService,
        $marketRepository,
        $orderHistoryRepository,
        $user,
        $uuid,
        $type;

    public function __construct(
        ?WalletService $walletService = null,
        ?MarketRepository $marketRepository = null,
        ?WalletRepository $walletRepository = null,
        ?OrderHistoryRepository $orderHistoryRepository = null
    ) {
        // Use dependency injection when available, otherwise create instances
        $this->walletService = $walletService ?? new WalletService();
        $this->marketRepository = $marketRepository ?? new MarketRepository();
        $this->walletRepository = $walletRepository ?? new WalletRepository();
        $this->orderHistoryRepository = $orderHistoryRepository ?? new OrderHistoryRepository();
    }

    public function get($market, $type, $depth = 1000) {

        $maxDepth = 1000;

        if($depth > $maxDepth) {
            $depth = $maxDepth;
        }

        $market = Market::whereName($market)->value('id');

        $orders = Order::groupPrice()->whereMarketId($market);

        if($type == Order::SIDE_BUY)
            $orders->buyLimit();
        else
            $orders->sellLimit();

        $orders->limit($depth);

        $orders->groupBy('price');

        return $orders->get();
    }

    public function findById($uuid) {
        return Order::find($uuid);
    }

    public function store($futures = false)
    {
        $isSwap = request()->get('swap', false);
        $fixedRate = false;

        if($isSwap) {
            // Removed sleep(2) - was causing unnecessary 2-second delay
            if(config('app.fixed_swap')) {
                $fixedRate = true;
            }
        }

        // Set uuid
        $this->setUuid();

        // Set user
        $this->user = Auth::user();

        // Get market by name
        $this->market = $this->marketRepository->get(request()->get('market'));

        // Futures Orders (Market and Limit)
        if($futures) {
            try {
                return DB::transaction(function () {

                    // Get order type
                    $orderType = request()->get('type', 'market');
                    $isMarket = $orderType === FuturesContract::TYPE_MARKET;

                    // Get user wallet
                    $wallet = $this->walletRepository->getWalletByCurrency($this->user->id, $this->market->quote_currency_id);
                    $marketPrice = math_formatter(market_get_stats($this->market->id, 'last'), $this->market->quote_precision);

                    $leverage = request()->get('leverage');
                    $isLong = request()->get('side') == "buy";

                    // For Market orders: use quoteQuantity (margin in quote currency)
                    // For Limit orders: use quantity (margin in quote currency) and price (limit price)
                    // 
                    // Position Size Calculation (Linear USDT-margined contract):
                    // - Margin = user's collateral in quote currency (USDT)
                    // - Position Value = Margin * Leverage
                    // - Position Size (in base currency) = Position Value / Price
                    // - Formula: quantity = (margin * leverage) / price
                    
                    // Get fee rate based on order type (taker for market, maker for limit)
                    $feeRate = $isMarket 
                        ? Setting::get('futures.taker_fee', INITIAL_FUTURES_TAKER_FEE)
                        : Setting::get('futures.maker_fee', INITIAL_FUTURES_MAKER_FEE);
                    
                    if($isMarket) {
                        $size = request()->get('quoteQuantity');
                        // Calculate entry fee from the margin
                        $entryFee = math_percentage($size, $feeRate);
                        // Net margin after fee deduction
                        $netMargin = math_sub($size, $entryFee);
                        // Calculate leveraged position size in base currency using net margin
                        $positionValue = math_multiply($netMargin, $leverage);
                        $amount = math_divide($positionValue, $marketPrice);
                        $orderPrice = $marketPrice;
                    } else {
                        // Limit order: quantity is margin in quote currency, price is limit price
                        $orderPrice = request()->get('price');
                        $size = request()->get('quantity'); // Margin in quote currency
                        // For limit orders, fee is calculated but applied when order is activated
                        $entryFee = math_percentage($size, $feeRate);
                        $netMargin = math_sub($size, $entryFee);
                        // Calculate leveraged position size in base currency using net margin
                        $positionValue = math_multiply($netMargin, $leverage);
                        $amount = math_divide($positionValue, $orderPrice);
                    }

                    // Decrease full amount from balance (includes fee)
                    $this->walletService->decrease($wallet, $size, 'trade');

                    // For Limit orders, lock the balance in pending
                    if(!$isMarket) {
                        $this->walletService->increase($wallet, $size, 'order');
                    }

                    $liquidation_price = liquidation_price_calculate($orderPrice, $leverage, $isLong);

                    $future = new FuturesContract();
                    $future->id = $this->uuid;
                    $future->market_id = $this->market->id;
                    $future->user_id = $this->user->id;
                    $future->price = $orderPrice;
                    $future->quantity = $amount;
                    $future->liquidation_price = $liquidation_price;
                    // Store net margin (after fee deduction) as the working balance
                    $future->balance = $netMargin;
                    $future->leverage = $leverage;
                    $future->is_long = $isLong;
                    $future->base_currency_id = $this->market->base_currency_id;
                    $future->quote_currency_id = $this->market->quote_currency_id;
                    $future->type = $orderType;
                    // Store entry fee and fee rate
                    $future->entry_fee = $entryFee;
                    $future->fee_rate = $feeRate;

                    // Set TP/SL prices if provided
                    $takeProfitPrice = request()->get('take_profit_price', null);
                    $stopLossPrice = request()->get('stop_loss_price', null);

                    if($takeProfitPrice && $takeProfitPrice > 0) {
                        $future->take_profit_price = math_formatter($takeProfitPrice, $this->market->quote_precision);
                    }

                    if($stopLossPrice && $stopLossPrice > 0) {
                        $future->stop_loss_price = math_formatter($stopLossPrice, $this->market->quote_precision);
                    }

                    // Market orders are active immediately, Limit orders are pending
                    if($isMarket) {
                        $future->status = 'active';
                        $future->activated_at = now();

                        // For market orders, validate TP/SL against actual execution price
                        // If TP/SL is invalid, clear it (validation already checked against current price, but double-check here)
                        if(($takeProfitPrice && $takeProfitPrice > 0) || ($stopLossPrice && $stopLossPrice > 0)) {
                            $this->validateTPSLForMarketOrder($future, $orderPrice, $isLong);
                        }
                    } else {
                        $future->status = 'pending';
                    }

                    $future->save();

                    event(new WalletUpdated($wallet));

                    // For Limit orders, try to match immediately if price is favorable
                    if(!$isMarket) {
                        $this->processFuturesLimitOrder($future);
                    }

                    return $this->uuid;

                }, DB_REPEAT_AFTER_DEADLOCK);

            } catch (\Exception $e) {

                // Log error and rollback transaction
                Log::error($e);

                return false;
            }
        }

        // Spot Market Orders
        try {

            return DB::transaction(function() use ($fixedRate) {

                // Create order service instance
                $this->orderService = new OrderService();

                // Get order type
                $this->type = request()->get('type');

                // Get order side
                $side = request()->get('side');

                // Get order stop trigger price and condition // only for stop limit orders
                $this->trigger_price = request()->get('trigger_price', null);
                $this->trigger_condition = Order::STOP_LIMIT_CONDITION_DOWN; //request()->get('trigger_condition', null);

                if(!order_is_stop_limit($this->type)) {
                    $this->trigger_price = null;
                    $this->trigger_condition = null;
                }

                // Get order side
                $buySide = order_is_buy($side);

                // Is sell market order
                $isSellMarket = order_is_sell_market($this->type, $side);

                // Is buy market order
                $isBuyMarket = order_is_buy_market($this->type, $side);

                // Is market order
                $isMarket = order_is_market($this->type);

                // Get quantity
                $quantity = $isBuyMarket
                    ? 0
                    : request()->get('quantity');

                // Get quoteQuantity if order is buy market
                $quoteQuantity = $isBuyMarket
                    ? request()->get('quoteQuantity')
                    : 0;

                // Get price
                $price = $isBuyMarket || $isSellMarket
                    ? 0
                    : request()->get('price');

                $fee_rate = Setting::get('trade.taker_fee', INITIAL_TRADE_TAKER_FEE);

                $fee = 0;

                // Total quantity to decrease
                if($isBuyMarket) {
                    $finalQuantity = $quoteQuantity;
                } else {
                    if($buySide) {
                        $buyTotalAmount = math_multiply($quantity, $price);
                        $fee = math_percentage($buyTotalAmount, $fee_rate);

                        $finalQuantity = math_sum($buyTotalAmount, $fee);
                    } else {
                        $finalQuantity = $quantity;
                    }
                }

                // Get currency side
                $currencySide = $buySide
                    ? $this->market->quote_currency_id
                    : $this->market->base_currency_id;

                // Get user wallet
                $wallet = $this->walletRepository->getWalletByCurrency($this->user->id, $currencySide);

                // Decrease from balance
                $this->walletService->decrease($wallet, $finalQuantity, 'trade');

                // Increase pending balance
                $this->walletService->increase($wallet, $finalQuantity, 'order');

                // Take fee from buy market order
                if($isBuyMarket) {
                    $fee = math_percentage($finalQuantity, $fee_rate);
                    $quoteQuantity = math_sub($quoteQuantity, $fee);
                }

                // Determine order source based on whether Rust engine will be used
                $useRustEngine = RustMatchingEngineClient::shouldUseForMarket($this->market);
                $orderSource = $useRustEngine ? Order::SOURCE_RUST : Order::SOURCE_LIQUIDITY;

                // Model data
                $insert = [
                    'id' => $this->uuid,
                    'user_id' => $this->user->id,
                    'market_id' => $this->market->id,
                    'type' => $this->type,
                    'side' => $side,
                    'initial_quantity' => $quantity,
                    'quantity' => $quantity,
                    'initial_quote_quantity' => $quoteQuantity,
                    'quote_quantity' => $quoteQuantity,
                    'price' => $price,
                    'fee' => $fee,
                    'fee_rate' => $fee_rate,
                    'base_currency_id' => $this->market->base_currency_id,
                    'quote_currency_id' => $this->market->quote_currency_id,
                    'trigger_price' => $this->trigger_price,
                    'trigger_condition' => $this->trigger_condition,
                    'source' => $orderSource,
                    'created_at' => Carbon::now()
                ];

                // Store order
                $this->order = $this->insert($insert);

                // Copy to order history
                $this->orderHistoryRepository->insert($insert);

                // Call wallet updated event
                event(new WalletUpdated($wallet));

                $orderShouldDispatched = true;

                // Check stop limit triggers and process if it matches criteria
                if(order_is_stop_limit($this->type) && !order_limit_should_be_processed($this->order, $this->market->id, $this->trigger_price, $this->trigger_condition)) {
                    $orderShouldDispatched = false;
                }

                // Start matching order in queue
                if($orderShouldDispatched) {

                    // Call orderbook updated
                    if(!order_is_market($this->type)) {
                        event(new OrderBookUpdated([
                            'order' => $this->order->toArray(),
                            'name' => $this->order->market->name,
                            'decimals' => $this->order->market->quote_precision
                        ], 'store'));
                    }
                    
                    // Check if this market should use Rust Matching Engine
                    if ($useRustEngine) {
                        // Use Rust Matching Engine for local matching only
                        $rustOrderService = new RustMatchingEngineOrderService();
                        $rustOrderService->processOrder($this->order);
                    } else {
                        // Use standard Laravel order service (with liquidity provider)
                        // Reuse orderService if already instantiated, otherwise create new
                        if (!$this->orderService) {
                            $this->orderService = new OrderService();
                        }
                        $this->orderService->processOrder($this->order, true, false, $fixedRate);
                    }
                }

                return $this->uuid;

            }, DB_REPEAT_AFTER_DEADLOCK);

        } catch (\Exception $e) {
            // Log error and rollback transaction
            Log::error($e);
            return false;
        }
    }

    public function cancel()
    {
        DB::beginTransaction();

        try {

            // Get order
            $order = $this->findById(request()->get('uuid'));

            $market = $order->market;

            // Set user
            $this->user = $order->user;

            // Get order side
            $buySide = order_is_buy($order->side);

            // Get limit side
            $limitSide = order_is_limit($order->type);

            // Get stop limit side
            $stopLimitSide = order_is_stop_limit($order->type);

            // Get quantity
            $quantity = $order->quantity;

            // Get price
            $price = $order->price;

            // Get currency side
            $currencySide = $buySide ? $order->market->quote_currency_id : $order->market->base_currency_id;

            // Get user wallet and reflect balance
            $wallet = $this->walletRepository->getWalletByCurrency($this->user->id, $currencySide);

            // Get total quantity if order type is limit
            if(($limitSide || $stopLimitSide) && $buySide) {

                $quantity = math_multiply($quantity, $price);

                /*
                 * Revert amount with fee
                 */
                $quantityFee = math_percentage($quantity, $order->fee_rate);
                $quantity = math_sum($quantity, $quantityFee);
            }

            // Decrease pending balance
            $this->walletService->decrease($wallet, $quantity, 'order');

            // Increase from balance
            $this->walletService->increase($wallet, $quantity, 'trade');

            // Call orderbook updated
            event(new OrderBookUpdated([
                'order' => [
                    'id' => $order->id,
                    'side' => $order->side,
                    'type' => $order->type,
                    'price' => $order->price,
                    'quantity' => $order->quantity,
                    'created_at' => '',
                ],
                'name' => $market->name,
                'decimals' => $market->quote_precision
            ], 'cancel'));

            // Wallet Updated
            event(new WalletUpdated($wallet));

            // Calculate Market Cap
            MarketCapCalculationJob::dispatchSync($order->market);

            // Delete order
            $order->removeFromQueue(ORDER_STATUS_CANCELLED);

            // Cancel in external systems
            if (RustMatchingEngineClient::shouldUseForMarket($market)) {
                // Cancel in Rust Matching Engine
                try {
                    $rustOrderService = new RustMatchingEngineOrderService();
                    $rustOrderService->cancelOrder($order);
                } catch (\Exception $e) {
                    Log::error('Error cancelling order in Rust Matching Engine. Order #' . $order->id);
                    Log::error($e);
                }
            } elseif ($order->liquidity_id && !config('app.readonly')) {
                // Cancel in Binance Liquidity
                try {
                    $api = new BinanceApi();
                    $api->cancel($order->market->name, $order->liquidity_id);
                } catch (\Exception $e) {
                    Log::error('Error on cancelling order with Binance Liquidity Module. Order #' . $order->id);
                    Log::error($e);
                }
            }

            // Commit transaction
            DB::commit();

            (new OrderService())->dispatchOrderbookCacheUpdate($market->name);

            return true;

        } catch (\Exception $e) {
            // Log error and rollback transaction
            Log::error($e);
            DB::rollback();

            return false;
        }
    }

    public function cancelFutures()
    {
        DB::beginTransaction();

        try {

            // Get order
            $order = FuturesContract::where('id', request()->get('uuid'))->with(['market', 'user'])->first();

            // If order not found, fail fast
            if (!$order) {
                DB::rollBack();
                return false;
            }

            // Handle pending limit orders (cancel them and release locked balance)
            if ($order->status === 'pending' && $order->type === FuturesContract::TYPE_LIMIT) {
                // Get user wallet
                $wallet = $this->walletRepository->getWalletByCurrency($order->user_id, $order->quote_currency_id);

                // Calculate full refund amount: net margin + entry fee that was deducted
                $entryFee = $order->entry_fee ?? 0;
                $fullRefundAmount = math_sum($order->balance, $entryFee);

                // Release locked balance from order back to trade (full original amount)
                $this->walletService->decrease($wallet, $fullRefundAmount, 'order');
                $this->walletService->increase($wallet, $fullRefundAmount, 'trade');

                // Delete the pending order
                $order->delete();

                event(new WalletUpdated($wallet));

                DB::commit();
                return true;
            }

            // Disallow manual close when order is active and timeline is still active
            $timeframeEnabled = \Setting::get('futures.timeframe_enabled', false);
            $timeframeSeconds = (int) ($order->timeframe_seconds ?? 0);
            if (
                $timeframeEnabled &&
                $order->status === 'active' &&
                $timeframeSeconds > 0 &&
                !is_null($order->activated_at)
            ) {
                $elapsed = Carbon::now()->diffInSeconds($order->activated_at);
                if ($elapsed < $timeframeSeconds) {
                    DB::rollBack();
                    return false; // timeline active: prevent closing
                }
            }

            // Set user
            $this->user = $order->user;

            // Get quantity
            // Note: $order->balance already reflects funding fee deductions from ProcessFundingFeesCommand
            $quantity = $order->balance;

            // Get currency side
            $currencySide = $order->market->quote_currency_id;

            // Get user wallet and reflect balance
            $wallet = $this->walletRepository->getWalletByCurrency($this->user->id, $currencySide);

            $marketPrice = math_formatter(market_get_stats($order->market_id, 'last'), $order->market->quote_precision);

            $pnl = futures_pnl_calculate($order->quantity, $order->price, $marketPrice, $order->leverage, $order->is_long);

            if($pnl <= -100) {
                throw new \Exception("PNL is equal to -100 or more so position already should be liquidated");
            }

            // Calculate PnL amount based on current balance (which includes funding fee deductions)
            $pnlAmount = abs(math_percentage($order->balance, $pnl));

            // Calculate released amount: balance + PnL (or balance - PnL if negative)
            // Since balance already includes funding fee deductions, releasedAmount correctly reflects funding fees
            if($pnl >= 0) {
                $releasedAmount = math_sum($order->balance, $pnlAmount);
            } else {
                $releasedAmount = math_sub($order->balance, $pnlAmount);
            }

            // Apply exit fee (closing fee) - use taker fee rate for closing
            $exitFeeRate = Setting::get('futures.taker_fee', INITIAL_FUTURES_TAKER_FEE);
            $exitFee = math_percentage($releasedAmount, $exitFeeRate);
            $releasedAmountAfterFee = math_sub($releasedAmount, $exitFee);

            // Ensure released amount doesn't go negative
            if(math_compare($releasedAmountAfterFee, 0) < 0) {
                $releasedAmountAfterFee = 0;
                $exitFee = $releasedAmount;
            }

            // Update wallet with released amount after exit fee
            $this->walletService->increase($wallet, $releasedAmountAfterFee, 'trade');

            // If profitable, add realized PnL (in USD) to user's cumulative earnings
            if ($pnl > 0 && $pnlAmount > 0) {
                $currencyRepo = new \App\Repositories\Currency\CurrencyRepository();
                $quoteCurrency = $currencyRepo->get($order->market->quote_currency_id);
                if ($quoteCurrency) {
                    $usdPrice = $currencyRepo->currencyPriceInUsd($quoteCurrency);
                    $pnlUsd = math_multiply($pnlAmount, $usdPrice);
                    $user = $order->user()->lockForUpdate()->first();
                    $current = $user->cumulative_earnings_usd ?? '0';
                    $user->cumulative_earnings_usd = math_sum($current, $pnlUsd);
                    $user->save();
                }
            }

            // Wallet Updated
            event(new WalletUpdated($wallet));

            $order->released_amount = $releasedAmountAfterFee;
            $order->exit_fee = $exitFee;
            $order->status = "closed";
            $order->pnl = $pnl;
            $order->save();

            // Commit transaction
            DB::commit();

            return true;

        } catch (\Exception $e) {
            // Log error and rollback transaction
            Log::error($e);
            DB::rollback();

            return false;
        }
    }

    public function insert($insert) {

        Order::insert($insert);

        return $this->findById($this->uuid);
    }

    public function getMatchedOrder($type, $side, $market, $price) {
        return Order::matchOpposite($type, $side, $price)->whereMarketId($market)->processable()->oldest()->lockForUpdate()->first();
    }

    public function getFixedOrder($quantity, $price, $side) {

        $cursorOrder = new Order();
        $cursorOrder->quantity = $quantity;
        $cursorOrder->price = $price;
        $cursorOrder->fee_rate = 0;
        $cursorOrder->side = $side;
        $cursorOrder->type = Order::TYPE_LIMIT;

        return $cursorOrder;
    }

    public function lockOrder(Order $order) {
        $order->locked = true;
        $order->update();
    }

    public function unlockOrder(Order $order) {
        $order->locked = false;
        $order->update();
    }

    public function open($market = false) {

        $orders = Order::processable()->where('user_id', auth()->id());

        if($market) {
            $market = Market::whereName($market)->value('id');
            $orders->whereMarketId($market);
        }

        $orders->has('market')->with('market.baseCurrency')->with('market.quoteCurrency');

        return $orders->get();
    }

    public function openFutures($market = false) {

        $orders = FuturesContract::where('user_id', auth()->id());

        if($market) {
            $market = Market::whereName($market)->value('id');
            $orders->whereMarketId($market);
        }

        // Include only active and scheduled positions (not pending limit orders)
        $orders->whereIn('status', ['active', 'scheduled']);

        $orders->has('market')->with('market.baseCurrency')->with('market.quoteCurrency');

        return $orders->get();
    }

    /**
     * Get pending Futures Limit orders (Open Orders)
     *
     * @param bool|string $market
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function openFuturesOrders($market = false) {

        $orders = FuturesContract::where('user_id', auth()->id());

        if($market) {
            $market = Market::whereName($market)->value('id');
            $orders->whereMarketId($market);
        }

        // Include only pending limit orders
        $orders->where('status', 'pending')
               ->where('type', FuturesContract::TYPE_LIMIT);

        $orders->has('market')->with('market.baseCurrency')->with('market.quoteCurrency');

        return $orders->get();
    }

    public function setUuid() {
        // Set order uuid
        $this->uuid = generate_uuid();
    }

    public function triggerStopLimitMatchedOrders($price) {

        $orders = Order::stopLimit()->oldest()->matchByStopLimitCondition($price)->lockForUpdate();

        return $orders->cursor();
    }

    /**
     * Process Futures Limit Order - check if it can be executed
     *
     * @param FuturesContract $future
     * @return bool
     */
    public function processFuturesLimitOrder(FuturesContract $future) {
        // Load market relationship if not already loaded
        if(!$future->relationLoaded('market')) {
            $future->load('market');
        }

        $marketPrice = math_formatter(market_get_stats($future->market_id, 'last'), $future->market->quote_precision);

        $canExecute = false;

        // Buy limit orders execute when market price <= limit price
        // Sell limit orders execute when market price >= limit price
        if($future->is_long) {
            // Long position (buy) - execute when market price <= limit price
            $canExecute = $marketPrice <= $future->price;
        } else {
            // Short position (sell) - execute when market price >= limit price
            $canExecute = $marketPrice >= $future->price;
        }

        if($canExecute) {
            // Execute the limit order
            $this->executeFuturesLimitOrder($future, $marketPrice);
            return true;
        }

        return false;
    }

    /**
     * Execute a Futures Limit Order
     *
     * @param FuturesContract $future
     * @param float $executionPrice
     * @return void
     */
    private function executeFuturesLimitOrder(FuturesContract $future, $executionPrice) {
        DB::transaction(function() use ($future, $executionPrice) {
            // Recalculate quantity based on execution price
            // Position Size = (Margin * Leverage) / Price
            $size = $future->balance;
            $positionValue = math_multiply($size, $future->leverage);
            $amount = math_divide($positionValue, $executionPrice);

            // Recalculate liquidation price with execution price
            $liquidation_price = liquidation_price_calculate($executionPrice, $future->leverage, $future->is_long);

            // Update the future contract
            $future->price = $executionPrice;
            $future->quantity = $amount;
            $future->liquidation_price = $liquidation_price;
            $future->status = 'active';
            $future->activated_at = now();
            $future->save();

            // Release locked balance from order back to trade
            $wallet = $this->walletRepository->getWalletByCurrency($future->user_id, $future->quote_currency_id);
            $this->walletService->decrease($wallet, $size, 'order');

            event(new WalletUpdated($wallet));
        });
    }

    /**
     * Validate TP/SL for market orders after execution
     * Market orders execute at current market price, so we validate TP/SL against actual entry price
     *
     * @param FuturesContract $future
     * @param float $entryPrice
     * @param bool $isLong
     * @return void
     */
    private function validateTPSLForMarketOrder(FuturesContract $future, $entryPrice, $isLong)
    {
        $takeProfitPrice = $future->take_profit_price;
        $stopLossPrice = $future->stop_loss_price;

        // Validate Take Profit
        if ($takeProfitPrice && $takeProfitPrice > 0) {
            if ($isLong) {
                // Long position: TP should be above entry price
                if (math_compare($takeProfitPrice, $entryPrice) <= 0) {
                    // Invalid TP - clear it
                    $future->take_profit_price = null;
                    Log::warning("Invalid TP price for market order - cleared", [
                        'future_id' => $future->id,
                        'tp_price' => $takeProfitPrice,
                        'entry_price' => $entryPrice
                    ]);
                }
            } else {
                // Short position: TP should be below entry price
                if (math_compare($takeProfitPrice, $entryPrice) >= 0) {
                    // Invalid TP - clear it
                    $future->take_profit_price = null;
                    Log::warning("Invalid TP price for market order - cleared", [
                        'future_id' => $future->id,
                        'tp_price' => $takeProfitPrice,
                        'entry_price' => $entryPrice
                    ]);
                }
            }
        }

        // Validate Stop Loss
        if ($stopLossPrice && $stopLossPrice > 0) {
            if ($isLong) {
                // Long position: SL should be below entry price
                if (math_compare($stopLossPrice, $entryPrice) >= 0) {
                    // Invalid SL - clear it
                    $future->stop_loss_price = null;
                    Log::warning("Invalid SL price for market order - cleared", [
                        'future_id' => $future->id,
                        'sl_price' => $stopLossPrice,
                        'entry_price' => $entryPrice
                    ]);
                }
            } else {
                // Short position: SL should be above entry price
                if (math_compare($stopLossPrice, $entryPrice) <= 0) {
                    // Invalid SL - clear it
                    $future->stop_loss_price = null;
                    Log::warning("Invalid SL price for market order - cleared", [
                        'future_id' => $future->id,
                        'sl_price' => $stopLossPrice,
                        'entry_price' => $entryPrice
                    ]);
                }
            }
        }

        // Validate TP and SL don't conflict
        if ($takeProfitPrice && $stopLossPrice &&
            $takeProfitPrice > 0 && $stopLossPrice > 0) {
            if ($isLong) {
                // Long: TP > entry > SL
                if (math_compare($takeProfitPrice, $stopLossPrice) <= 0) {
                    // Conflict - clear both
                    $future->take_profit_price = null;
                    $future->stop_loss_price = null;
                    Log::warning("TP/SL conflict for market order - cleared both", [
                        'future_id' => $future->id,
                        'tp_price' => $takeProfitPrice,
                        'sl_price' => $stopLossPrice
                    ]);
                }
            } else {
                // Short: SL > entry > TP
                if (math_compare($stopLossPrice, $takeProfitPrice) <= 0) {
                    // Conflict - clear both
                    $future->take_profit_price = null;
                    $future->stop_loss_price = null;
                    Log::warning("TP/SL conflict for market order - cleared both", [
                        'future_id' => $future->id,
                        'tp_price' => $takeProfitPrice,
                        'sl_price' => $stopLossPrice
                    ]);
                }
            }
        }
    }

    public function storeSwap() {



    }
}
