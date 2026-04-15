<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Wallet\Gateways\Stripe\StripePaymentFormRequest;
use App\Http\Requests\Api\Wallet\GetAddressRequest;
use App\Http\Requests\Api\Wallet\WithdrawRequest;
use App\Http\Requests\Api\Wallet\TransferRequest;
use App\Http\Resources\Currency\Currency;
use App\Http\Resources\Wallet\Deposit\Deposit;
use App\Http\Resources\Wallet\Deposit\FiatDeposit;
use App\Http\Resources\Wallet\WalletCollection;
use App\Http\Resources\Wallet\Withdrawal\FiatWithdrawal;
use App\Http\Resources\Wallet\Withdrawal\Withdrawal;
use App\Models\Network\Network;
use App\Http\Resources\Network\NetworkLite;
use App\Repositories\Currency\CurrencyRepository;
use App\Repositories\Deposit\DepositRepository;
use App\Repositories\Deposit\FiatDepositRepository;
use App\Repositories\Wallet\WalletRepository;
use App\Repositories\Withdrawal\FiatWithdrawalRepository;
use App\Repositories\Withdrawal\WithdrawalRepository;
use App\Services\Currency\CurrencyService;
use App\Services\PaymentGateways\Fiat\Stripe\Model\StripeModel;
use App\Services\Wallet\WalletService;
use Dedoc\Scramble\Attributes\ExcludeRouteFromDocs;
use Dedoc\Scramble\Attributes\BodyParameter;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Stripe\PaymentIntent;
use Stripe\Stripe;
use DB;
use Setting;

/**
 * @tags Wallet
 */
class WalletController extends Controller
{
    /**
     * @var walletService
     */
    protected $walletService;

    /**
     * @param WalletService $walletService
     *
     */
    public function __construct(WalletService $walletService)
    {
        $this->walletService = $walletService;
    }

    /**
     * Get All Wallets
     *
     * Retrieves all wallets for the authenticated user.
     * Each wallet contains balance information for both funding and trading accounts.
     *
     * @operationId getAllWallets
     * @authenticated
     *
     * @response 200 scenario="Success" {
     *   "data": [
     *     {
     *       "id": 1,
     *       "currency_id": 1,
     *       "currency_symbol": "BTC",
     *       "currency_name": "Bitcoin",
     *       "balance_in_wallet": "1.50000000",
     *       "balance_in_trade": "0.50000000",
     *       "balance_in_order": "0.10000000",
     *       "total_balance": "2.10000000"
     *     },
     *     {
     *       "id": 2,
     *       "currency_id": 2,
     *       "currency_symbol": "USDT",
     *       "currency_name": "Tether",
     *       "balance_in_wallet": "10000.00",
     *       "balance_in_trade": "5000.00",
     *       "balance_in_order": "1000.00",
     *       "total_balance": "16000.00"
     *     }
     *   ]
     * }
     *
     * @return WalletCollection
     */
    public function index()
    {
        return new WalletCollection($this->walletService->getWallets());
    }

    /**
     * Get Deposit Address
     *
     * Generates or retrieves a deposit address for a specific cryptocurrency and network.
     *
     * @operationId getDepositAddress
     * @authenticated
     *
     * @return \Illuminate\Http\JsonResponse
     */
    #[QueryParameter('symbol', description: 'The currency symbol', required: true, type: 'string', example: 'BTC')]
    #[QueryParameter('network', description: 'The network ID to use for deposit', required: true, type: 'integer', example: 1)]
    public function getAddress(GetAddressRequest $request)
    {
        $symbol = request()->get('symbol', null);
        $network = request()->get('network', null);

        $currency = (new CurrencyService())->getCurrencyBySymbol($symbol);
        $networks = Network::where('deposit_status', false)->pluck('id')->toArray();

        $disabledNetworks = array_merge($networks, $currency->disabled_deposit_networks);

        if($currency && in_array($network, $disabledNetworks)) {
            return response()->json(['success' => false, 'message' => __('Deposits are not allowed for this network')], 403);
        }

        $result = (new WalletService())->generateWalletAddress($symbol, auth()->user()->getAuthIdentifier(), $network);

        return response()->json($result['data'], $result['status']);
    }

