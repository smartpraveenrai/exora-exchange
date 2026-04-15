<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        \App\Console\Commands\SystemMonitor\PMWatcher::class,
        \App\Console\Commands\SystemMonitor\PMMarketWatcher::class,
        \App\Console\Commands\SystemMonitor\SystemMonitorCommand::class,
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        if(config('app.readonly')) {
            return;
        }

        $schedule->command('cache:prune-stale-tags')->hourly();

        // System Monitor - runs every 5 minutes with alert checking
        $schedule->command('system-monitor:test --alert')->everyFiveMinutes()->withoutOverlapping();

        // Auto withdrawals
        $schedule->command('withdrawal:automate')->everyTwoMinutes()->withoutOverlapping();

        $schedule->command('pm:watcher')->everyMinute();
        $schedule->command('pm:market-watcher')->everyMinute();

        //Staking Rewards Calculation
        $schedule->command('staking:rewards-calculate')->dailyAt('00:00');

        //Staking Status
        $schedule->command('staking:status')->dailyAt('23:30');

        //Currency Rates
        $schedule->command('market:fiat-currency-rates')->dailyAt('23:59');

        // Launchpad
        $schedule->command('launchpad:state-monitor')->everyMinute()->withoutOverlapping();

        //Referral
        $schedule->command('transaction:referral-credits')->everyFiveMinutes()->withoutOverlapping();

        // Wallets
        $schedule->command('wallets:ethereum-wallet-balance')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('wallets:bnb-wallet-balance')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('wallets:trx-wallet-balance')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('wallets:btc-wallet-balance')->everyFiveMinutes()->withoutOverlapping();


        // Market
        $schedule->command('market-monitor:stats')->daily()->withoutOverlapping();
        $schedule->command('market:last-price-update')->daily()->withoutOverlapping();

        // Chart cache warming - warm cache for markets with external chart data
        $schedule->command('chart:warm-cache --all')->everyFiveMinutes()->withoutOverlapping();

        // Chart Cache Warming - keeps external chart data fresh
        $schedule->command('chart:warm-cache --all')->everyFiveMinutes()->withoutOverlapping();

        // Bnb
        $schedule->command('bnb:monitor-bep-deposits')->everyMinute()->withoutOverlapping();
        $schedule->command('bnb:monitor-bnb-deposits')->everyMinute()->withoutOverlapping();

        $schedule->command('bnb:bep-transfer-pending')->everyThreeMinutes()->withoutOverlapping();
        $schedule->command('bnb:bnb-transfer-pending')->everyThreeMinutes()->withoutOverlapping();
        $schedule->command('bnb:bnb-withdrawals-pending')->everyThreeMinutes()->withoutOverlapping();

        // Ethereum
        $schedule->command('ethereum:monitor-erc-deposits')->everyMinute()->withoutOverlapping();
        $schedule->command('ethereum:monitor-ethereum-deposits')->everyMinute()->withoutOverlapping();

        $schedule->command('ethereum:erc-transfer-pending')->everyThreeMinutes()->withoutOverlapping();
        $schedule->command('ethereum:eth-transfer-pending')->everyThreeMinutes()->withoutOverlapping();
        $schedule->command('ethereum:eth-withdrawals-pending')->everyThreeMinutes()->withoutOverlapping();

        // Tron
        $schedule->command('tron:monitor-trx-deposits')->everyMinute()->withoutOverlapping();
        $schedule->command('tron:monitor-trc-deposits')->everyMinute()->withoutOverlapping();
        $schedule->command('tron:trx-withdrawals-pending')->everyThreeMinutes()->withoutOverlapping();
        $schedule->command('tron:trx-transfer-pending')->everyThreeMinutes()->withoutOverlapping();
        $schedule->command('tron:trc-transfer-pending')->everyThreeMinutes()->withoutOverlapping();

        // Users: backfill first confirmed deposit baseline
        $schedule->command('users:backfill-first-deposit')->everyMinute()->withoutOverlapping();

        // Deposit bonuses: ensure bonuses are awarded for confirmed deposits
        $schedule->command('bonus:process-deposits')->everyMinute()->withoutOverlapping();

    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
