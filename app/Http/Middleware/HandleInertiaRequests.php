<?php

namespace App\Http\Middleware;

use App\Services\Language\LanguageService;
use App\Services\Settings\SettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;
use Inertia\Middleware;
use Setting;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     * @param  \Illuminate\Http\Request  $request
     * @return string|null
     */
    public function version(Request $request)
    {
        return parent::version($request);
    }

    /**
     * Defines the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function share(Request $request)
    {
        $darkModeEnabled = (bool)setting('general.dark_mode_status', false);
        $langModeEnabled = (bool)setting('general.language_status', false);

        // Get default markets from settings
        $defaultTradePair = Setting::get('general.default_trade_pair', 'BTC-USDT');
        $defaultFuturesPair = Setting::get('general.default_futures_pair', 'BTC-USDT');

        return array_merge(parent::share($request), [
            'timezone' => config('app.timezone'),
            'jetstream' => null,
            'session' => $request->session()->get('flash', null),
            'live_conenction' => !Setting::get('general.maintenance_status', false),
            'siteLogo' => setting('general.logo'),
            'siteName' => config('app.name'),
            'merchant' => config('merchant_acquiring.enabled'),
            'lending' => config('app.lending'),
            'v' => intval(config('app.plan')),
            'social' => setting('social'),
            'languages' => (new LanguageService())->getLanguages(),
            'captcha' => (new SettingsService())->getCaptchaStatus(),
            'captcha_key' => config('captcha.sitekey'),
            'alt' => is_mobile_instance(),
            'isHome' => request()->route()->getName() == 'home',
            'isMarket' => request()->route()->getName() == 'market' || request()->route()->getName() == 'market.lite',
            'theme' => Cookie::get('theme', $darkModeEnabled ? 'dark' : 'light'),
            'theme_mode_enabled' => $darkModeEnabled,
            'lang_mode_enabled' => $langModeEnabled,
            'referral_code' => request()->get('referral', false),
            'referral_code_required' => Setting::get('general.registration_referral_required', false),
            'mode' => config('app.readonly') ? 'readonly' : '',
            'defaultTradePair' => $defaultTradePair,
            'defaultFuturesPair' => $defaultFuturesPair,
            'unlim_base_pair' => config('unlim.default_base_pair'),
            'unlim_quote_pair' => config('unlim.default_quote_pair'),
            'unlim_status' => config('unlim.enabled', false),
            'wallet_connect_enabled' => config('app.wallet_connect_enabled', true),
            'twitter_auth_enabled' => config('app.twitter_auth_enabled', true),
            'user' => function () use ($request) {

                if (! $request->user()) {
                    return;
                }

                $username = $request->user()->peer_username;
                $username = mask_nickname($username, $request->user()->email);

                $masked = $username[0];
                $name = $request->user()->name;

                if(!$request->user()->email) {
                    $masked = mb_substr($request->user()->wallet_id, 0, 5) . "......" . mb_substr($request->user()->wallet_id, -3);
                    $name = $masked;
                }

                $user = [
                    'id' => $request->user()->id,
                    'email' => $request->user()->email,
                    'nickname' => $masked,
                    'name' => $name,
                    'referral_code' => $request->user()->referral_code,
                    'kyc_verified' => $request->user()->kyc_verified,
                    'merchant_verified' => $request->user()->merchant_verified_at ? true : false,
                    'bank_verified' => $request->user()->bank_verified,
                    'first_trading_deposit_usd' => $request->user()->first_trading_deposit_usd ?? 0,
                    'cumulative_earnings_usd' => $request->user()->cumulative_earnings_usd ?? 0
                ];

                if($request->user()->hasRole('admin')) {
                    $user['admin'] = true;
                }

                $user['roles'] = array_column($request->user()->roles->toArray(), 'name');

                return array_merge($user, [
                    'two_factor_enabled' => ! is_null($request->user()->two_factor_secret),
                ]);
            },
        ]);
    }
}