    /**
     * Get Crypto Deposits
     *
     * Retrieves cryptocurrency deposit history for the authenticated user.
     * Includes pending, confirmed, and failed deposits.
     *
     * @operationId getCryptoDeposits
     * @authenticated
     *
     * @urlParam type string Deposit type filter. Example: coin
     *
     * @response 200 scenario="Success" {
     *   "data": [
     *     {
     *       "id": "550e8400-e29b-41d4-a716-446655440000",
     *       "currency": "BTC",
     *       "amount": "0.5",
     *       "network": "Bitcoin",
     *       "txid": "abc123def456...",
     *       "address": "bc1qxy2kgdygjrsqtzq2n0yrf2493p83kkfjhx0wlh",
     *       "confirmations": 3,
     *       "required_confirmations": 3,
     *       "status": "confirmed",
     *       "created_at": "2024-01-15 10:30:00"
     *     }
     *   ],
     *   "links": {...},
     *   "meta": {...}
     * }
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getDeposits(Request $request)
    {
        $depositRepository = new DepositRepository();

        $deposits = Deposit::collection($depositRepository->getReportUser(auth()->user(), false))->response()->getData(true);

        return response()->json($deposits);
    }

    /**
     * Get Fiat Deposits
     *
     * Retrieves fiat currency deposit history for the authenticated user.
     * Includes deposits made via bank transfer, card payments, etc.
     *
     * @operationId getFiatDeposits
     * @authenticated
     *
     * @urlParam type string Deposit type filter: "all", "pending", "completed". Default: all. Example: all
     *
     * @response 200 scenario="Success" {
     *   "data": [
     *     {
     *       "id": "550e8400-e29b-41d4-a716-446655440000",
     *       "currency": "USD",
     *       "amount": "1000.00",
     *       "payment_method": "bank_transfer",
     *       "reference": "DEP123456",
     *       "status": "completed",
     *       "created_at": "2024-01-15 10:30:00"
     *     }
     *   ],
     *   "links": {...},
     *   "meta": {...}
     * }
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getFiatDeposits(Request $request, $type = 'all')
    {
        $depositRepository = new FiatDepositRepository();

        $deposits = FiatDeposit::collection($depositRepository->getReportUser(auth()->user(), 'all', false))->response()->getData(true);

        return response()->json($deposits);
    }

    /**
     * Get Crypto Withdrawals
     *
     * Retrieves cryptocurrency withdrawal history for the authenticated user.
     * Includes pending, processing, completed, and rejected withdrawals.
     *
     * @operationId getCryptoWithdrawals
     * @authenticated
     *
     * @urlParam type string Withdrawal type filter. Example: coin
     *
     * @response 200 scenario="Success" {
     *   "data": [
     *     {
     *       "id": "550e8400-e29b-41d4-a716-446655440000",
     *       "currency": "BTC",
     *       "amount": "0.5",
     *       "fee": "0.0005",
     *       "net_amount": "0.4995",
     *       "network": "Bitcoin",
     *       "address": "bc1qxy2kgdygjrsqtzq2n0yrf2493p83kkfjhx0wlh",
     *       "txid": "abc123def456...",
     *       "status": "completed",
     *       "created_at": "2024-01-15 10:30:00"
     *     }
     *   ],
     *   "links": {...},
     *   "meta": {...}
     * }
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getWithdrawals(Request $request, $type = 'coin')
    {
        $withdrawalRepository = new WithdrawalRepository();

        $withdrawals = Withdrawal::collection($withdrawalRepository->getReportUser(auth()->user(), false))->response()->getData(true);

        return response()->json($withdrawals);
    }

    /**
     * Get Fiat Withdrawals
     *
     * Retrieves fiat currency withdrawal history for the authenticated user.
     * Includes withdrawals to bank accounts and other fiat payment methods.
     *
     * @operationId getFiatWithdrawals
     * @authenticated
     *
     * @response 200 scenario="Success" {
     *   "data": [
     *     {
     *       "id": "550e8400-e29b-41d4-a716-446655440000",
     *       "currency": "USD",
     *       "amount": "500.00",
     *       "fee": "5.00",
     *       "net_amount": "495.00",
     *       "payment_method": "bank_transfer",
     *       "bank_details": "****1234",
     *       "status": "completed",
     *       "created_at": "2024-01-15 10:30:00"
     *     }
     *   ],
     *   "links": {...},
     *   "meta": {...}
     * }
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getFiatWithdrawals(Request $request)
    {
        $withdrawalRepository = new FiatWithdrawalRepository();

        $withdrawals = FiatWithdrawal::collection($withdrawalRepository->getReportUser(auth()->user(), false))->response()->getData(true);

        return response()->json($withdrawals);
    }

    /**
     * Withdraw Cryptocurrency
     *
     * Initiates a cryptocurrency withdrawal to an external address.
     * Withdrawal will be processed after security verification.
     *
     * @operationId withdrawCrypto
     * @authenticated
     *
     * @return \Illuminate\Http\JsonResponse
     */
    #[BodyParameter('symbol', description: 'The currency symbol to withdraw', required: true, type: 'string', example: 'BTC')]
    #[BodyParameter('network', description: 'The network ID to use for withdrawal', required: true, type: 'integer', example: 1)]
    #[BodyParameter('address', description: 'The destination wallet address', required: true, type: 'string', example: 'bc1qxy2kgdygjrsqtzq2n0yrf2493p83kkfjhx0wlh')]
    #[BodyParameter('amount', description: 'The amount to withdraw', required: true, type: 'string', example: '0.5')]
    #[BodyParameter('payment_id', description: 'Optional payment ID/memo for certain networks', type: 'string', example: '12345')]
    public function withdraw(WithdrawRequest $request)
    {
        if(!$request->user()->tokenCan('withdraw')) {
            return response()->json(['message' => 'Unauthorized'], STATUS_FORBIDDEN);
        }

        $symbol = request()->get('symbol', null);
        $network = request()->get('network', null);
        $address = request()->get('address', null);
        $amount = request()->get('amount', null);
        $payment_id = request()->get('payment_id', null);

        $result = (new WalletService())->withdrawCrypto($symbol, $address, $amount, auth()->user()->getAuthIdentifier(), $network, $payment_id);

        return response()->json(['result' => $result]);
    }

