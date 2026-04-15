<?php

namespace App\Console\Commands\Market;

use App\Models\Market\Market;
use App\Models\Order\Order;
use App\Repositories\Order\OrderRepository;
use App\Services\Broadcasting\PersistentBroadcaster;
use App\Services\Liquidity\Binance\BinanceApi;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * MarketLiquidityPersistentCommand
 *
 * Same as MarketLiquidityCommand but uses persistent HTTP connection
 * to Soketi instead of Laravel's event system.
 *
 * Benefits:
 * - No queue overhead
 * - Persistent HTTP connection (TCP keep-alive)
 * - Batched broadcasts
 * - ~10x lower latency
 */
class MarketLiquidityPersistentCommand extends Command
{
    protected $signature = 'market:run-liquidity-persistent {market}
                            {--batch-size=10 : Number of events to batch together}
                            {--flush-interval=300 : Flush interval in milliseconds}';

    protected $description = 'Run market liquidity with persistent Soketi connection (no queue)';

    protected $firstStart = true;
    protected PersistentBroadcaster $broadcaster;

    public function handle($market = null)
    {
        if (!$market) {
            $market = $this->argument('market');
        }

        $model = Market::whereName($market)->first();

        if (!$model) {
            $this->error("Market {$market} not found");
            return;
        }

        $batchSize = (int) $this->option('batch-size');
        $flushInterval = (int) $this->option('flush-interval');

        $this->info("Starting persistent liquidity for {$market}...");
        $this->info("Batch size: {$batchSize}, Flush interval: {$flushInterval}ms");

        // Initialize persistent broadcaster
        $this->broadcaster = new PersistentBroadcaster($batchSize, $flushInterval);

        $marketName = market_sanitize($market);
        $binanceApi = new BinanceApi();
        $orderRepository = new OrderRepository();

        $ticketIncrement = 1;
        $statsLogInterval = 0;

        // Register shutdown handler
        register_shutdown_function(function () {
            $this->broadcaster->flush();
            $stats = $this->broadcaster->getStats();
            $this->info("Final stats: " . json_encode($stats));
        });

        try {
            // Stream Orderbook
            $binanceApi->depthStream($marketName, function ($data, $symbol, $bidsCollection, $asksCollection) use ($model, $market, $orderRepository, &$ticketIncrement, &$statsLogInterval) {

                if ($ticketIncrement > 10) $ticketIncrement = 1;
                $ticketIncrement++;

                if ($ticketIncrement % 3 == 0) {
                    $this->processOrderBook($model, $market, $orderRepository, $bidsCollection, $asksCollection);
                }

                // Log stats periodically
                $statsLogInterval++;
                if ($statsLogInterval >= 500) {
                    $stats = $this->broadcaster->getStats();
                    $this->info("Broadcaster stats: " . json_encode($stats));
                    $statsLogInterval = 0;
                }
            });

            $marketsBuyTrades = 0;
            $marketsSellTrades = 0;
            $trigerredTime = 0;

            // Stream Trade Orders
            $binanceApi->tradeStream($marketName, function ($data, $symbol, $trade) use ($model, $market, &$marketsBuyTrades, &$marketsSellTrades, &$trigerredTime) {

                $trigerredInitial = (int)($trade->T / 1000);

                if ($trigerredInitial != $trigerredTime && ($trigerredTime + 1) != $trigerredInitial) {
                    $trigerredTime = $trigerredInitial;
                    $this->processTrade($model, $market, $trade);
                }

                $this->processTradePressure($model, $market, $trade, $marketsBuyTrades, $marketsSellTrades);
            });

        } catch (\Exception $e) {
            $this->error("Exception: " . $e->getMessage());
            Log::error($e);
            $this->broadcaster->close();
            return $this->handle($market);
        }
    }

