<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Market\MarketDataRequest;
use App\Http\Resources\Market\Market;
use App\Models\Market\Market as MarketModel;
use App\Http\Resources\Market\Market as MarketResource;
use App\Http\Resources\Market\MarketCollection;
use App\Http\Resources\Transaction\Candles\CandleCollection;
use App\Http\Resources\Transaction\TransactionCollection;
use App\Models\Order\Order;
use App\Repositories\Currency\CurrencyRepository;
use App\Repositories\Market\MarketRepository;
use App\Repositories\Order\OrderRepository;
use App\Services\Liquidity\Binance\BinanceApi;
use App\Services\Market\MarketService;
use Carbon\Carbon;
use Dedoc\Scramble\Attributes\ExcludeRouteFromDocs;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * @tags Market Data
 */
class MarketController extends Controller
{
    /**
     * @var marketService
     */
    protected $marketService;

    /**
     * PostController Constructor
     *
     * @param MarketService $marketService
     *
     */
    public function __construct(MarketService $marketService)
    {
        $this->marketService = $marketService;
    }

    /**
     * Get Market Ticker
     *
     * Retrieves 24-hour price statistics for one or all trading pairs.
     * If market parameter is provided, returns data for that specific pair.
     * Otherwise, returns data for all active markets.
     *
     * **Ticker Data Includes:** Last price, bid/ask prices, 24h high/low/volume, price change
     *
     * @operationId getMarketTicker
     *
     * @return Market|MarketCollection
     */
    #[QueryParameter('market', description: 'Specific market pair name. If omitted, returns all markets', type: 'string', example: 'BTC-USDT')]
    public function ticker(Request $request)
    {
        $market = $request->get('market', null);

        if($market) {
            return new Market($this->marketService->getMarket($market));
        }

        return new MarketCollection($this->marketService->getMarkets(false));
    }

    /**
     * Get Order Book
     *
     * Retrieves the current order book (bids and asks) for a specific market.
     * Orders are aggregated by price level and sorted by price.
     *
     * @operationId getOrderBook
     *
     * @return array
     */
    #[QueryParameter('market', description: 'The market pair name', required: true, type: 'string', example: 'BTC-USDT')]
    public function orderbook(MarketDataRequest $request) {

        $market = $request->get('market');

        $model = MarketModel::whereName($market)->first();

        $orderRepository = new OrderRepository();

        $asks = collect($orderRepository
            ->get($market, Order::SIDE_SELL))
            ->map(function ($item) use ($model) {
                return [
                    'price' => math_formatter($item->price, $model->quote_precision),
                    'quantity' => $item->quantity
                ];
            })
            ->merge(Cache::get("markets_liquidity.$market.asks"))
            ->sortBy('price')
            ->groupBy(['price'])
            ->map(function ($item) use ($model) {
            return [
                'price' => math_formatter($item->first()['price'], $model->quote_precision),
                'quantity' => $item->sum('quantity')
            ];
        })->values();

        $bids = collect($orderRepository
            ->get($market, Order::SIDE_BUY))
            ->map(function ($item) use ($model) {
                return [
                    'price' => math_formatter($item->price, $model->quote_precision),
                    'quantity' => $item->quantity
                ];
            })
            ->merge(Cache::get("markets_liquidity.$market.bids"))
            ->sortByDesc('price')
            ->groupBy(['price'])
            ->map(function ($item) use ($model) {
            return [
                'price' => math_formatter($item->first()['price'], $model->quote_precision),
                'quantity' => $item->sum('quantity')
            ];
        })->values();

        return [
            'bids' => $bids,
            'asks' => $asks,
        ];
    }

    /**
     * Get Recent Trades
     *
     * Retrieves the most recent trades for a specific market.
     * Returns trades in reverse chronological order (newest first).
     *
     * @operationId getRecentTrades
     *
     * @return TransactionCollection
     */
    #[QueryParameter('market', description: 'The market pair name', required: true, type: 'string', example: 'BTC-USDT')]
    public function trades(MarketDataRequest $request)
    {
        $market = $request->get('market');

        return new TransactionCollection($this->marketService->getTrades($market));
    }

    /**
     * Get OHLCV Candles
     *
     * Retrieves candlestick (OHLCV) data for charting.
     * Supported intervals: 1m, 5m, 15m, 30m, 1h, 4h, 1d, 1w
     *
     * @operationId getOHLCVCandles
     *
     * @return CandleCollection
     */
    #[QueryParameter('market', description: 'The market pair name', required: true, type: 'string', example: 'BTC-USDT')]
    #[QueryParameter('interval', description: 'Candlestick interval (1m, 5m, 15m, 30m, 1h, 4h, 1d, 1w)', type: 'string', example: '1h')]
    #[QueryParameter('limit', description: 'Number of candles to return', type: 'integer', example: 100)]
    public function candles(MarketDataRequest $request)
    {
        return new CandleCollection($this->marketService->getCandles());
    }

