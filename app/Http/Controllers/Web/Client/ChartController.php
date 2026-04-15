<?php

namespace App\Http\Controllers\Web\Client;

use App\Http\Controllers\Controller;
use App\Repositories\Market\MarketRepository;
use App\Services\Chart\ExternalCandleService;
use App\Services\Market\MarketService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ChartController extends Controller
{
    protected $candles = [];
    protected ExternalCandleService $externalCandleService;

    public function __construct(ExternalCandleService $externalCandleService)
    {
        $this->externalCandleService = $externalCandleService;
    }

    public function index($symbol, $route, $theme = 'dark')
    {
        $marketRepository = new MarketRepository();
        $market = $marketRepository->get($symbol);
        
        // Get default resolution from market settings, fallback to 1D
        $resolution = $market?->chart_default_resolution ?? '1D';
        
        return view('chart.index', [
            'symbol' => $symbol,
            'route' => $route,
            'theme' => $theme,
            'resolution' => $resolution
        ]);
    }

    public function mobile($symbol, $route, $theme)
    {
        $marketRepository = new MarketRepository();
        $market = $marketRepository->get($symbol);
        
        // Get default resolution from market settings, fallback to 1D
        $resolution = $market?->chart_default_resolution ?? '1D';
        
        return view('chart.mobile', [
            'symbol' => $symbol,
            'route' => $route,
            'theme' => $theme,
            'resolution' => $resolution
        ]);
    }

    /**
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function symbols(Request $request)
    {
        $marketRepository = new MarketRepository();
        $market = $marketRepository->get($request->get('symbol'));

        if (!$market) {
            return response()->json([]);
        }

        // If using external chart, get symbol info from exchange
        if ($market->switch_chart) {
            $exchange = $market->chart_source ?? 'binance';
            $symbol = $market->chart_symbol
                ? $market->chart_symbol
                : $this->normalizeSymbol($market->name);
            $info = $this->externalCandleService->getSymbolInfo($symbol, $exchange);

            // Override with market-specific settings
            $info['name'] = $market->name;
            $info['exchange'] = config('app.name');
            $info['ticker'] = $market->name;
            $info['pricescale'] = pow(10, $market->quote_precision);

            return response()->json($info);
        }

        return response()->json([
            'exchange' => '',
            'ticker' => $market->name,
            'name' => $market->name,
            'symbol' => $market->name,
            'intraday_multipliers' => MARKET_CHART_RESOLUTION,
            'has_no_volume' => true,
            'minmov' => 1,
            'minmov2' => 0,
            'has_intraday' => true,
            'has_empty_bars' => true,
            'type' => MARKET_CHART_TYPE,
            'pricescale' => pow(10, $market->quote_precision),
            'session' => '24x7',
        ]);
    }

    /**
     * Get chart history - supports both internal and external data sources
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function history(Request $request)
    {
        $marketRepository = new MarketRepository();
        $market = $marketRepository->get($request->get('symbol'));

        if (!$market) {
            return response()->json(['s' => 'no_data']);
        }

        // Use external data source if switch_chart is enabled
        if ($market->switch_chart) {
            return $this->getExternalHistory($request, $market);
        }

        // Use internal data source
        return $this->getInternalHistory($request, $market);
    }

    /**
     * Get candles from external exchange (Binance, MEXC, Bybit)
     */
    protected function getExternalHistory(Request $request, $market)
    {
        $from = intval($request->get('from'));
        $to = intval($request->get('to'));
        $resolution = $request->get('resolution', '5');
        $exchange = $market->chart_source ?? 'binance';

        // Use custom chart_symbol if set, otherwise normalize market name
        $symbol = $market->chart_symbol
            ? $market->chart_symbol
            : $this->normalizeSymbol($market->name);

        $candles = $this->externalCandleService->getCandles(
            $symbol,
            $from,
            $to,
            $resolution,
            $exchange
        );

        return response()->json($candles);
    }

    /**
     * Get candles from internal database
     */
    protected function getInternalHistory(Request $request, $market)
    {
        $marketService = new MarketService();
        $transactions = $marketService->getCandles($market);

        if ($transactions && $transactions->count() > 0) {
            $transactions->each(function ($transaction) {
                $this->candles['t2'][] = str_replace('.000000', '', $transaction->date);
                $this->candles['t'][] = $transaction->date;
                $this->candles['o'][] = $transaction->open;
                $this->candles['c'][] = $transaction->close;
                $this->candles['h'][] = $transaction->high;
                $this->candles['l'][] = $transaction->low;
            });
            $this->candles['s'] = 'ok';
        } else {
            $this->candles['s'] = 'no_data';
        }

        return response()->json($this->candles);
    }

    /**
     * Normalize symbol format for external exchanges
     * Converts internal format (BTC-USDT) to exchange format (BTCUSDT)
     */
    protected function normalizeSymbol(string $symbol): string
    {
        return str_replace(['-', '/', '_'], '', strtoupper($symbol));
    }

    /**
     * Search symbols - supports external exchange search
     */
    public function search(Request $request)
    {
        $query = $request->get('query', '');
        $exchange = $request->get('exchange', 'binance');
        $limit = intval($request->get('limit', 30));

        $results = $this->externalCandleService->searchSymbols($query, $exchange, $limit);

        return response()->json($results);
    }

    /**
     * @return \Illuminate\Http\JsonResponse
     */
    public function config()
    {
        return response()->json(MARKET_CHART_CONFIGS);
    }

    /**
     * @return \Illuminate\Http\JsonResponse
     */
    public function time()
    {
        return response()->json(Carbon::now()->timestamp);
    }

    /**
     * @param Request $request
     */
    public function candles(Request $request)
    {
        // This is the main UDF endpoint - redirect to history
        return $this->history($request);
    }
}