    /**
     * Process orderbook update
     */
    protected function processOrderBook($model, $market, $orderRepository, $bidsCollection, $asksCollection): void
    {
        // Asks
        $asks = new Collection($asksCollection);
        $ratio = $model->discount * 0.01;

        $asks = $asks->map(function ($item, $key) use ($asks, $ratio, $model) {
            return [
                'price' => math_formatter(($asks[$key][0] + ($ratio * $asks[$key][0])), $model->quote_precision),
                'quantity' => $asks[$key][1],
            ];
        });

        Cache::put("markets_liquidity.$market.asks", $asks);
        Cache::put("markets_liquidity.$market.asks_total", $asks->sum('quantity'));

        // Bids
        $bids = new Collection($bidsCollection);
        $ratio = $model->discount_bid * 0.01;

        $bids = $bids->map(function ($item, $key) use ($bids, $ratio, $model) {
            return [
                'price' => math_formatter(($bids[$key][0] + ($ratio * $bids[$key][0])), $model->quote_precision),
                'quantity' => $bids[$key][1],
            ];
        });

        Cache::put("markets_liquidity.$market.bids_total", $bids->sum('quantity'));
        Cache::put("markets_liquidity.$market.bids", $bids);

        // Process bids with model cache
        $bidsModelCache = Cache::get("bidsModelCache.$market");
        $bidsModelCacheUpdated = Cache::get("bidsModelCache.$market.updated");

        if (!$bidsModelCache || $bidsModelCacheUpdated || $this->firstStart) {
            Cache::put("bidsModelCache.$market", $orderRepository->get($market, Order::SIDE_BUY));
            Cache::put("bidsModelCache.$market.updated", false);
        }

        $bidsModelCache = Cache::get("bidsModelCache.$market");

        $bids = collect($bidsModelCache->map(function ($item) use ($model) {
            return [
                'price' => math_formatter($item->price, $model->quote_precision),
                'quantity' => $item->quantity
            ];
        })->toArray())
            ->merge(Cache::get("markets_liquidity.$market.bids"))
            ->sortByDesc('price')
            ->groupBy(['price'])->map(function ($item) use ($model) {
                return [
                    'price' => math_formatter($item->first()['price'], $model->quote_precision),
                    'quantity' => $item->sum('quantity')
                ];
            })->values();

        // Process asks with model cache
        $asksModelCache = Cache::get("asksModelCache.$market");
        $asksModelCacheUpdated = Cache::get("asksModelCache.$market.updated");

        if (!$asksModelCache || $asksModelCacheUpdated || $this->firstStart) {
            Cache::put("asksModelCache.$market", $orderRepository->get($market, Order::SIDE_SELL));
            Cache::put("asksModelCache.$market.updated", false);
        }

        $asksModelCache = Cache::get("asksModelCache.$market");

        $asks = collect($asksModelCache->map(function ($item) use ($model) {
            return [
                'price' => math_formatter($item->price, $model->quote_precision),
                'quantity' => $item->quantity
            ];
        })->toArray())
            ->merge(Cache::get("markets_liquidity.$market.asks"))
            ->sortBy('price')
            ->groupBy(['price'])->map(function ($item) use ($model) {
                return [
                    'price' => math_formatter($item->first()['price'], $model->quote_precision),
                    'quantity' => $item->sum('quantity')
                ];
            })->values();

        $this->firstStart = false;

        // Queue orderbook snapshot for broadcast (NO QUEUE, NO EVENT SYSTEM)
        try {
            $this->broadcaster->queueOrderBookSnapshot($market, $bids, $asks);
        } catch (\Exception $e) {
            // Silently continue
        }
    }

    /**
     * Process trade update
     */
    protected function processTrade($model, $market, $trade): void
    {
        $splitMarket = explode('-', $model->name);
        if (count($splitMarket) < 2) {
            $splitMarket = explode('_', $model->name);
        }

        $marketData = [
            'name' => $model->name,
            'base' => $splitMarket[0] ?? '',
            'basePrecision' => $model->base_precision,
            'quote' => $splitMarket[1] ?? '',
            'quotePrecision' => $model->quote_precision,
        ];

        $tradeData = [
            'side' => $trade->m ? 'buy' : 'sell',
            'price' => $trade->p,
            'quantity' => $trade->q,
            'created_at' => Carbon::createFromTimestampMs($trade->T)->format('Y-m-d H:i:s'),
        ];

        try {
            $this->broadcaster->queueTradeUpdate($market, $marketData, $tradeData, false);
        } catch (\Exception $e) {
            // Silently continue
        }
    }

    /**
     * Process trade pressure update
     */
    protected function processTradePressure($model, $market, $trade, &$marketsBuyTrades, &$marketsSellTrades): void
    {
        try {
            if ($trade->m) {
                $marketsBuyTrades++;
            } else {
                $marketsSellTrades++;
            }

            if (($marketsBuyTrades + $marketsSellTrades) >= 30) {
                $buyPercentage = number_format($marketsBuyTrades / 30 * 100, 2, '.', '');
                $sellPercentage = number_format($marketsSellTrades / 30 * 100, 2, '.', '');

                $this->broadcaster->queueTradePressure($market, $buyPercentage, $sellPercentage);

                $marketsSellTrades = 0;
                $marketsBuyTrades = 0;
            }
        } catch (\Exception $e) {
            // Silently continue
        }
    }
}
