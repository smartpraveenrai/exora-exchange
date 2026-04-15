<?php

namespace App\Http\Controllers\Web\Client;

use App\Http\Controllers\Controller;
use App\Http\Resources\Market\Market as MarketResource;
use App\Http\Resources\Market\MarketCollection;
use App\Models\Market\Market;
use App\Repositories\Currency\CurrencyRepository;
use App\Services\Market\MarketService;
use Dedoc\Scramble\Attributes\ExcludeRouteFromDocs;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;
use Setting;

class MarketController extends Controller
{

    public function index()
    {
        if(is_mobile_instance()) {
            return redirect()->route('markets.lite');
        }

        return Inertia::render('Market/Markets');
    }

    public function spot()
    {
        // Spot tab as its own page
        if(is_mobile_instance()) {
            return Inertia::render('MarketLite/Markets', [
                'initialSort' => 'spot',
            ]);
        }
        return Inertia::render('Market/Markets', [
            'initialSort' => 'spot',
        ]);
    }

    public function futuresIndex()
    {
        // Futures tab as its own page
        if(is_mobile_instance()) {
            return Inertia::render('MarketLite/Markets', [
                'initialSort' => 'futures',
            ]);
        }
        return Inertia::render('Market/Markets', [
            'initialSort' => 'futures',
        ]);
    }

    public function optionsIndex()
    {
        // Options tab as its own page
        if(is_mobile_instance()) {
            return Inertia::render('MarketLite/Markets', [
                'initialSort' => 'options',
            ]);
        }
        return Inertia::render('Market/Markets', [
            'initialSort' => 'options',
        ]);
    }


    public function indexLite()
    {
        return Inertia::render('MarketLite/Markets');
    }


    public function show(Market $market, $chart = '')
    {
        $market = (new MarketService())->getMarket($market->id);

        if(!$market) {
            throw new ModelNotFoundException();
        }

        if(is_mobile_instance()) {
            return redirect()->route('market.lite', $market->name);
        }

        $currencyRepository = (new CurrencyRepository())->getQuoteCurrencies();

        return Inertia::render('Market/Market', [
            "fee" => Setting::get('trade.taker_fee', INITIAL_TRADE_TAKER_FEE),
            'market' => new MarketResource($market),
            'quotes' => $currencyRepository,
            'futures' => false,
            'isMobile' => is_mobile_instance(),
            'chart' => $chart,
        ]);
    }


    public function showLite(Market $market, $chart = '')
    {
        $market = (new MarketService())->getMarket($market->id);

        if(!$market) {
            throw new ModelNotFoundException();
        }

        $currencyRepository = (new CurrencyRepository())->getQuoteCurrencies();

        return Inertia::render('MarketLite/Market', [
            "fee" => Setting::get('trade.taker_fee', INITIAL_TRADE_TAKER_FEE),
            'market' => new MarketResource($market),
            'quotes' => $currencyRepository,
            'futures' => false,
            'chart' => $chart,
            'isMobile' => is_mobile_instance()
        ]);
    }


    public function futuresShow(Market $market)
    {
        $market = (new MarketService())->getMarket($market->id);

        if(!$market) {
            throw new ModelNotFoundException();
        }

        $currencyRepository = (new CurrencyRepository())->getQuoteCurrencies();

        // Get funding fee settings
        $fundingRate = Setting::get('futures.funding_fee_rate', '0.01');
        $fundingIntervalHours = (int) Setting::get('futures.funding_fee_interval_hours', 8);

        // Calculate next funding fee time
        // Funding fees are charged at fixed intervals (e.g., every 8 hours: 00:00, 08:00, 16:00 UTC)
        $now = \Carbon\Carbon::now();
        $currentHour = $now->hour;
        $hoursUntilNext = $fundingIntervalHours - ($currentHour % $fundingIntervalHours);

        // If we're exactly at an interval boundary, move to next interval
        if ($hoursUntilNext == $fundingIntervalHours) {
            $hoursUntilNext = 0;
        }

        $nextFundingTime = $now->copy()
            ->addHours($hoursUntilNext ?: $fundingIntervalHours)
            ->startOfHour()
            ->setMinute(0)
            ->setSecond(0);

        return Inertia::render('Market/Market', [
            'market' => new MarketResource($market),
            'quotes' => $currencyRepository,
            'futures' => true,
            'fee' => Setting::get('futures.taker_fee', INITIAL_FUTURES_TAKER_FEE),
            'makerFee' => Setting::get('futures.maker_fee', INITIAL_FUTURES_MAKER_FEE),
            'fundingRate' => $fundingRate,
            'fundingIntervalHours' => $fundingIntervalHours,
            'nextFundingTime' => $nextFundingTime->toIso8601String(),
        ]);
    }

