<?php

namespace App\Console\Commands\Market;

use App\Models\Market\Market;
use App\Services\Broadcasting\PersistentBroadcaster;
use App\Services\Liquidity\Binance\BinanceApi;
use App\Services\Market\MarketService;
use Illuminate\Console\Command;

/**
 * MarketStatsPersistentWatcherCommand
 *
 * Same as MarketStatsWatcherCommand but uses persistent connection
 * to Soketi instead of Laravel's event system + queue.
 *
 * Benefits:
 * - No queue overhead
 * - Persistent HTTP connection (TCP keep-alive)
 * - Batched broadcasts (multiple markets per HTTP request)
 * - ~10x lower latency
 */
class MarketStatsPersistentWatcherCommand extends Command
{
    protected $signature = 'market-watcher:stats-persistent
                            {--batch-size=20 : Number of events to batch together}
                            {--flush-interval=500 : Flush interval in milliseconds}';

    protected $description = 'Watch market stats with persistent Soketi connection (no queue)';

    protected $markets;
    protected $initialMarkets;
    protected $prevClosePrices;
    protected $lastMarkets;
    protected $quoteMarkets;
    protected $discounts;
    protected $baseMarkets;
    protected $lastRefreshed;
    protected $iteration = 0;

    protected PersistentBroadcaster $broadcaster;

    public function handle()
    {
        $batchSize = (int) $this->option('batch-size');
        $flushInterval = (int) $this->option('flush-interval');

        $this->info("Starting persistent market watcher...");
        $this->info("Batch size: {$batchSize}, Flush interval: {$flushInterval}ms");

        // Initialize persistent broadcaster
        $this->broadcaster = new PersistentBroadcaster($batchSize, $flushInterval);

        $this->prepareMarkets();

        $binanceApi = new BinanceApi();
        $marketService = new MarketService();

        $statsLogInterval = 0;

        // Register shutdown handler to flush remaining events
        register_shutdown_function(function () {
            $this->broadcaster->flush();
            $stats = $this->broadcaster->getStats();
            $this->info("Final stats: " . json_encode($stats));
        });

        $binanceApi->ticker(false, function ($data, $symbol, $ticker, $ws) use ($marketService, &$ticketIncrement, &$statsLogInterval) {

            $HOURLY_RESTART = date('i');

            // Restart hourly
            if ($HOURLY_RESTART == "10") {
                $this->broadcaster->flush();
                $ws->close();
            }

            $marketName = $this->markets[$ticker['symbol']] ?? false;

            if ($marketName) {

                $discount = $this->discounts[$this->markets[$ticker['symbol']]];
                $ratio = $discount * 0.01;

                $close = math_sum($ticker['close'], (math_multiply($ticker['close'], $ratio)));
                $high = math_sum($ticker['high'], (math_multiply($ticker['high'], $ratio)));
                $low = math_sum($ticker['low'], (math_multiply($ticker['low'], $ratio)));

                // Update Redis/cache stats
                $marketService->updateStatsForce($this->markets[$ticker['symbol']], 'high', $high);
                $marketService->updateStatsForce($this->markets[$ticker['symbol']], 'low', $low);
                $marketService->updateStatsForce($this->markets[$ticker['symbol']], 'volume', $ticker['volume']);
                $marketService->updateStatsForce($this->markets[$ticker['symbol']], 'last', $close);
                $marketService->updateStatsForce($this->markets[$ticker['symbol']], 'qVolume', $ticker['qVolume']);

                try {
                    $last = market_get_stats($this->markets[$ticker['symbol']], 'last');

                    // Queue for batched broadcast (NO QUEUE, NO EVENT SYSTEM)
                    $this->broadcaster->queueMarketUpdate([
                        'name' => $this->initialMarkets[$this->markets[$ticker['symbol']]],
                        'last' => math_formatter($last, $this->quoteMarkets[$this->markets[$ticker['symbol']]]),
                        'high' => math_formatter($high, $this->quoteMarkets[$this->markets[$ticker['symbol']]]),
                        'low' => math_formatter($low, $this->quoteMarkets[$this->markets[$ticker['symbol']]]),
                        'volume' => math_formatter($ticker['volume'], $this->baseMarkets[$this->markets[$ticker['symbol']]]),
                        'qVolume' => math_formatter($ticker['qVolume'], $this->baseMarkets[$this->markets[$ticker['symbol']]]),
                        'change' => math_percentage_between($last, $this->lastMarkets[$this->markets[$ticker['symbol']]]),
                    ]);

                } catch (\Exception $e) {
                    // Silently continue
                }

                // Refresh markets periodically
                if ((time() - $this->lastRefreshed) > 60) {
                    $this->prepareMarkets();
                }
            }

            // Log stats every ~1000 ticks
            $statsLogInterval++;
            if ($statsLogInterval >= 1000) {
                $stats = $this->broadcaster->getStats();
                $this->info("Broadcaster stats: " . json_encode($stats));
                $statsLogInterval = 0;
            }
        });
    }

    protected function prepareMarkets()
    {
        $marketList = Market::where('liq', true)->where('custom_liquidity', false)->pluck('name');

        $this->markets = Market::whereIn('name', $marketList)->pluck('id', 'name')->toArray();
        $this->discounts = Market::whereIn('name', $marketList)->pluck('discount', 'id')->toArray();
        $this->lastMarkets = Market::whereIn('name', $marketList)->pluck('last', 'id')->toArray();
        $this->quoteMarkets = Market::whereIn('name', $marketList)->pluck('quote_precision', 'id')->toArray();
        $this->baseMarkets = Market::whereIn('name', $marketList)->pluck('base_precision', 'id')->toArray();

        foreach ($this->markets as $market => $id) {
            unset($this->markets[$market]);
            $this->markets[market_sanitize($market)] = $id;
            $this->initialMarkets[$id] = $market;
        }

        $this->lastRefreshed = time();

        $this->info("Prepared " . count($this->markets) . " markets for watching");
    }
}