    /**
     * Validate Stripe Payment
     *
     * Validates payment form data before initiating Stripe payment.
     *
     * @operationId validateStripePayment
     * @authenticated
     *
     * @return \Illuminate\Http\JsonResponse
     */
    #[BodyParameter('currency_id', description: 'The currency ID to deposit', required: true, type: 'integer', example: 2)]
    #[BodyParameter('amount', description: 'The amount to deposit', required: true, type: 'string', example: '100.00')]
    public function stripePaymentValidate(StripePaymentFormRequest $request) {
        return response()->json(['success' => true]);
    }

    /**
     * Initialize Stripe Payment
     *
     * Initializes a Stripe payment intent for fiat currency deposits.
     * Returns client secret for completing payment on frontend.
     *
     * @operationId initStripePayment
     * @authenticated
     *
     * @return \Illuminate\Http\JsonResponse
     */
    #[BodyParameter('currency_id', description: 'The currency ID to deposit', required: true, type: 'integer', example: 2)]
    #[BodyParameter('amount', description: 'The amount to deposit', required: true, type: 'string', example: '100.00')]
    public function stripePayment(StripePaymentFormRequest $request) {

        Stripe::setApiKey(setting('stripe.secret_key'));

        $baseCurrency = mb_strtolower(setting('stripe.currency', 'usd'));

        try {

            $zeroCurrencies = config('stripe.zero_currencies');

            $currency = (new CurrencyRepository())->get($request->get('currency_id'));

            $amount = $request->get('amount');

            $actualAmount = math_multiply($amount, $currency->cc_exchange_rate);

            if(!in_array(mb_strtoupper($baseCurrency), $zeroCurrencies)) {
                $actualAmount = math_multiply($actualAmount, 100);
            }

            $paymentIntent = PaymentIntent::create([
                'amount' => intval($actualAmount),
                'currency' => $baseCurrency,
            ]);

            $intent = new StripeModel();
            $intent->intent_id = $paymentIntent->id;
            $intent->status = 'pending';
            $intent->currency_id = $request->get('currency_id');
            $intent->user_id = auth()->user()->getAuthIdentifier();
            $intent->save();

            $output = [
                'clientSecret' => $paymentIntent->client_secret,
            ];

            return response()->json($output);

        } catch (\Exception $e) {
            Log::error($e);
            return response()->json(['error' => $e->getMessage()]);
        }
    }

