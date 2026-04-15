<?php

namespace App\Http\Controllers\Web\Client;

use App\Http\Controllers\Controller;
use App\Repositories\Currency\CurrencyRepository;
use App\Repositories\Market\MarketRepository;
use Inertia\Inertia;
use Setting;
use App\Helpers\Order\OrderHelper;

class CurrencyController extends Controller
{
    public function fees()
    {
        $repo = new CurrencyRepository();
        // Get all active coin currencies (no pagination to keep a single table)
        $currencies = $repo->all(false, false, ['file','networks'], 'coin');

        return Inertia::render('Fees', [
            'currencies' => $currencies,
        ]);
    }

    public function tradingRules()
    {
        $marketRepo = new MarketRepository();
        $markets = $marketRepo->all(false, false); // all active markets with relations

        $makerFee = Setting::get('trade.maker_fee', INITIAL_TRADE_MAKER_FEE);
        $takerFee = Setting::get('trade.taker_fee', $makerFee);

        return Inertia::render('TradingRules', [
            'markets' => $markets,
            'makerFee' => (float)$makerFee,
            'takerFee' => (float)$takerFee,
        ]);
    }
}