    /**
     * Get Market Info
     *
     * Retrieves detailed information about a specific market pair.
     * Includes trading rules, precision settings, and fee information.
     *
     * @operationId getMarketInfo
     *
     * @return \Illuminate\Http\JsonResponse
     */
    #[QueryParameter('market', description: 'The market pair name', required: true, type: 'string', example: 'BTC-USDT')]
    public function marketInfo(Request $request)
    {
        $model = (new MarketRepository())->get($request->get('market'));

        if(!$model) {
            return response()->json(['result' => false, 'message' => __('Wrong market name')]);
        }

        $market = new MarketResource($model);


        return response()->json($market);
    }

    #[ExcludeRouteFromDocs]

    public function index()
    {
        return response()->json(null, STATUS_NOT_FOUND);
    }

    #[ExcludeRouteFromDocs]

    public function create()
    {
        return response()->json(null, STATUS_NOT_FOUND);
    }

    #[ExcludeRouteFromDocs]

    public function store()
    {
        return response()->json(null, STATUS_NOT_FOUND);
    }

    #[ExcludeRouteFromDocs]

    public function show()
    {
        return response()->json(null, STATUS_NOT_FOUND);
    }

    #[ExcludeRouteFromDocs]

    public function edit()
    {
        return response()->json(null, STATUS_NOT_FOUND);
    }

    #[ExcludeRouteFromDocs]
    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  string  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        return response()->json(null, STATUS_NOT_FOUND);
    }

    #[ExcludeRouteFromDocs]
    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        return response()->json(null, STATUS_NOT_FOUND);
    }

    /**
     * Get Historical Trades
     *
     * Retrieves historical trades from liquidity provider for markets with liquidity bridging.
     * Returns the most recent trades from external liquidity sources.
     *
     * @operationId getHistoricalTrades
     *
     * @return \Illuminate\Http\JsonResponse
     */
    #[QueryParameter('market', description: 'The market pair name', required: true, type: 'string', example: 'BTC-USDT')]
    public function historicalTrades(Request  $request) {

        $binance = new BinanceApi();

        $market = MarketModel::whereName($request->get('market'))->first();

        if(!$market) return response()->json(['success' => false]);

        $marketName = market_sanitize($market->name);

        if($market->liq) {

            $trades = $binance->historicalTrades($marketName, '10');

            $sanitized = [];

            foreach($trades as $trade) {
                $sanitized[] = [
                    "created_at" => Carbon::createFromTimestampMs($trade['time']),
                    "price" => $trade['price'],
                    "quantity" => $trade['qty'],
                    "side" => $trade['isBuyerMaker'] ? 'buy' : 'sell'
                ];
            }

            return response()->json([
                'trades' => $sanitized,
                'success' => true,
            ]);
        }

        return response()->json([
            'trades' => [],
            'success' => false,
        ]);

    }

    /**
     * Get Swap Configuration
     *
     * Retrieves configuration data for the instant swap/exchange feature.
     * Returns available currencies and default trading pair for quick swaps.
     *
     * @operationId getSwapConfig
     *
     * @response 200 scenario="Success" {
     *   "currencies": {
     *     "1": {
     *       "name": "BTC",
     *       "id": 1,
     *       "logo": "/storage/currencies/btc.png"
     *     },
     *     "2": {
     *       "name": "USDT",
     *       "id": 2,
     *       "logo": "/storage/currencies/usdt.png"
     *     }
     *   },
     *   "defaultBasePair": 1,
     *   "defaultQuotePair": 2
     * }
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function swap()
    {
        $currencyRepository = new CurrencyRepository();

        $defaultMarket = setting('general.swap_market', false);

        if($defaultMarket) {
            $defaultPair = MarketModel::whereName($defaultMarket)->first();
        } else {
            $defaultPair = MarketModel::first();
        }

        $currencyCollection = $currencyRepository->all(false);

        $currencies = [];

        $defaultBasePair = '';
        $defaultQuotePair = '';

        foreach ($currencyCollection as $key=>$currency) {
            $currencies[$currency->id] = [
                'name' => $currency->symbol,
                'id' => $currency->id,
                'logo' => $currency->file->path
            ];
        }

        if($defaultPair) {
            $defaultBasePair = $defaultPair->base_currency_id;
            $defaultQuotePair = $defaultPair->quote_currency_id;
        }

        return response()->json([
            'currencies' => $currencies,
            'defaultBasePair' => $defaultBasePair,
            'defaultQuotePair' => $defaultQuotePair,
        ]);
    }
}