    /**
     * Get Available Networks
     *
     * Retrieves all available blockchain networks for deposits and withdrawals.
     * Each network includes its name and supported features.
     *
     * @operationId getAvailableNetworks
     *
     * @response 200 scenario="Success" [
     *   {
     *     "id": 1,
     *     "name": "Bitcoin",
     *     "symbol": "BTC",
     *     "deposit_enabled": true,
     *     "withdrawal_enabled": true
     *   },
     *   {
     *     "id": 2,
     *     "name": "Ethereum",
     *     "symbol": "ETH",
     *     "deposit_enabled": true,
     *     "withdrawal_enabled": true
     *   }
     * ]
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getNetworks() {

        $networks = Network::where('type', 'coin')->where('id', '!=', NETWORK_COINPAYMENTS)->get();

        $withdrawals = NetworkLite::collection($networks);

        return response()->json($withdrawals);
    }

    /**
     * Load Currency Networks
     *
     * Retrieves available networks for a specific currency.
     *
     * @operationId loadCurrencyNetworks
     * @authenticated
     *
     * @return \Illuminate\Http\JsonResponse
     */
    #[QueryParameter('symbol', description: 'The currency symbol', required: true, type: 'string', example: 'USDT')]
    public function loadNetworks(Request $request)
    {
        $symbol = $request->get('symbol');

        if(!$symbol) {
            return response()->json(['success' => false]);
        }

        $currency = (new CurrencyService())->getCurrencyBySymbol($symbol, 'coin', true, ['networks', 'file']);

        if(!$currency) {
            return response()->json(['success' => false]);
        }

        $networks = [];

        foreach($currency->networks as $network) {

            if($network->id == NETWORK_COINPAYMENTS) {
                $network->name = $currency->coinpayments_description;
            }

            $networks[$network->id] = $network->name;
        }

        return response()->json($networks);
    }

    /**
     * Get Deposit Info
     *
     * Retrieves deposit information for a specific cryptocurrency.
     * Includes available networks, minimum deposit amounts, and currency details.
     *
     * @operationId getDepositInfo
     * @authenticated
     *
     * @return \Illuminate\Http\JsonResponse
     */
    #[QueryParameter('symbol', description: 'The currency symbol', required: true, type: 'string', example: 'BTC')]
    public function getDepositInfo(Request $request) {

        $symbol = $request->get('symbol', false);

        if(!$symbol) {
            return response()->json(['success' => false])->setStatusCode(STATUS_NOT_FOUND);
        }

        $currency = (new CurrencyService())->getCurrencyBySymbol($symbol, 'coin', true, ['networks', 'file']);

        if(!$currency) {
            return response()->json(['success' => false])->setStatusCode(STATUS_NOT_FOUND);
        }

        $networks = [];

        foreach($currency->networks as $network) {

            if($network->id == NETWORK_COINPAYMENTS) {
                $network->name = $currency->coinpayments_description;
            }

            $networks[$network->id] = $network->name;
        }

        return response()->json([
            'symbol' => $symbol,
            'currency' => new Currency($currency),
            'networks' => $networks
        ]);

    }