    public function futuresShowLite(Market $market)
    {
        $market = (new MarketService())->getMarket($market->id);

        if(!$market) {
            throw new ModelNotFoundException();
        }

        $currencyRepository = (new CurrencyRepository())->getQuoteCurrencies();

        // Get funding fee settings
        $fundingRate = Setting::get('futures.funding_fee_rate', '0.01');
        $fundingIntervalHours = (int) Setting::get('futures.funding_fee_interval_hours', 8);

        // Calculate next funding fee time
        // Funding fees are charged at fixed intervals (e.g., every 8 hours: 00:00, 08:00, 16:00 UTC)
        $now = \Carbon\Carbon::now();
        $currentHour = $now->hour;
        $hoursUntilNext = $fundingIntervalHours - ($currentHour % $fundingIntervalHours);

        // If we're exactly at an interval boundary, move to next interval
        if ($hoursUntilNext == $fundingIntervalHours) {
            $hoursUntilNext = 0;
        }

        $nextFundingTime = $now->copy()
            ->addHours($hoursUntilNext ?: $fundingIntervalHours)
            ->startOfHour()
            ->setMinute(0)
            ->setSecond(0);

        return Inertia::render('MarketLite/Market', [
            'market' => new MarketResource($market),
            'quotes' => $currencyRepository,
            'futures' => true,
            'fee' => Setting::get('futures.taker_fee', INITIAL_FUTURES_TAKER_FEE),
            'makerFee' => Setting::get('futures.maker_fee', INITIAL_FUTURES_MAKER_FEE),
            'fundingRate' => $fundingRate,
            'fundingIntervalHours' => $fundingIntervalHours,
            'nextFundingTime' => $nextFundingTime->toIso8601String(),
        ]);
    }


    public function optionsShow(Market $market)
    {
        $market = (new MarketService())->getMarket($market->id);

        if(!$market) {
            throw new ModelNotFoundException();
        }

        $currencyRepository = (new CurrencyRepository())->getQuoteCurrencies();

        return Inertia::render('Market/Options', [
            'market' => new MarketResource($market),
            'quotes' => $currencyRepository,
        ]);
    }


    public function optionsShowLite(Market $market)
    {
        $market = (new MarketService())->getMarket($market->id);

        if(!$market) {
            throw new ModelNotFoundException();
        }

        $currencyRepository = (new CurrencyRepository())->getQuoteCurrencies();

        return Inertia::render('MarketLite/Options', [
            'market' => new MarketResource($market),
            'quotes' => $currencyRepository,
        ]);
    }


    public function swap()
    {
        $currencyRepository = new CurrencyRepository();

        $defaultMarket = setting('general.swap_market', false);

        if($defaultMarket) {
            $defaultPair = Market::whereName($defaultMarket)->first();
        } else {
            $defaultPair = Market::first();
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

        return Inertia::render('Market/Swap', [
            'currencies' => $currencies,
            'defaultBasePair' => $defaultBasePair,
            'defaultQuotePair' => $defaultQuotePair,
        ]);
    }

    #[ExcludeRouteFromDocs]
    public function exchangeRate() {

        $base = request()->get('base');
        $quote = request()->get('quote');

        $market = Market::where(function($query) use ($base, $quote) {
            $query->where(function($query) use ($base, $quote) {
                $query->where('base_currency_id', $base);
                $query->where('quote_currency_id', $quote);
            })->orWhere(function($query) use ($base, $quote) {
                $query->where('base_currency_id', $quote);
                $query->where('quote_currency_id', $base);
            });
        })->active()->first();

        if(!$market) {
            return response()->json(['success' => false, 'message' => __('Pair is not available')]);
        }

        if(!$market->trade_status || !$market->buy_order_status || !$market->buy_order_status) {
            return response()->json(['success' => false, 'message' => __('Pair is not tradable')]);
        }

        $rate = market_get_stats($market->id, 'last');

        if(!$rate) {
            return response()->json(['success' => false, 'message' => __('Not enough liquidity')]);
        }

        if($base == $market->quote_currency_id) {
            $rate = math_divide(1, $rate);
        }

        return response()->json([
            'success' => true,
            'rate' => math_formatter($rate, 8),
            'market' => $market->name,
            'basePrecision' => $market->base_precision,
            'quotePrecision' => $market->quote_precision,
            'marketBase' => $market->base_currency_id
        ]);

    }
}
