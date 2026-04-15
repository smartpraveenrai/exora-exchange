<?php

namespace App\Console\Commands\Staking;

use App\Models\Staking\StakingUser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class StakingRewardCalucationCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'staking:rewards-calculate';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Calculate and accumulate daily staking rewards for active stakes';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $processed = 0;
        $errors = 0;

        // Use chunk to optimize query and avoid memory leak
        StakingUser::active()->chunk(100, function($stakes) use (&$processed, &$errors) {
            foreach ($stakes as $stake) {
                try {
                    DB::beginTransaction();

                    // Lock the stake record to prevent race conditions
                    $stake = StakingUser::where('id', $stake->id)->lockForUpdate()->first();
                    
                    if (!$stake || $stake->status !== 'active') {
                        DB::rollBack();
                        continue;
                    }

                    // Calculate daily reward
                    // Formula: Daily Reward = (Amount × APY%) / Staking Days
                    // APY is stored as percentage (e.g., 5 for 5%)
                    // 
                    // Example: $1000 staked at 5% APY for 30 days
                    // Daily Reward = ($1000 × 5 / 100) / 30 = $50 / 30 = $1.67 per day
                    // Total Reward after 30 days = $1.67 × 30 = $50
                    
                    // Step 1: Calculate total reward for the staking period
                    // total_reward = amount * (apy / 100)
                    $totalReward = math_multiply($stake->amount, math_divide($stake->apy, '100'));
                    
                    // Step 2: Calculate daily reward
                    // daily_reward = total_reward / days
                    $dailyReward = math_divide($totalReward, $stake->days);
                    
                    // Step 3: Add daily reward to accumulated rewards
                    $stake->reward = math_sum($stake->reward ?? '0', $dailyReward);
                    $stake->save();

                    DB::commit();
                    $processed++;

                } catch (\Throwable $e) {
                    DB::rollBack();
                    Log::error("Error calculating staking reward for stake {$stake->id}: " . $e->getMessage());
                    $errors++;
                }
            }
        });

        $this->info("Processed {$processed} stakes. Errors: {$errors}");

        return 0;
    }
}