    /**
     * Get Withdrawal Info
     *
     * Retrieves withdrawal information for a specific cryptocurrency.
     * Includes available networks, fees, limits, and remaining daily limit.
     *
     * @operationId getWithdrawInfo
     * @authenticated
     *
     * @return \Illuminate\Http\JsonResponse
     */
    #[QueryParameter('symbol', description: 'The currency symbol', required: true, type: 'string', example: 'BTC')]
    public function getWithdrawInfo(Request $request) {

        $symbol = $request->get('symbol', false);

        if(!$symbol) {
            return response()->json(['success' => false])->setStatusCode(STATUS_NOT_FOUND);
        }

        $currency = (new CurrencyService())->getCurrencyBySymbol($symbol, 'coin', true, ['networks', 'file']);
        $limit =  (new CurrencyService())->getDailyAvailableWithdrawal($currency, auth()->user());

        if(!$currency) {
            return response()->json(['success' => false])->setStatusCode(STATUS_NOT_FOUND);
        }

        $networks = [];

        foreach($currency->networks as $network) {

            if($network->id == NETWORK_COINPAYMENTS) {
                $network->name = $currency->coinpayments_description;
            }

            $networks[$network->id] = $network->name;
        }

        return response()->json([
            'limit' => $limit,
            'symbol' => $symbol,
            'currency' => new Currency($currency),
            'networks' => $networks
        ]);

        return response()->json($networks);
    }

