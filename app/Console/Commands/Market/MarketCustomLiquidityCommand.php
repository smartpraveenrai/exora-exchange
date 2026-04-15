<?php

namespace App\Console\Commands\Market;

use App\Events\MarketStatsUpdated;
use App\Events\MarketTradeUpdated;
use App\Events\OrderBookSnapshot;
use App\Models\Market\Market;
use App\Models\Order\Order;
use App\Models\Transaction\Transaction;
use App\Repositories\Order\OrderRepository;
use App\Services\Market\MarketService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class MarketCustomLiquidityCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'market:custom-token-liquidity {market}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Realistic trading bot with configurable trends and natural price movements';

    protected bool $firstStart = true;
    protected float $currentPrice = 0;
    protected float $lastPrice = 0;  // The displayed last price (always within spread)
    protected float $momentum = 0;
    protected int $cycleCount = 0;
    protected float $volatilityMultiplier = 1.0;
    protected array $recentPrices = [];
    protected float $lastRandomComponent = 0;  // For smoothing random movements

    // Current spread tracking
    protected float $bestBid = 0;
    protected float $bestAsk = 0;

    // Market microstructure simulation
    protected float $buyPressure = 0.5;
    protected float $sellPressure = 0.5;
    protected int $trendCycleDuration = 0;
    protected int $currentTrendCycle = 0;

    // Binance price tracking
    protected float $binancePrice = 0;
    protected int $lastBinanceFetch = 0;
    protected int $binanceFetchInterval = 5; // Fetch Binance price every N seconds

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
    public function handle($market = null)
    {
        if (!$market) {
            $market = $this->argument('market');
        }

        $model = Market::whereName($market)->first();

        if (!$model || !$model->custom_liquidity) {
            return 0;
        }

        $orderRepository = new OrderRepository();

        // Initialize price from saved state or market last price
        $this->initializePrice($model);

        // Initialize momentum from saved state
        $this->momentum = (float) ($model->bot_momentum ?? 0);

        // Set random trend cycle duration (varies between 50-200 cycles)
        $this->trendCycleDuration = rand(50, 200);

        try {
            while (true) {
                // Refresh model to get latest settings
                $model->refresh();

                if (!$model->custom_liquidity) {
                    $this->info("Custom liquidity disabled, stopping bot");
                    return 0;
                }

                $this->cycleCount++;

                // Simulate natural price movement
                $this->simulatePriceMovement($model);

                // Generate realistic order book
                $orders = $this->generateRealisticOrderBook($model);

                // Split into asks and bids
                list($asks, $bids) = $this->splitOrderBook($orders, $model);

                // Cache order book data
                Cache::put("markets_liquidity.$market.asks", $asks);
                Cache::put("markets_liquidity.$market.asks_total", $asks->sum('quantity'));
                Cache::put("markets_liquidity.$market.bids_total", $bids->sum('quantity'));
                Cache::put("markets_liquidity.$market.bids", $bids);

                // Merge with real user orders
                $bids = $this->mergeWithRealOrders($orderRepository, $market, $model, Order::SIDE_BUY, $bids, 'bids');
                $asks = $this->mergeWithRealOrders($orderRepository, $market, $model, Order::SIDE_SELL, $asks, 'asks');

                // CRITICAL: Update best bid/ask and ensure last price is within spread
                $this->updateSpreadAndLastPrice($bids, $asks, $model);

                $this->firstStart = false;

                try {
                    event(new OrderBookSnapshot($market, $bids, $asks));
                } catch (\Exception $e) {
                    Log::error("OrderBook broadcast failed: " . $e->getMessage());
                }

                // Simulate visible trades with configured frequency (always within spread)
                // Returns true if a trade was created, false otherwise
                $tradeCreated = $this->simulateTrade($model, $bids, $asks);

                // Only create price tick if no visible trade was created this cycle
                // This avoids duplicate transactions and ensures chart always shows correct price
                if (!$tradeCreated) {
                    $this->createPriceTick($model);
                }

                // Save current state periodically (every 10 cycles)
                if ($this->cycleCount % 10 === 0) {
                    $this->saveState($model);
                }

                // Flexible sleep interval - random duration between min and max (in milliseconds)
                $sleepInterval = $this->calculateFlexibleSleepInterval($model);
                usleep($sleepInterval * 1000); // Convert ms to microseconds
            }
        } catch (\Exception $e) {
            $this->info("Restarting market liquidity on exception: " . $e->getMessage());
            Log::error($e);
            sleep(5);
            return $this->handle($market);
        }
    }

    /**
     * Initialize price from saved state or market data
     */
    protected function initializePrice(Market $model): void
    {
        $priceFloor = (float) ($model->bot_price_floor ?? 0);
        $priceCeiling = (float) ($model->bot_price_ceiling ?? 0);
        $hasBounds = $priceFloor > 0 || $priceCeiling > 0;

        // Check if Binance tracking is enabled
        $binanceEnabled = (bool) ($model->bot_binance_enabled ?? false);
        $binanceSymbol = $model->bot_binance_symbol ?? null;

        // Try to get price from various sources
        $candidatePrice = 0;
        $priceSource = 'none';

        // If Binance tracking enabled, use Binance price and skip other sources
        if ($binanceEnabled && !empty($binanceSymbol)) {
            $binancePrice = $this->fetchBinancePrice($binanceSymbol);
            if ($binancePrice !== null && $binancePrice > 0) {
                $candidatePrice = $binancePrice;
                $priceSource = 'binance_' . $binanceSymbol;
                $this->info("Binance tracking enabled for {$binanceSymbol} - price floor/ceiling ignored");

                // Set price directly from Binance (no bounds check)
                $this->currentPrice = $candidatePrice;
                $this->lastPrice = $this->currentPrice;
                $this->info("Starting price: {$this->currentPrice} (source: {$priceSource})");
                return;
            } else {
                $this->warn("Binance tracking enabled but failed to fetch price for {$binanceSymbol}, using fallback");
            }
        }

        // Priority 1: Saved bot price (if valid)
        if ($candidatePrice <= 0 && !empty($model->bot_current_price)) {
            $saved = (float) $model->bot_current_price;
            if ($saved > 0 && is_finite($saved)) {
                $candidatePrice = $saved;
                $priceSource = 'saved_state';
            }
        }

        // Priority 2: Market last price
        if ($candidatePrice <= 0 && !empty($model->last)) {
            $last = (float) $model->last;
            if ($last > 0 && is_finite($last)) {
                $candidatePrice = $last;
                $priceSource = 'market_last';
            }
        }

        // Priority 3: Midpoint of floor and ceiling (if both set)
        if ($candidatePrice <= 0 && $priceFloor > 0 && $priceCeiling > 0) {
            $candidatePrice = ($priceFloor + $priceCeiling) / 2;
            $priceSource = 'bounds_midpoint';
        }

        // Priority 4: Floor or ceiling alone
        if ($candidatePrice <= 0 && $priceFloor > 0) {
            $candidatePrice = $priceFloor;
            $priceSource = 'floor';
        }
        if ($candidatePrice <= 0 && $priceCeiling > 0) {
            $candidatePrice = $priceCeiling;
            $priceSource = 'ceiling';
        }

        // Priority 5: Legacy start price field
        if ($candidatePrice <= 0 && !empty($model->custom_liquidity_start_price)) {
            $legacy = (float) $model->custom_liquidity_start_price;
            if ($legacy > 0 && is_finite($legacy)) {
                $candidatePrice = $legacy;
                $priceSource = 'legacy_start_price';
            }
        }

        // Fallback: Use 1 (but this should rarely happen if bounds are set)
        if ($candidatePrice <= 0) {
            $candidatePrice = 1;
            $priceSource = 'fallback';
            Log::warning("[CustomLiquidity] Using fallback price of 1 - no valid price source found");
        }

        // Validate price is within bounds (only when Binance tracking is disabled)
        if ($hasBounds) {
            if ($priceFloor > 0 && $candidatePrice < $priceFloor) {
                Log::warning("[CustomLiquidity] Initial price {$candidatePrice} below floor {$priceFloor}, adjusting");
                $candidatePrice = $priceFloor;
                $priceSource .= '_adjusted_to_floor';
            }
            if ($priceCeiling > 0 && $candidatePrice > $priceCeiling) {
                Log::warning("[CustomLiquidity] Initial price {$candidatePrice} above ceiling {$priceCeiling}, adjusting");
                $candidatePrice = $priceCeiling;
                $priceSource .= '_adjusted_to_ceiling';
            }
        }

        $this->currentPrice = $candidatePrice;
        $this->lastPrice = $this->currentPrice;

        $this->info("Starting price: {$this->currentPrice} (source: {$priceSource})");

        if ($hasBounds) {
            $this->info("  Price bounds: floor={$priceFloor}, ceiling={$priceCeiling}");
        }
    }

    /**
     * Update the spread tracking and ensure last price is always within bid-ask spread
     * This is CRITICAL for realistic market display
     */
    protected function updateSpreadAndLastPrice(Collection $bids, Collection $asks, Market $model): void
    {
        // Get best bid (highest buy order)
        $this->bestBid = $bids->isNotEmpty() ? (float) $bids->first()['price'] : $this->currentPrice * 0.999;

        // Get best ask (lowest sell order)
        $this->bestAsk = $asks->isNotEmpty() ? (float) $asks->first()['price'] : $this->currentPrice * 1.001;

        // Ensure best bid is always less than best ask (sanity check)
        if ($this->bestBid >= $this->bestAsk) {
            $midPrice = ($this->bestBid + $this->bestAsk) / 2;
            $this->bestBid = $midPrice * 0.9995;
            $this->bestAsk = $midPrice * 1.0005;
        }

        // Calculate the last price - ALWAYS within the spread
        $this->lastPrice = $this->calculateLastPriceWithinSpread($model);

        // Immediately update market stats with the corrected last price
        $this->updateMarketLastPrice($model);
    }

    /**
     * Calculate last price that is always within the bid-ask spread
     */
    protected function calculateLastPriceWithinSpread(Market $model): float
    {
        $spreadMidpoint = ($this->bestBid + $this->bestAsk) / 2;
        $spreadRange = $this->bestAsk - $this->bestBid;

        // The last price should be within the spread, biased by market pressure
        // Buy pressure > 0.5 = price closer to ask (bullish)
        // Buy pressure < 0.5 = price closer to bid (bearish)
        $pressureBias = ($this->buyPressure - 0.5) * 0.8; // -0.4 to +0.4

        // Add small random variation within spread
        $randomOffset = ($this->gaussianRandom() * 0.1); // -10% to +10% of spread

        // Calculate position within spread (0 = at bid, 1 = at ask)
        $spreadPosition = 0.5 + $pressureBias + $randomOffset;
        $spreadPosition = max(0.05, min(0.95, $spreadPosition)); // Keep 5% away from edges

        $lastPrice = $this->bestBid + ($spreadRange * $spreadPosition);

        // Final safety clamp - MUST be within spread
        $lastPrice = max($this->bestBid + ($spreadRange * 0.01), $lastPrice);
        $lastPrice = min($this->bestAsk - ($spreadRange * 0.01), $lastPrice);

        return $lastPrice;
    }

    /**
     * Update market last price in database and broadcast
     */
    protected function updateMarketLastPrice(Market $model): void
    {
        $formattedLastPrice = math_formatter($this->lastPrice, $model->quote_precision);

        // Update market stats
        (new MarketService())->updateStatsForce($model->id, 'last', $formattedLastPrice);

        // Update model's last price
        //$model->timestamps = false;
        //$model->update(['last' => $formattedLastPrice]);
        //
        //$model->timestamps = true;

        // Broadcast stats update
        try {
            event(new MarketStatsUpdated($model->fresh()));
        } catch (\Exception $e) {
            // Ignore broadcast errors
        }
    }

    /**
     * Simulate realistic price movement using multiple factors
     * With smoothing to prevent unrealistic large jumps
     * Supports following Binance prices when enabled
     */
    protected function simulatePriceMovement(Market $model): void
    {
        $trendDirection = $model->bot_trend_direction ?? 'sideways';
        $trendStrength = (float) ($model->bot_trend_strength ?? 0.5);
        $baseVolatility = (float) ($model->bot_volatility ?? 0.02);
        $burstChance = (float) ($model->bot_volatility_burst_chance ?? 0.05);
        $priceFloor = !empty($model->bot_price_floor) ? (float) $model->bot_price_floor : null;
        $priceCeiling = !empty($model->bot_price_ceiling) ? (float) $model->bot_price_ceiling : null;

        // Check if Binance tracking is enabled
        $binanceEnabled = (bool) ($model->bot_binance_enabled ?? false);
        $binanceSymbol = $model->bot_binance_symbol ?? null;

        // Debug logging for Binance tracking
        if ($this->cycleCount % 50 === 1) {
            Log::info("[CustomLiquidity] {$model->name} - Binance check: enabled=" . ($binanceEnabled ? 'true' : 'false') . ", symbol=" . ($binanceSymbol ?? 'null'));
        }

        // If Binance tracking is enabled, use Binance-following logic
        if ($binanceEnabled && !empty($binanceSymbol)) {
            $this->simulateBinanceFollowingMovement($model, $priceFloor, $priceCeiling);
            return;
        }

        // --- Standard price simulation (when Binance is disabled) ---

        // Calculate price range for proportional limits
        $priceRange = 0;
        if ($priceFloor !== null && $priceCeiling !== null) {
            $priceRange = $priceCeiling - $priceFloor;
        }

        // 1. Calculate trend bias
        $trendBias = $this->calculateTrendBias($trendDirection, $trendStrength);

        // 2. Apply volatility with possible burst (reduced burst frequency for smoother movement)
        $volatility = $baseVolatility;
        if ($this->shouldTriggerVolatilityBurst($burstChance * 0.5)) { // Halved burst chance
            $volatility *= rand(150, 300) / 100; // 1.5x to 3x volatility burst (reduced from 2x-5x)
            $this->volatilityMultiplier = $volatility / $baseVolatility;
        } else {
            $this->volatilityMultiplier = max(1, $this->volatilityMultiplier * 0.9); // Faster decay
        }

        // 3. Random walk component (Geometric Brownian Motion inspired)
        // Use smoothed random for less erratic movement
        $rawRandom = $this->gaussianRandom();
        $smoothedRandom = $rawRandom * 0.7 + ($this->lastRandomComponent ?? 0) * 0.3; // Smooth with previous
        $this->lastRandomComponent = $smoothedRandom;
        $randomComponent = $smoothedRandom * $volatility;

        // 4. Mean reversion component - STRONGER for sideways markets
        $meanReversionStrength = ($trendDirection === 'sideways') ? 0.25 : 0.1;
        $movingAverage = $this->calculateMovingAverage();
        $meanReversion = 0;
        if ($movingAverage > 0 && count($this->recentPrices) >= 5) {
            $deviation = ($movingAverage - $this->currentPrice) / $this->currentPrice;
            $meanReversion = $deviation * $meanReversionStrength;
        }

        // 5. Center reversion for bounded markets - pulls price toward middle of range
        $centerReversion = 0;
        if ($priceFloor !== null && $priceCeiling !== null && $priceRange > 0) {
            $centerPrice = ($priceFloor + $priceCeiling) / 2;
            $distanceFromCenter = ($centerPrice - $this->currentPrice) / $priceRange;

            // Stronger pull when price is near boundaries
            $boundaryProximity = abs($distanceFromCenter) * 2; // 0 at center, 1 at boundaries
            $centerReversionStrength = 0.02 + ($boundaryProximity * 0.08); // 0.02 to 0.10

            // For sideways trend, increase center reversion
            if ($trendDirection === 'sideways') {
                $centerReversionStrength *= 1.5;
            }

            $centerReversion = $distanceFromCenter * $centerReversionStrength;
        }

        // 6. Momentum component (price tends to continue in same direction)
        // Reduced momentum for sideways markets
        $momentumDecay = ($trendDirection === 'sideways') ? 0.7 : 0.85;
        $momentumInfluence = ($trendDirection === 'sideways') ? 0.15 : 0.3;

        // 7. Market pressure simulation
        $this->updateMarketPressure($trendDirection, $trendStrength);
        $pressureBias = ($this->buyPressure - $this->sellPressure) * 0.005; // Reduced influence

        // 8. Combine all components
        $priceChange = $randomComponent + $trendBias + $meanReversion + $centerReversion +
                       ($this->momentum * $momentumInfluence) + $pressureBias;

        // 9. SMOOTH the price change - limit maximum change per cycle
        // This prevents unrealistic jumps
        $maxChangePercent = ($trendDirection === 'sideways') ? 0.005 : 0.01; // 0.5% for sideways, 1% otherwise

        // If we have bounds, also limit based on range
        if ($priceRange > 0) {
            $maxChangeByRange = ($priceRange * 0.02) / $this->currentPrice; // Max 2% of range per cycle
            $maxChangePercent = min($maxChangePercent, $maxChangeByRange);
        }

        $priceChange = max(-$maxChangePercent, min($maxChangePercent, $priceChange));

        // 10. Update momentum (smoothed)
        $this->momentum = ($this->momentum * $momentumDecay) + ($priceChange * (1 - $momentumDecay));

        // Clamp momentum to prevent accumulation
        $maxMomentum = ($trendDirection === 'sideways') ? 0.005 : 0.01;
        $this->momentum = max(-$maxMomentum, min($maxMomentum, $this->momentum));

        // 11. Apply price change
        $newPrice = $this->currentPrice * (1 + $priceChange);

        // 12. Apply boundary constraints with soft bounce
        $newPrice = $this->applyBoundaryConstraints($newPrice, $priceFloor, $priceCeiling);

        // 13. Additional smoothing - limit change from previous price
        $maxPriceJump = $this->currentPrice * $maxChangePercent * 2;
        if (abs($newPrice - $this->currentPrice) > $maxPriceJump) {
            if ($newPrice > $this->currentPrice) {
                $newPrice = $this->currentPrice + $maxPriceJump;
            } else {
                $newPrice = $this->currentPrice - $maxPriceJump;
            }
        }

        // 14. Ensure price is positive and reasonable
        $newPrice = max(0.00000001, $newPrice);

        // 15. Track recent prices for moving average (more history for better smoothing)
        $this->recentPrices[] = $newPrice;
        if (count($this->recentPrices) > 100) {
            array_shift($this->recentPrices);
        }

        $this->currentPrice = $newPrice;

        // Update trend cycle
        $this->currentTrendCycle++;
        if ($this->currentTrendCycle >= $this->trendCycleDuration) {
            $this->currentTrendCycle = 0;
            $this->trendCycleDuration = rand(50, 200);
        }
    }

    /**
     * Simulate price movement that follows Binance price exactly
     * Ignores floor/ceiling - uses exact Binance price with no variation
     */
    protected function simulateBinanceFollowingMovement(Market $model, ?float $priceFloor, ?float $priceCeiling): void
    {
        $binanceSymbol = $model->bot_binance_symbol;

        // Fetch current Binance price
        $targetPrice = $this->fetchBinancePrice($binanceSymbol);

        // Debug logging
        if ($this->cycleCount % 50 === 1) {
            Log::info("[CustomLiquidity] {$model->name} - Following Binance {$binanceSymbol} exactly: target={$targetPrice}, current={$this->currentPrice}");
        }

        if ($targetPrice === null || $targetPrice <= 0) {
            // Binance fetch failed, keep current price unchanged
            Log::warning("[CustomLiquidity] {$model->name} - Binance fetch failed, keeping current price");
            return;
        }

        // Use exact Binance price - no variation
        $newPrice = $targetPrice;

        // Update momentum based on Binance direction
        if ($targetPrice > $this->currentPrice) {
            $this->momentum = 0.001;
            $this->buyPressure = min(0.8, $this->buyPressure + 0.05);
        } else {
            $this->momentum = -0.001;
            $this->buyPressure = max(0.2, $this->buyPressure - 0.05);
        }
        $this->sellPressure = 1 - $this->buyPressure;

        // Track recent prices
        $this->recentPrices[] = $newPrice;
        if (count($this->recentPrices) > 100) {
            array_shift($this->recentPrices);
        }

        $this->currentPrice = $newPrice;
    }

    /**
     * Calculate trend bias based on direction and strength
     */
    protected function calculateTrendBias(string $direction, float $strength): float
    {
        $baseBias = match ($direction) {
            'uptrend' => 0.001,    // Base upward bias
            'downtrend' => -0.001, // Base downward bias
            'sideways' => 0,       // No bias
            default => 0,
        };

        // Apply strength multiplier (0 to 1 maps to 0x to 3x)
        $strengthMultiplier = $strength * 3;

        // Add some randomness to prevent perfectly linear trends
        $trendNoise = $this->gaussianRandom() * 0.0005;

        // Apply cycle-based trend waves (creates natural up/down phases within trend)
        $cyclePhase = sin(($this->currentTrendCycle / $this->trendCycleDuration) * M_PI * 2);
        $cycleInfluence = $cyclePhase * 0.0003;

        return ($baseBias * $strengthMultiplier) + $trendNoise + $cycleInfluence;
    }

    /**
     * Update simulated market pressure
     */
    protected function updateMarketPressure(string $trendDirection, float $trendStrength): void
    {
        // Random walk for pressure
        $pressureChange = $this->gaussianRandom() * 0.02;

        // Trend influence on pressure
        $trendInfluence = match ($trendDirection) {
            'uptrend' => 0.005 * $trendStrength,
            'downtrend' => -0.005 * $trendStrength,
            default => 0,
        };

        $this->buyPressure = max(0.2, min(0.8, $this->buyPressure + $pressureChange + $trendInfluence));
        $this->sellPressure = 1 - $this->buyPressure;
    }

    /**
     * Apply boundary constraints with smooth gradual resistance near edges
     * Instead of bouncing off walls, price experiences increasing resistance near boundaries
     */
    protected function applyBoundaryConstraints(float $price, ?float $floor, ?float $ceiling): float
    {
        // Handle NaN or infinite values
        if (!is_finite($price)) {
            Log::error("[CustomLiquidity] Price became non-finite: {$price}, resetting");
            if ($floor !== null && $ceiling !== null) {
                return ($floor + $ceiling) / 2;
            } elseif ($floor !== null) {
                return $floor;
            } elseif ($ceiling !== null) {
                return $ceiling;
            }
            return 1; // Last resort fallback
        }

        // Calculate range for proportional resistance
        $range = ($floor !== null && $ceiling !== null) ? ($ceiling - $floor) : 0;
        $bufferZone = $range * 0.1; // 10% buffer zone near boundaries

        if ($floor !== null && $floor > 0) {
            if ($price < $floor) {
                // Below floor - gentle push back (not a hard bounce)
                $overshoot = $floor - $price;
                $pushStrength = 0.3 + (rand(0, 40) / 100); // 0.3 to 0.7
                $price = $floor + ($overshoot * $pushStrength * 0.5); // Gentle return
                $this->momentum = abs($this->momentum) * 0.3; // Significantly reduce momentum
            } elseif ($bufferZone > 0 && $price < ($floor + $bufferZone)) {
                // In buffer zone near floor - apply gradual upward pressure
                $proximityToFloor = 1 - (($price - $floor) / $bufferZone); // 1 at floor, 0 at buffer edge
                $upwardPressure = $proximityToFloor * 0.002 * $range / $this->currentPrice;
                $price = $price * (1 + $upwardPressure);
                // Reduce downward momentum when near floor
                if ($this->momentum < 0) {
                    $this->momentum *= (1 - $proximityToFloor * 0.5);
                }
            }

            // Hard clamp - ensure we never go below floor
            $price = max($floor, $price);
        }

        if ($ceiling !== null && $ceiling > 0) {
            if ($price > $ceiling) {
                // Above ceiling - gentle push back
                $overshoot = $price - $ceiling;
                $pushStrength = 0.3 + (rand(0, 40) / 100);
                $price = $ceiling - ($overshoot * $pushStrength * 0.5);
                $this->momentum = -abs($this->momentum) * 0.3;
            } elseif ($bufferZone > 0 && $price > ($ceiling - $bufferZone)) {
                // In buffer zone near ceiling - apply gradual downward pressure
                $proximityToCeiling = 1 - (($ceiling - $price) / $bufferZone);
                $downwardPressure = $proximityToCeiling * 0.002 * $range / $this->currentPrice;
                $price = $price * (1 - $downwardPressure);
                // Reduce upward momentum when near ceiling
                if ($this->momentum > 0) {
                    $this->momentum *= (1 - $proximityToCeiling * 0.5);
                }
            }

            // Hard clamp - ensure we never go above ceiling
            $price = min($ceiling, $price);
        }

        return $price;
    }

    /**
     * Check if volatility burst should trigger
     */
    protected function shouldTriggerVolatilityBurst(float $chance): bool
    {
        return (rand(0, 1000) / 1000) < $chance;
    }

    /**
     * Calculate simple moving average of recent prices
     */
    protected function calculateMovingAverage(): float
    {
        if (empty($this->recentPrices)) {
            return $this->currentPrice;
        }
        return array_sum($this->recentPrices) / count($this->recentPrices);
    }

    /**
     * Generate Gaussian random number (Box-Muller transform)
     */
    protected function gaussianRandom(): float
    {
        static $hasSpare = false;
        static $spare;

        if ($hasSpare) {
            $hasSpare = false;
            return $spare;
        }

        $u = 0;
        $v = 0;
        $s = 0;

        do {
            $u = (rand() / getrandmax()) * 2 - 1;
            $v = (rand() / getrandmax()) * 2 - 1;
            $s = $u * $u + $v * $v;
        } while ($s >= 1 || $s == 0);

        $s = sqrt(-2 * log($s) / $s);
        $spare = $v * $s;
        $hasSpare = true;

        return $u * $s;
    }

    /**
     * Fetch current price from Binance API
     * Returns the price or null on failure
     */
    protected function fetchBinancePrice(string $symbol): ?float
    {
        // Only fetch if enough time has passed since last fetch
        $now = time();
        if (($now - $this->lastBinanceFetch) < $this->binanceFetchInterval && $this->binancePrice > 0) {
            return $this->binancePrice;
        }

        try {
            $url = "https://api.binance.com/api/v3/ticker/price?symbol=" . strtoupper($symbol);

            $context = stream_context_create([
                'http' => [
                    'timeout' => 5, // 5 second timeout
                    'ignore_errors' => true,
                ],
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                ],
            ]);

            $response = @file_get_contents($url, false, $context);

            if ($response === false) {
                Log::warning("[CustomLiquidity] Failed to fetch Binance price for {$symbol}");
                return $this->binancePrice > 0 ? $this->binancePrice : null;
            }

            $data = json_decode($response, true);

            if (isset($data['price']) && is_numeric($data['price'])) {
                $this->binancePrice = (float) $data['price'];
                $this->lastBinanceFetch = $now;
                return $this->binancePrice;
            }

            // API error (e.g., invalid symbol)
            if (isset($data['code']) && isset($data['msg'])) {
                Log::error("[CustomLiquidity] Binance API error for {$symbol}: {$data['msg']}");
            }

            return $this->binancePrice > 0 ? $this->binancePrice : null;

        } catch (\Exception $e) {
            Log::error("[CustomLiquidity] Exception fetching Binance price: " . $e->getMessage());
            return $this->binancePrice > 0 ? $this->binancePrice : null;
        }
    }

    /**
     * Generate realistic order book around current price
     */
    protected function generateRealisticOrderBook(Market $model): array
    {
        $depth = (int) ($model->bot_orderbook_depth ?? 20);
        $spreadPercent = (float) ($model->bot_spread_percentage ?? 0.001);
        $minAmount = (float) ($model->custom_liquidity_start_amount ?? 0.1);
        $maxAmount = (float) ($model->custom_liquidity_end_amount ?? 10);

        // Check if Binance tracking is enabled - if so, skip floor/ceiling bounds
        $binanceEnabled = (bool) ($model->bot_binance_enabled ?? false);
        $binanceSymbol = $model->bot_binance_symbol ?? null;
        $useBinance = $binanceEnabled && !empty($binanceSymbol);

        // Get price boundaries (only used when NOT following Binance)
        $priceFloor = !empty($model->bot_price_floor) ? (float) $model->bot_price_floor : null;
        $priceCeiling = !empty($model->bot_price_ceiling) ? (float) $model->bot_price_ceiling : null;

        // Validate currentPrice is within bounds before generating orderbook
        // SKIP bounds check when Binance tracking is enabled
        if (!$useBinance) {
            if ($priceFloor !== null && $this->currentPrice < $priceFloor) {
                Log::warning("[CustomLiquidity] currentPrice ({$this->currentPrice}) below floor ({$priceFloor}), correcting");
                $this->currentPrice = $priceFloor;
            }
            if ($priceCeiling !== null && $this->currentPrice > $priceCeiling) {
                Log::warning("[CustomLiquidity] currentPrice ({$this->currentPrice}) above ceiling ({$priceCeiling}), correcting");
                $this->currentPrice = $priceCeiling;
            }

            // Additional sanity check - if currentPrice is unreasonably low compared to floor
            if ($priceFloor !== null && $this->currentPrice < $priceFloor * 0.1) {
                Log::error("[CustomLiquidity] currentPrice ({$this->currentPrice}) is way below floor ({$priceFloor}), resetting to midpoint");
                if ($priceCeiling !== null) {
                    $this->currentPrice = ($priceFloor + $priceCeiling) / 2;
                } else {
                    $this->currentPrice = $priceFloor;
                }
            }
        }

        $orders = [];
        $halfSpread = $spreadPercent / 2;

        // Generate asks (sell orders) - above current price
        $askBasePrice = $this->currentPrice * (1 + $halfSpread);
        for ($i = 0; $i < $depth; $i++) {
            // Exponential price distribution - orders cluster near the spread
            $priceLevel = $askBasePrice * (1 + $this->exponentialPriceStep($i, $depth));

            // Ensure price is positive and reasonable
            $priceLevel = max(0.00000001, $priceLevel);

            $quantity = $this->generateOrderQuantity($minAmount, $maxAmount, $i, $depth);

            $orders[] = [
                $priceLevel,
                $quantity,
                'ask'
            ];
        }

        // Generate bids (buy orders) - below current price
        $bidBasePrice = $this->currentPrice * (1 - $halfSpread);
        for ($i = 0; $i < $depth; $i++) {
            // Exponential price distribution - orders cluster near the spread
            $priceLevel = $bidBasePrice * (1 - $this->exponentialPriceStep($i, $depth));

            // Ensure price is positive and reasonable
            $priceLevel = max(0.00000001, $priceLevel);

            $quantity = $this->generateOrderQuantity($minAmount, $maxAmount, $i, $depth);

            $orders[] = [
                $priceLevel,
                $quantity,
                'bid'
            ];
        }

        return $orders;
    }

    /**
     * Calculate exponential price step for order book levels
     */
    protected function exponentialPriceStep(int $level, int $totalLevels): float
    {
        // Creates clustering near the spread with wider gaps further out
        $normalizedLevel = $level / $totalLevels;
        $baseStep = 0.0001; // 0.01% base step
        $maxStep = 0.005;   // 0.5% max step at furthest level

        // Exponential curve with some noise
        $step = $baseStep + ($maxStep - $baseStep) * pow($normalizedLevel, 1.5);
        $noise = 1 + ($this->gaussianRandom() * 0.1); // +/- 10% noise

        return $step * $level * max(0.5, $noise);
    }

    /**
     * Generate order quantity with realistic distribution
     */
    protected function generateOrderQuantity(float $min, float $max, int $level, int $totalLevels): float
    {
        // Orders closer to spread tend to be smaller, larger orders further out
        $sizeMultiplier = 0.5 + ($level / $totalLevels) * 1.5;

        // Add randomness
        $randomFactor = 0.3 + (rand(0, 140) / 100); // 0.3 to 1.7x

        // Occasional large order (whale simulation)
        $isWhale = rand(0, 100) < 5;
        if ($isWhale) {
            $randomFactor *= 3;
        }

        $baseQuantity = $min + (($max - $min) * (rand(0, 100) / 100));

        return $baseQuantity * $sizeMultiplier * $randomFactor;
    }

    /**
     * Split orders into asks and bids collections
     */
    protected function splitOrderBook(array $orders, Market $model): array
    {
        $asks = new Collection();
        $bids = new Collection();

        // Clamp discount ratios to reasonable range (-10% to +10%)
        // This prevents extreme price adjustments from misconfigured discount values
        $askRatio = max(-0.1, min(0.1, ($model->discount ?? 0) * 0.01));
        $bidRatio = max(-0.1, min(0.1, ($model->discount_bid ?? 0) * 0.01));

        // Check if Binance tracking is enabled - if so, skip floor/ceiling bounds
        $binanceEnabled = (bool) ($model->bot_binance_enabled ?? false);
        $binanceSymbol = $model->bot_binance_symbol ?? null;
        $useBinance = $binanceEnabled && !empty($binanceSymbol);

        // Get price boundaries for validation (only when NOT following Binance)
        $priceFloor = (!$useBinance && !empty($model->bot_price_floor)) ? (float) $model->bot_price_floor : null;
        $priceCeiling = (!$useBinance && !empty($model->bot_price_ceiling)) ? (float) $model->bot_price_ceiling : null;

        foreach ($orders as $order) {
            $price = $order[0];
            $quantity = $order[1];
            $side = $order[2];

            if ($side === 'ask') {
                $adjustedPrice = $price * (1 + $askRatio);

                // Ensure ask prices respect the ceiling (with small margin above)
                // Skip when using Binance tracking
                if ($priceCeiling !== null) {
                    $maxAskPrice = $priceCeiling * 1.5; // Allow 50% above ceiling for orderbook depth
                    $adjustedPrice = min($adjustedPrice, $maxAskPrice);
                }

                // Ensure ask prices are not below floor
                if ($priceFloor !== null) {
                    $adjustedPrice = max($adjustedPrice, $priceFloor * 0.99);
                }

                $asks->push([
                    'price' => math_formatter($adjustedPrice, $model->quote_precision),
                    'quantity' => math_formatter($quantity, $model->base_precision),
                ]);
            } else {
                $adjustedPrice = $price * (1 + $bidRatio);

                // Ensure bid prices respect the floor (with small margin below)
                // Skip when using Binance tracking
                if ($priceFloor !== null) {
                    $minBidPrice = $priceFloor * 0.5; // Allow 50% below floor for orderbook depth
                    $adjustedPrice = max($adjustedPrice, $minBidPrice);
                }

                // Ensure bid prices are not above ceiling
                if ($priceCeiling !== null) {
                    $adjustedPrice = min($adjustedPrice, $priceCeiling * 1.01);
                }

                $bids->push([
                    'price' => math_formatter($adjustedPrice, $model->quote_precision),
                    'quantity' => math_formatter($quantity, $model->base_precision),
                ]);
            }
        }

        // Sort by NUMERIC value, not string (fixes "9.99" > "15.00" bug)
        $asks = $asks->sortBy(fn($item) => (float) $item['price'])->values();
        $bids = $bids->sortByDesc(fn($item) => (float) $item['price'])->values();

        return [$asks, $bids];
    }

    /**
     * Merge bot orders with real user orders
     */
    protected function mergeWithRealOrders(
        OrderRepository $orderRepository,
        string $market,
        Market $model,
        string $side,
        Collection $botOrders,
        string $cacheKey
    ): Collection {
        $cacheModelKey = ($side === Order::SIDE_BUY ? 'bidsModelCache' : 'asksModelCache') . ".$market";
        $cacheUpdatedKey = $cacheModelKey . '.updated';

        $modelCache = Cache::get($cacheModelKey);
        $cacheUpdated = Cache::get($cacheUpdatedKey);

        if (!$modelCache || $cacheUpdated || $this->firstStart) {
            Cache::put($cacheModelKey, $orderRepository->get($market, $side));
            Cache::put($cacheUpdatedKey, false);
        }

        $modelCache = Cache::get($cacheModelKey);

        $realOrders = $modelCache->map(function ($item) use ($model) {
            return [
                'price' => math_formatter($item->price, $model->quote_precision),
                'quantity' => $item->quantity,
            ];
        })->toArray();

        $merged = collect($realOrders)
            ->merge(Cache::get("markets_liquidity.$market.$cacheKey"))
            ->groupBy('price')
            ->map(function ($items) use ($model) {
                return [
                    'price' => math_formatter($items->first()['price'], $model->quote_precision),
                    'quantity' => $items->sum('quantity'),
                ];
            });

        if ($side === Order::SIDE_BUY) {
            return $merged->sortByDesc('price')->values();
        }

        return $merged->sortBy('price')->values();
    }

    /**
     * Create a price tick transaction to keep the chart in sync with current price.
     * This is called EVERY cycle to ensure the chart always reflects the current last price.
     */
    protected function createPriceTick(Market $model): void
    {
        if ($this->bestBid <= 0 || $this->bestAsk <= 0 || $this->lastPrice <= 0) {
            return;
        }

        $minAmount = (float) ($model->custom_liquidity_start_amount ?? 0.1);
        if ($minAmount <= 0) {
            $minAmount = 0.1;
        }

        // Use the current last price (which is always within spread)
        // Format as string for bcmath functions
        $tickPrice = number_format($this->lastPrice, $model->quote_precision, '.', '');

        // Create a minimal volume tick - this updates the chart candle
        // Use very small volume so it doesn't inflate volume stats significantly
        $tickVolume = number_format($minAmount * 0.01, $model->base_precision, '.', '');

        // Calculate quote volume using bcmath-safe values
        $tickQuoteVolume = bcmul($tickPrice, $tickVolume, $model->quote_precision);

        // Determine side based on price movement
        $isBuy = $this->momentum >= 0;

        $tickTransaction = [
            'is_maker' => true,
            'process_id' => generate_uuid(),
            'order_id' => null,
            'user_id' => null,
            'market_id' => $model->id,
            'order_type' => 'market',
            'order_side' => $isBuy ? 'buy' : 'sell',
            'fee' => 0,
            'referral_fee' => 0,
            'is_volume' => 0,
            'price' => $tickPrice,
            'base_currency' => $tickVolume,
            'quote_currency' => $tickQuoteVolume,
        ];

        // Create the tick transaction - this ensures chart candles update
        $transaction = (new Transaction())->create($tickTransaction);

        // Broadcast the trade update for real-time chart
        event(new MarketTradeUpdated($transaction, false));

        // Update market stats with the tick price
        (new MarketService())->updateStats($model->id, $tickPrice, $tickVolume, $tickQuoteVolume);
    }

    /**
     * Simulate a visible trade with realistic behavior - ALWAYS within spread
     * These are larger trades that appear in trade history
     *
     * @return bool True if a trade was created, false otherwise
     */
    protected function simulateTrade(Market $model, Collection $bids, Collection $asks): bool
    {
        $tradeFrequency = (int) ($model->bot_trade_frequency ?? 30);

        // Check if we should create a visible trade this cycle
        if (rand(1, 100) > $tradeFrequency || $bids->isEmpty() || $asks->isEmpty()) {
            return false;
        }

        $minAmount = (float) ($model->custom_liquidity_start_amount ?? 0.1);
        $maxAmount = (float) ($model->custom_liquidity_end_amount ?? 1);

        // CRITICAL: Trade price MUST be within the spread
        $spreadRange = $this->bestAsk - $this->bestBid;

        // Determine trade side based on market pressure
        $isBuy = (rand(0, 100) / 100) < $this->buyPressure;

        // Calculate trade price within spread
        // Buy trades happen closer to ask, sell trades happen closer to bid
        if ($isBuy) {
            // Buy trade: price between midpoint and ask
            $minPos = 0.5;
            $maxPos = 0.95;
        } else {
            // Sell trade: price between bid and midpoint
            $minPos = 0.05;
            $maxPos = 0.5;
        }

        $spreadPosition = $minPos + (($maxPos - $minPos) * (rand(0, 100) / 100));
        $tradePrice = $this->bestBid + ($spreadRange * $spreadPosition);

        // Ensure trade price is strictly within spread
        $tradePrice = max($this->bestBid + ($spreadRange * 0.01), $tradePrice);
        $tradePrice = min($this->bestAsk - ($spreadRange * 0.01), $tradePrice);

        // Generate trade volume with realistic distribution (mostly small trades)
        $volumeRandom = pow(rand(0, 100) / 100, 2); // Skewed towards smaller trades
        $pVol = $minAmount + (($maxAmount - $minAmount) * $volumeRandom);

        // Format values as strings for bcmath functions
        $formattedPrice = number_format($tradePrice, $model->quote_precision, '.', '');
        $formattedVol = number_format($pVol, $model->base_precision, '.', '');
        $qVol = bcmul($formattedPrice, $formattedVol, $model->quote_precision);

        $cursorTransactions = [
            'is_maker' => true,
            'process_id' => generate_uuid(),
            'order_id' => null,
            'user_id' => null,
            'market_id' => $model->id,
            'order_type' => 'market',
            'order_side' => $isBuy ? 'buy' : 'sell',
            'fee' => 0,
            'referral_fee' => 0,
            'is_volume' => 0,
            'price' => $formattedPrice,
            'base_currency' => $formattedVol,
            'quote_currency' => $qVol,
        ];

        $cursorTransaction = (new Transaction())->create($cursorTransactions);
        event(new MarketTradeUpdated($cursorTransaction, false));

        // Update last price to trade price (which is within spread)
        $this->lastPrice = $tradePrice;
        (new MarketService())->updateStats($model->id, $formattedPrice, $formattedVol, $qVol);

        // Update the model's last price
        //$model->timestamps = false;
        //$model->update(['last' => math_formatter($tradePrice, $model->quote_precision)]);
        //$model->timestamps = true;

        event(new MarketStatsUpdated($model->fresh()));

        return true;
    }

    /**
     * Save current bot state to database
     */
    protected function saveState(Market $model): void
    {
        try {
            $model->timestamps = false;
            $model->update([
                'bot_current_price' => (string) $this->currentPrice,
                'bot_momentum' => $this->momentum,
                //'last' => math_formatter($this->lastPrice, $model->quote_precision),
            ]);
            $model->timestamps = true;
        } catch (\Exception $e) {
            Log::warning("Failed to save bot state: " . $e->getMessage());
        }
    }

    /**
     * Calculate flexible sleep interval with randomization for natural timing
     * Returns interval in milliseconds
     */
    protected function calculateFlexibleSleepInterval(Market $model): int
    {
        // Get min/max from model, with fallbacks
        $minInterval = (int) ($model->bot_cycle_interval_min ?? 1000); // Default 1 second
        $maxInterval = (int) ($model->bot_cycle_interval_max ?? 5000); // Default 5 seconds

        // Fallback to legacy field if new fields are not set
        if ($minInterval <= 0 && $maxInterval <= 0) {
            $legacySeconds = (int) ($model->bot_cycle_interval ?? 2);
            return max(500, $legacySeconds * 1000); // Convert to ms, minimum 500ms
        }

        // Ensure min <= max
        if ($minInterval > $maxInterval) {
            $temp = $minInterval;
            $minInterval = $maxInterval;
            $maxInterval = $temp;
        }

        // Ensure minimum of 100ms to prevent CPU overload
        $minInterval = max(100, $minInterval);
        $maxInterval = max($minInterval, $maxInterval);

        // Add slight variation using weighted random for more natural distribution
        // This creates clustering around the middle with occasional fast/slow cycles
        $range = $maxInterval - $minInterval;

        if ($range <= 0) {
            return $minInterval;
        }

        // Use gaussian-like distribution for more natural timing
        // Most values cluster in the middle, with occasional extremes
        $random1 = rand(0, 1000) / 1000;
        $random2 = rand(0, 1000) / 1000;
        $gaussianish = ($random1 + $random2) / 2; // Simple approximation of normal distribution

        $interval = $minInterval + (int) ($range * $gaussianish);

        return $interval;
    }
}
