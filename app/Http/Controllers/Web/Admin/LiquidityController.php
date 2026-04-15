<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\Market\Market;
use App\Services\Market\MarketService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Inertia;

class LiquidityController extends Controller
{
    protected string $homePath;
    protected string $liqPrefix = 'LIQ-';

    public function __construct()
    {
        putenv('PATH=' . config('pm.usr_path', '/usr/local/bin:/usr/bin:/bin'));

        $this->homePath = config('pm.home_path');
    }

    public function index()
    {
        $marketService = new MarketService();
        $markets = collect($marketService->getMarkets(true, true))->toArray();

        $enabledMarkets = [];

        $flags = [
            'market-watcher' => false,
            'horizon' => false,
            'order-processor' => false,
            'futures-processor' => false,
            'futures-limit-processor' => false,
            'options-processor' => false,
            'futures-tpsl-process' => false,
            'peer-order-processor' => false,
        ];

        $daemons = supervisor($this->homePath)->list();

        foreach ($daemons as $process) {

            if ($process->pm2Env->status !== 'online') {
                continue;
            }

            if (Str::startsWith($process->name, $this->liqPrefix)) {
                $market = Str::after($process->name, $this->liqPrefix);
                $enabledMarkets[$market] = true;
            }

            if (isset($flags[$process->name])) {
                $flags[$process->name] = true;
            }
        }

        foreach ($markets['data'] as &$market) {
            $market['liq_enabled'] = isset(
                $enabledMarkets[market_sanitize($market['name'])]
            );
        }

        $services = [
            $this->service('Market Price Tracker Process', 'market-watcher', 'market-watcher:stats', $flags),
            $this->service('Queue System', 'horizon', 'horizon', $flags),
            $this->service('Spot Order Processor', 'order-processor', 'market:order-process', $flags),
        ];

        if (config('app.plan') == 5) {
            $services = array_merge($services, [
                $this->service('Futures Limit Order Tracker Process', 'futures-limit-processor', 'futures:limit-order-process', $flags),
                $this->service('Futures Liquidation Tracker Process', 'futures-processor', 'market-watcher:liquidation', $flags),
                $this->service('Take Profit & Stop Loss Tracker Process', 'futures-tpsl-process', 'futures:tpsl-process', $flags),
                $this->service('P2P Order Processor', 'peer-order-processor', 'peer-order:watcher', $flags),
                $this->service('Binary Option Trade Tracker Process', 'options-processor', 'options-watcher:process', $flags),
            ]);
        }

        $debug = !config('app.readonly');

        return Inertia::render('Admin/Liquidity/Index', [
            'markets' => $markets,
            'services' => $services,
            'daemons' => $debug ? $daemons : [],
            'debug' => $debug,
        ]);
    }

    public function run(Request $request)
    {
        abort_if(config('app.readonly'), 403);

        if ($service = $request->get('service')) {
            return $this->startService($service, $request->get('command'));
        }

        return $this->startMarketLiquidity($request->get('market'));
    }

    public function stop(Request $request)
    {
        abort_if(config('app.readonly'), 403);



        if ($service = $request->get('service')) {
            supervisor($this->homePath)->delete($service);
            return response()->json(['status' => 'The process has been stopped']);
        }

        return $this->stopMarketLiquidity($request->get('market'));
    }

    /* ======================== Helpers ======================== */

    protected function service(string $title, string $name, string $command, array $flags): array
    {
        return [
            'title' => $title,
            'name' => $name,
            'command' => $command,
            'status' => $flags[$name] ?? false,
        ];
    }

    protected function startService(string $name, string $command)
    {
        if (supervisor($this->homePath)->findBy('name', $name)) {
            supervisor($this->homePath)->delete($name);
        }

        supervisor($this->homePath)->start(base_path('artisan'), [
            'name' => $name,
            'interpreter' => config('pm.php_path', '/usr/bin/php'),
            ' ' . $command,
        ]);

        return response()->json(['status' => 'The process has been started']);
    }

    protected function startMarketLiquidity(string $market)
    {
        $marketModel = Market::whereName($market)->firstOrFail();
        $name = $this->liqPrefix . market_sanitize($market);

        supervisor($this->homePath)->delete($name);

        $command = $marketModel->custom_liquidity
            ? 'market:custom-token-liquidity ' . $market
            : 'market:run-liquidity ' . $market;



        supervisor($this->homePath)->start(base_path('artisan'), [
            'name' => $name,
            'interpreter' => config('pm.php_path', '/usr/bin/php'),
            ' ' . $command,
        ]);

        if (!$marketModel->custom_liquidity) {
            $this->syncBinancePrice($marketModel);
        }

        (new MarketService())->updateMarketsInfoCache();

        return response()->json([
            'liq' => true,
            'status' => 'Market liquidity will be started if available on the provider side',
        ]);
    }

    protected function stopMarketLiquidity(string $market)
    {
        $marketModel = Market::whereName($market)->firstOrFail();



        supervisor($this->homePath)->delete(
            $this->liqPrefix . market_sanitize($market)
        );

        $marketModel->update(['liq' => false]);

        Cache::forget("markets_liquidity.$market.bids");
        Cache::forget("markets_liquidity.$market.bids_total");
        Cache::forget("markets_liquidity.$market.asks");
        Cache::forget("markets_liquidity.$market.asks_total");

        return response()->json([
            'status' => 'Market Liquidity was stopped',
            'liq' => false,
        ]);
    }

    protected function syncBinancePrice(Market $market)
    {
        $response = Http::get('https://api.binance.com/api/v3/ticker/24hr', [
            'symbol' => market_sanitize($market->name),
        ]);

        if ($response->successful()) {
            $ticker = $response->json();
            $market->update([
                'last' => $ticker['prevClosePrice'],
                'liq' => true,
            ]);
        }
    }
}