    #[ExcludeRouteFromDocs]
    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  string  $id
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request, $id)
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
    public function create(Request $request, $id)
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
    public function show(Request $request, $id)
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
    public function edit(Request $request, $id)
    {
        return response()->json(null, STATUS_NOT_FOUND);
    }

    /**
     * Transfer Between Accounts
     *
     * Transfers funds between Funding (wallet) and Trading accounts.
     * A commission may apply when transferring from Trading to Funding.
     *
     * **Transfer Directions:**
     * - `to_trade`: Transfer from Funding to Trading account
     * - `to_funding`: Transfer from Trading to Funding account (may incur commission)
     *
     * @operationId transferBetweenAccounts
     * @authenticated
     *
     * @return \Illuminate\Http\JsonResponse
     */
    #[BodyParameter('currency_id', description: 'The currency ID to transfer', required: true, type: 'integer', example: 1)]
    #[BodyParameter('amount', description: 'The amount to transfer', required: true, type: 'string', example: '100.00')]
    #[BodyParameter('direction', description: 'Transfer direction: "to_trade" or "to_funding"', type: 'string', example: 'to_trade')]
    public function transfer(TransferRequest $request)
    {
        $currencyId = $request->get('currency_id');
        $amount = $request->get('amount');
        $direction = $request->get('direction', 'to_trade'); // to_trade or to_funding

        $wallet = $this->walletService->getWalletByCurrency($request->user()->getAuthIdentifier(), $currencyId);

        if(!$wallet) {
            return response()->json(['success' => false, 'message' => __('Wallet not found')], 404);
        }

        // Determine source and target fields
        $fromField = $direction === 'to_trade' ? 'wallet' : 'trade';
        $toField = $direction === 'to_trade' ? 'trade' : 'wallet';

        $available = $fromField === 'wallet' ? $wallet->balance_in_wallet : $wallet->balance_in_trade;

        if (math_compare($amount, 0) <= 0) {
            return response()->json(['success' => false, 'message' => __('Invalid amount')], 422);
        }

        if (math_compare($available, $amount) < 0) {
            return response()->json(['success' => false, 'message' => __('Insufficient balance')], 422);
        }

        // Check qualification by cumulative earnings (USD) >= threshold
        $user = auth()->user()->fresh();
        if ($user && $user->first_trading_deposit_usd && !$user->excluded_from_transfer_fee) {
            $threshold = $user->first_trading_deposit_usd;
            $earnings = $user->cumulative_earnings_usd ?? '0';
            if (math_compare($earnings, $threshold) >= 0) {
                $user->excluded_from_transfer_fee = true;
                $user->save();
            }
        }

        // Use latest flag for fee calculation
        $user = $user->fresh();

        $percent = Setting::get('trade.transfer_commission_percent', 0);
        // Exclude when transferring Trading -> Funding once qualified
        if ($direction === 'to_funding' && $user && $user->excluded_from_transfer_fee) {
            $percent = 0;
        }
        $commission = '0';
        $credited = $amount;

        if ($direction === 'to_funding' && math_compare($percent, 0) > 0) {
            $commission = math_percentage($amount, $percent);
            $credited = math_sub($amount, $commission);
            if (math_compare($credited, 0) <= 0) {
                return response()->json(['success' => false, 'message' => __('Amount after commission must be greater than 0')], 422);
            }
        }

        DB::transaction(function () use ($wallet, $amount, $credited, $fromField, $toField, $percent) {
            $this->walletService->decrease($wallet, $amount, $fromField);
            $this->walletService->increase($wallet, $credited, $toField);

            // Store transfer commission if applicable
            if ($toField === 'wallet' && math_compare($percent, 0) > 0) {
                \App\Models\Wallet\TransferCommission::create([
                    'user_id' => auth()->id(),
                    'wallet_id' => $wallet->id,
                    'currency_id' => $wallet->currency_id,
                    'direction' => 'to_funding',
                    'amount' => $amount,
                    'percent' => $percent,
                    'commission_amount' => math_percentage($amount, $percent),
                    'credited_amount' => $credited,
                ]);
            }
        }, DB_REPEAT_AFTER_DEADLOCK);

        // Reload wallet fresh
        $wallet = $this->walletService->getWallet($wallet->id);

        // 3) Re-check after balances updated (not strictly necessary for earnings-based rule, but harmless)
        $user = auth()->user()->fresh();
        if ($user && $user->first_trading_deposit_usd && !$user->excluded_from_transfer_fee) {
            $threshold = math_multiply($user->first_trading_deposit_usd, 2);
            $earnings = $user->cumulative_earnings_usd ?? '0';
            if (math_compare($earnings, $threshold) >= 0) {
                $user->excluded_from_transfer_fee = true;
                $user->save();
            }
        }

        return response()->json([
            'success' => true,
            'commission' => $commission,
            'credited' => $credited,
            'balances' => [
                'balance_in_wallet' => $wallet->balance_in_wallet,
                'balance_in_trade' => $wallet->balance_in_trade,
            ],
        ]);
    }

    /**
     * Get Currency Balance
     *
     * Retrieves the balance for a specific currency.
     * Can return either funding (account) or trading balance.
     *
     * @operationId getCurrencyBalance
     * @authenticated
     *
     * @return \Illuminate\Http\JsonResponse
     */
    #[QueryParameter('currency', description: 'The currency ID', required: true, type: 'integer', example: 1)]
    #[QueryParameter('type', description: 'Balance type: "account" (funding) or "trade" (trading)', type: 'string', example: 'trade')]
    public function getBalance()
    {
        $walletRepository = new WalletRepository();

        $wallet = $walletRepository->getWalletByCurrency(auth()->user()->getAuthIdentifier(), request()->get('currency'), false);

        if(!$wallet) {
            return response()->json(['success' => false, 'message' => __('Wallet not found')], 422);
        }

        $type = request()->get('type', 'account');

        $balance = $type == 'trade' ? $wallet->balance_in_trade : $wallet->balance_in_wallet;

        return response()->json(['success' => true, 'balance' => math_formatter($balance, 8)]);
    }
}
