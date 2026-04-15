<?php

namespace App\Console\Commands\Market;

use App\Events\MarketStatsLiteUpdated;
use App\Models\Market\Market;
use App\Models\Order\FuturesContract;
use App\Services\Liquidity\Binance\BinanceApi;
use App\Services\Market\MarketService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MarketLiquidationWatcherCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'market-watcher:liquidation';

    protected $markets;

    protected $initialMarkets;

    protected $lastMarkets;

    protected $quoteMarkets;

    protected $baseMarkets;

    protected $lastRefreshed;

    protected $iteration = 0;

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        while(true) {

            try {
                // Chunk to avoid memory issues with large datasets
                FuturesContract::where('status', 'active')
                    ->with('market')
                    ->chunk(100, function($futures) {
                        foreach ($futures as $future) {
                            $this->processLiquidation($future);
                        }
                    });
            } catch (\Exception $e) {
                Log::error('Liquidation watcher error: ' . $e->getMessage());
            }

            sleep(2);
        }
    }

    /**
     * Process liquidation for a single futures position
     *
     * @param FuturesContract $future
     * @return void
     */
    private function processLiquidation(FuturesContract $future)
    {
        try {
            $marketPrice = market_get_stats($future->market_id, 'last');

            if (!$marketPrice || $marketPrice <= 0) {
                return;
            }

            $shouldLiquidate = false;

            if ($future->is_long) {
                // Long position: liquidate when market price <= liquidation price
                if (math_compare($marketPrice, $future->liquidation_price) <= 0) {
                    $shouldLiquidate = true;
                }
            } else {
                // Short position: liquidate when market price >= liquidation price
                if (math_compare($marketPrice, $future->liquidation_price) >= 0) {
                    $shouldLiquidate = true;
                }
            }

            if ($shouldLiquidate) {
                DB::transaction(function() use ($future, $marketPrice) {
                    // Lock the record to prevent race conditions
                    $future = FuturesContract::where('id', $future->id)
                        ->where('status', 'active')
                        ->lockForUpdate()
                        ->first();

                    if (!$future) {
                        return; // Already closed or liquidated
                    }

                    // Mark as liquidated with proper tracking
                    $future->status = 'liquidated';
                    $future->pnl = -100; // 100% loss
                    $future->released_amount = 0; // Full margin lost
                    $future->exit_fee = 0; // No exit fee on liquidation
                    $future->save();

                    Log::info("Futures position liquidated", [
                        'future_id' => $future->id,
                        'user_id' => $future->user_id,
                        'market_price' => $marketPrice,
                        'liquidation_price' => $future->liquidation_price,
                        'is_long' => $future->is_long,
                        'margin_lost' => $future->balance
                    ]);

                }, DB_REPEAT_AFTER_DEADLOCK);
            }

        } catch (\Exception $e) {
            Log::error("Error processing liquidation for future {$future->id}: " . $e->getMessage());
        }
    }
}

