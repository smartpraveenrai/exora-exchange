<?php

namespace App\Http\Controllers\Web\Admin;

use App\Console\Commands\Bnb\MonitorBepDepositsCommand;
use App\Console\Commands\Bnb\MonitorBnbDepositsCommand;
use App\Console\Commands\Ethereum\MonitorErcDepositsCommand;
use App\Console\Commands\Ethereum\MonitorEthereumDepositsCommand;
use App\Console\Commands\Polygon\MonitorMatic20DepositsCommand;
use App\Console\Commands\Polygon\MonitorMaticDepositsCommand;
use App\Console\Commands\Tron\MonitorTrcDepositsCommand;
use App\Console\Commands\Tron\MonitorTrxDepositsCommand;
use App\Console\Commands\Customtoken\HandleDeposit;
use App\Console\Commands\Customtoken\MonitorTokenDepositsCommand;
use App\Events\WalletUpdated;
use App\Http\Controllers\Controller;
use App\Http\Resources\Currency\CurrencyLiteCollection;
use App\Models\Bonus\DepositBonus;
use App\Models\Currency\Currency;
use App\Models\Deposit\Deposit;
use App\Models\Deposit\FiatDeposit;
use App\Models\Network\Network;
use App\Models\Option\Option;
use App\Models\Wallet\Wallet;
use App\Models\Wallet\WalletAddress;
use App\Models\Withdrawal\FiatWithdrawal;
use App\Models\Withdrawal\Withdrawal;
use App\Modules\P2P\Repositories\PeerTrade\PeerOrderRepository;
use App\Repositories\Currency\CurrencyRepository;
use App\Repositories\Deposit\DepositRepository;
use App\Repositories\Deposit\FiatDepositRepository;
use App\Repositories\Launchpad\LaunchpadRepository;
use App\Repositories\Lending\LendingUserRepository;
use App\Repositories\Network\NetworkRepository;
use App\Repositories\Option\OptionRepository;
use App\Repositories\Staking\StakingUserRepository;
use App\Repositories\FundingFeeDistributionRepository;
use App\Repositories\Transaction\FuturesTransactionRepository;
use App\Repositories\Transaction\ReferralTransactionRepository;
use App\Repositories\Transaction\TransactionRepository;
use App\Repositories\Wallet\WalletRepository;
use App\Repositories\Wallet\TransferCommissionRepository;
use App\Repositories\Withdrawal\FiatWithdrawalRepository;
use App\Repositories\Withdrawal\WithdrawalRepository;
use App\Services\Wallet\WalletService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Setting;

class ReportController extends Controller
{

    public function bonuses() {

        $repository = new \App\Repositories\Bonus\DepositBonusRepository();
        $bonuses = $repository->getReport();

        return \Inertia\Inertia::render('Admin/Reports/Bonuses', [
            'filters' => request()->all(['search']),
            'bonuses' => $bonuses,
        ]);
    }

    public function walletAdjustments() {
        $repository = new \App\Repositories\Wallet\WalletAdjustmentRepository();
        $records = $repository->getReport();
        return Inertia::render('Admin/Reports/WalletAdjustments', [
            'filters' => request()->all(['search', 'referrer']),
            'records' => $records,
        ]);
    }
    public function index() {
        return Redirect::route('admin.reports.wallets.system');
    }

    public function deposits() {

        $depositRepository = new DepositRepository();

        $deposits = $depositRepository->getReport();

        $currencies = new CurrencyLiteCollection((new CurrencyRepository())->all(false, false, [], 'coin'));

        return Inertia::render('Admin/Reports/Deposits', [
            'filters' => request()->all(['search', 'type', 'referrer']),
            'deposits' => $deposits,
            'currencies' => $currencies,
        ]);
    }

    public function resyncDeposit(Request $request) {

        $deposit = Deposit::where('id', $request->get('id'))->first();

        if(!$deposit) return response()->json(['success' => false]);

        $deposit->wallet_transfer_status = DEPOSIT_PENDING;
        $deposit->updated_at = Carbon::now();
        $deposit->update();

        return response()->json(['success' => true]);
    }

    public function recheckDeposit(Request $request) {

        $address = $request->get('address');

        $wallet = WalletAddress::with(['wallet.currency', 'user'])->where('address', $address)->orWhere('address', mb_strtolower($address))->first();

        if(!$wallet) return response()->json(['success' => false]);

        $network = $wallet->network_id;

        if($network == NETWORK_BNB) {
            $currency = (new CurrencyRepository())->getCurrencyBySymbol('BNB');
            (new MonitorBnbDepositsCommand())->check($wallet, $currency);
            sleep(1);
            (new MonitorBnbDepositsCommand())->check($wallet, $currency);
        }

        if($network == NETWORK_BEP) {
            (new MonitorBepDepositsCommand())->check($wallet);
            sleep(1);
            (new MonitorBepDepositsCommand())->check($wallet);
        }

        if($network == NETWORK_ETH) {
            $currency = (new CurrencyRepository())->getCurrencyBySymbol('ETH');
            (new MonitorEthereumDepositsCommand())->check($wallet, $currency);
            sleep(1);
            (new MonitorEthereumDepositsCommand())->check($wallet, $currency);
        }

        if($network == NETWORK_ERC) {
            (new MonitorErcDepositsCommand())->check($wallet);
            sleep(1);
            (new MonitorErcDepositsCommand())->check($wallet);
        }

        if($network == NETWORK_MATIC) {
            $currency = (new CurrencyRepository())->getCurrencyBySymbol('POL');
            (new MonitorMaticDepositsCommand())->check($wallet, $currency);
            sleep(1);
            (new MonitorMaticDepositsCommand())->check($wallet, $currency);
        }

        if($network == NETWORK_MATIC20) {
            (new MonitorMatic20DepositsCommand())->check($wallet);
            sleep(1);
            (new MonitorMatic20DepositsCommand())->check($wallet);
        }

        if($network == NETWORK_TRX) {
            $currency = (new CurrencyRepository())->getCurrencyBySymbol('TRX');
            (new MonitorTrxDepositsCommand())->check($wallet, $currency);
            sleep(1);
            (new MonitorTrxDepositsCommand())->check($wallet, $currency);
        }

        if($network == NETWORK_TRC) {
            (new MonitorTrcDepositsCommand())->check($wallet);
            sleep(1);
            (new MonitorTrcDepositsCommand())->check($wallet);
        }

        if($network == NETWORK_CUSTOMTOKEN_TOKEN) {
            (new MonitorTokenDepositsCommand())->check($wallet);
            sleep(1);
            (new MonitorTokenDepositsCommand())->check($wallet);
        }

        if($network == NETWORK_CUSTOMTOKEN_NETWORK) {
            $currency = (new CurrencyRepository())->getCurrencyBySymbol('CUSTOMTOKEN');
            (new HandleDeposit())->check($wallet, $currency);
            sleep(1);
            (new HandleDeposit())->check($wallet, $currency);
        }

        return response()->json(['success' => true]);
    }

    public function fiatDeposits() {

        $depositRepository = new FiatDepositRepository();

        $deposits = $depositRepository->getReport();

        return Inertia::render('Admin/Reports/FiatDeposits', [
            'filters' => request()->all(['search', 'type', 'referrer']),
            'deposits' => $deposits,
        ]);
    }

    public function withdrawals() {

        $withdrawalRepository = new WithdrawalRepository();

        $withdrawals = $withdrawalRepository->getReport();

        $withdrawals->data = collect($withdrawals->items())->map(function($withdrawal){

            $item = $withdrawal;

            if($item->network_id == NETWORK_ERC) {
                $item->wallet_balance = $item->currency->wallet_balance_erc;
            } elseif($item->network_id == NETWORK_BEP) {
                $item->wallet_balance = $item->currency->wallet_balance_bep;
            } elseif($item->network_id == NETWORK_TRC) {
                $item->wallet_balance = $item->currency->wallet_balance_trc;
            } elseif($item->network_id == NETWORK_MATIC20) {
                $item->wallet_balance = $item->currency->wallet_balance_matic;
            } elseif($item->network_id == NETWORK_SOL_SPL) {
                $item->wallet_balance = $item->currency->wallet_balance_sol;
            } else {
                $item->wallet_balance = $item->currency->wallet_balance;
            }

            return $item;
        });

        return Inertia::render('Admin/Reports/Withdrawals', [
            'filters' => request()->all(['search', 'type', 'referrer']),
            'withdrawals' => $withdrawals,
        ]);
    }

    public function fiatWithdrawals() {

        $withdrawalRepository = new FiatWithdrawalRepository();

        $withdrawals = $withdrawalRepository->getReport();

        return Inertia::render('Admin/Reports/FiatWithdrawals', [
            'filters' => request()->all(['search', 'referrer']),
            'withdrawals' => $withdrawals,
        ]);
    }

    public function trades() {

        $transactionRepository = new TransactionRepository();

        $transactions = $transactionRepository->getReport();

        return Inertia::render('Admin/Reports/Trades', [
            'filters' => request()->all(['search', 'type', 'referrer', 'period']),
            'transactions' => $transactions,
        ]);
    }

    public function tradesExport() {
        // Stream a CSV export of trades with current filters and optional datetime range
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            // CSV header
            fputcsv($out, [
                'ID', 'Market', 'Side', 'Order Type', 'Executed Price', 'Fee', 'Amount (Base)', 'Amount (Quote)', 'User Email', 'User ID', 'Date'
            ]);

            // Build query similar to TransactionRepository::getReport() but without pagination
            $query = \App\Models\Transaction\Transaction::query();
            $query->filter(request()->only(['search', 'referrer']))->orderByLatest();
            $query->has('market')->has('user');
            $query->with(['market.quoteCurrency', 'market.baseCurrency', 'user']);

            // Apply datetime range if provided
            $period = request()->get('period', []);
            $start = null; $end = null;
            if (is_array($period)) {
                if (!empty($period[0])) {
                    $start = $period[0];
                    // If only date provided, normalize to start of day
                    if (strlen($start) <= 10) { // format like Y-m-d
                        $start .= ' 00:00:01';
                    }
                }
                if (!empty($period[1])) {
                    $end = $period[1];
                    // If only date provided, normalize to end of day
                    if (strlen($end) <= 10) { // format like Y-m-d
                        $end .= ' 23:59:59';
                    }
                }
            }
            if ($start && $end) {
                $query->whereBetween('created_at', [$start, $end]);
            }

            $query->chunk(1000, function ($rows) use ($out) {
                foreach ($rows as $t) {
                    // Market name and symbols are accessible via relations loaded above
                    $marketName = optional($t->market)->name ?? '';
                    $baseSymbol = optional(optional($t->market)->baseCurrency)->symbol ?? '';
                    $quoteSymbol = optional(optional($t->market)->quoteCurrency)->symbol ?? '';

                    fputcsv($out, [
                        $t->id,
                        $marketName,
                        $t->order_side,
                        $t->order_type,
                        $t->price,
                        $t->fee,
                        // Keep amount columns matching UI semantics
                        $t->base_currency . ' ' . $baseSymbol,
                        $t->quote_currency . ' ' . $quoteSymbol,
                        optional($t->user)->email,
                        optional($t->user)->id,
                        $t->created_at,
                    ]);
                }
            });

            fclose($out);
        }, 'admin_trades_export.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public function futures() {

        $transactionRepository = new FuturesTransactionRepository();

        $transactions = $transactionRepository->getReport();

        return Inertia::render('Admin/Reports/Futures', [
            'filters' => request()->all(['search', 'type', 'referrer', 'period']),
            'transactions' => $transactions,
        ]);

    }

    public function fundingFeeDistributions() {
        $repository = new FundingFeeDistributionRepository();
        $distributions = $repository->getReport();

        return Inertia::render('Admin/Reports/FundingFeeDistributions', [
            'filters' => request()->all(['user_id', 'market', 'start_date', 'end_date', 'search']),
            'distributions' => $distributions,
        ]);
    }

    public function futuresExport() {
        // Stream CSV of futures contracts with optional date range
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'ID', 'Market', 'Position', 'Entry Price', 'Liquidation Price', 'PNL %', 'Position Size', 'Leverage', 'Released Amount', 'Status', 'User Email', 'User ID', 'Date'
            ]);

            $query = \App\Models\Order\FuturesContract::query();
            $query->filterUser(request()->only(['market', 'type']))->orderByLatest();
            $query->has('market')->has('user');
            $query->with(['market.quoteCurrency', 'market.baseCurrency', 'user']);

            // Apply datetime range if provided
            $period = request()->get('period', []);
            $start = null; $end = null;
            if (is_array($period)) {
                if (!empty($period[0])) {
                    $start = $period[0];
                    if (strlen($start) <= 10) { $start .= ' 00:00:01'; }
                }
                if (!empty($period[1])) {
                    $end = $period[1];
                    if (strlen($end) <= 10) { $end .= ' 23:59:59'; }
                }
            }
            if ($start && $end) {
                $query->whereBetween('created_at', [$start, $end]);
            }

            $query->chunk(1000, function ($rows) use ($out) {
                foreach ($rows as $t) {
                    fputcsv($out, [
                        $t->id,
                        optional($t->market)->name,
                        $t->is_long ? 'Long' : 'Short',
                        $t->price,
                        $t->liquidation_price,
                        $t->pnl,
                        $t->balance,
                        $t->leverage,
                        $t->released_amount,
                        $t->status,
                        optional($t->user)->email,
                        optional($t->user)->id,
                        $t->created_at,
                    ]);
                }
            });

            fclose($out);
        }, 'admin_futures_export.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public function options() {

        $transactionRepository = new OptionRepository();

        $transactions = $transactionRepository->getReport();

        return Inertia::render('Admin/Reports/Options', [
            'filters' => request()->all(['search', 'type', 'referrer', 'period']),
            'transactions' => $transactions,
        ]);

    }

    public function optionsExport() {
        // Stream CSV of options with optional date range
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'ID', 'Market', 'Type', 'Enter Price', 'Closed Price', 'Period', 'Amount', 'User Email', 'User ID', 'Status', 'PNL', 'Template Used', 'Date'
            ]);

            $query = \App\Models\Option\Option::query();
            $query->filter(request()->only(['search', 'referrer']))->orderByLatest();
            $query->has('market')->has('user')->has('currency');
            $query->with(['market', 'currency', 'user']);

            $period = request()->get('period', []);
            $start = null; $end = null;
            if (is_array($period)) {
                if (!empty($period[0])) { $start = $period[0]; if (strlen($start) <= 10) { $start .= ' 00:00:01'; } }
                if (!empty($period[1])) { $end = $period[1]; if (strlen($end) <= 10) { $end .= ' 23:59:59'; } }
            }
            if ($start && $end) {
                $query->whereBetween('created_at', [$start, $end]);
            }

            $query->chunk(1000, function ($rows) use ($out) {
                foreach ($rows as $t) {
                    fputcsv($out, [
                        $t->id,
                        optional($t->market)->name,
                        $t->type,
                        $t->price,
                        $t->market_price,
                        $t->period,
                        $t->amount . ' ' . (optional($t->currency)->symbol),
                        optional($t->user)->email,
                        optional($t->user)->id,
                        $t->status,
                        $t->status === 'active' ? 'N/A' : ($t->status === 'won' ? '+' . $t->pnl : '-' . $t->amount) . ' ' . (optional($t->currency)->symbol),
                        $t->is_exception ? 'Used (ID: ' . $t->template_id . ')' : 'Not Used',
                        $t->created_at,
                    ]);
                }
            });

            fclose($out);
        }, 'admin_options_export.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public function wallets() {

        $walletRepository = new WalletRepository();

        $wallets = $walletRepository->getReport();

        $search = request()->get('search');
        $type = request()->get('type', 'all');

        $referrer = request()->get('referrer');

        $user = request()->get('user');

        return Inertia::render('Admin/Reports/Wallets', [
            'filters' => [
                'search' => $search,
                'type' => $type,
                'referrer' => $referrer,
                'user' => $user
            ],
            'wallets' => $wallets,
        ]);
    }

    public function transferWallets(Request $request) {

        $walletRepository = new WalletRepository();

        $wallet = $walletRepository->getWallet($request->get('wallet'));

        $amount = (float)$request->get('amount');
        $note = trim((string)$request->get('note'));

        if ($note === '') {
            return response()->json(['success' => false, 'message' => 'Note is required'], 422);
        }

        if ($amount < 0) {
            // Record negative adjustment and decrease wallet
            (new \App\Repositories\Wallet\WalletAdjustmentRepository())->store([
                'user_id' => $wallet->user_id,
                'currency_id' => $wallet->currency->id,
                'wallet_id' => $wallet->id,
                'amount' => $amount, // store negative amount
                'note' => $note,
            ]);
            (new \App\Services\Wallet\WalletService())->decrease($wallet, abs($amount), 'wallet');
        } else {
            // Positive funding - store meta with note
            $walletRepository->depositInternal($wallet, $amount, ['note' => $note, 'source' => 'admin_fund']);
        }

        return response()->json(['success' => true]);
    }

    public function finances() {

        $walletRepository = new WalletRepository();

        $wallets = $walletRepository->getReport();

        $type = request()->get('type', 'all');
        $referrer = request()->get('referrer');

        return Inertia::render('Admin/Reports/Finances', [
            'filters' => [
                'type' => $type,
                'referrer' => $referrer,
            ],
        ]);
    }

    public function lendingTransactions() {

        $transactionRepository = new LendingUserRepository();

        $transactions = $transactionRepository->get(true);

        return Inertia::render('Admin/Reports/LendingTransactions', [
            'filters' => request()->all(['search', 'referrer']),
            'transactions' => $transactions,
        ]);
    }

    public function financesFetch() {

        $type = request()->get('type', 'trades');

        $end = Carbon::now()->format('Y-m-d 23:59:59');
        $start = Carbon::now()->format('Y-m-d 00:00:01');

        $period = request()->get('period', []);

        $period[0] = isset($period[0]) ? $period[0] . ' 00:00:01' : $start;
        $period[1] = isset($period[1]) ? $period[1] . ' 23:59:59' : $end;

        $reports = [];

        if($type == "trades") {
            $repository = new TransactionRepository();
            $reports = $repository->getStatReport($period);
        }

        if($type == "deposits") {
            $repository = new DepositRepository();
            $reports = $repository->getStatReport($period);
        }

        if($type == "withdrawals") {
            $repository = new WithdrawalRepository();
            $reports = $repository->getStatReport($period);
        }

        if($type == "fiat_deposits") {
            $repository = new FiatDepositRepository();
            $reports = $repository->getStatReport($period);
        }

        if($type == "fiat_withdrawals") {
            $repository = new FiatWithdrawalRepository();
            $reports = $repository->getStatReport($period);
        }

        if($type == "peer_trades") {
            $repository = new PeerOrderRepository();
            $reports = $repository->getStatReport($period);
        }

        if($type == "options") {
            $repository = new OptionRepository();
            $reports = $repository->getStatReport($period);
            if(isset($reports[0]->income)) {
                $income = $reports[0]->income;
                $reports[0]->income = $income > 0 ? 0 - $income : $income;
            }
        }

        if($type == "futures") {
            $repository = new FuturesTransactionRepository();
            $reports = $repository->getStatReport($period);
        }

        return response()->json([
            $type => $reports,
        ]);
    }

    public function financesExport() {
        // Export aggregated finances report based on selected type and period
        return response()->streamDownload(function () {
            $type = request()->get('type', 'trades');

            // Normalize period like financesFetch
            $endDefault = Carbon::now()->format('Y-m-d 23:59:59');
            $startDefault = Carbon::now()->format('Y-m-d 00:00:01');
            $period = request()->get('period', []);
            $start = isset($period[0]) && $period[0] ? (strlen($period[0]) <= 10 ? ($period[0] . ' 00:00:01') : $period[0]) : $startDefault;
            $end = isset($period[1]) && $period[1] ? (strlen($period[1]) <= 10 ? ($period[1] . ' 23:59:59') : $period[1]) : $endDefault;

            // Fetch data per type
            $reports = [];
            if ($type === 'trades') {
                $repository = new TransactionRepository();
                $reports = $repository->getStatReport([$start, $end]);
            } elseif ($type === 'deposits') {
                $repository = new DepositRepository();
                $reports = $repository->getStatReport([$start, $end]);
            } elseif ($type === 'withdrawals') {
                $repository = new WithdrawalRepository();
                $reports = $repository->getStatReport([$start, $end]);
            } elseif ($type === 'fiat_deposits') {
                $repository = new FiatDepositRepository();
                $reports = $repository->getStatReport([$start, $end]);
            } elseif ($type === 'fiat_withdrawals') {
                $repository = new FiatWithdrawalRepository();
                $reports = $repository->getStatReport([$start, $end]);
            } elseif ($type === 'peer_trades') {
                $repository = new PeerOrderRepository();
                $reports = $repository->getStatReport([$start, $end]);
            } elseif ($type === 'options') {
                $repository = new OptionRepository();
                $reports = $repository->getStatReport([$start, $end]);
                if(isset($reports[0]->income)) {
                    $income = $reports[0]->income;
                    $reports[0]->income = $income > 0 ? 0 - $income : $income;
                }
            } elseif ($type === 'futures') {
                $repository = new FuturesTransactionRepository();
                $reports = $repository->getStatReport([$start, $end]);
            }

            $out = fopen('php://output', 'w');

            // Write headers according to the type (matching table columns)
            switch ($type) {
                case 'trades':
                    fputcsv($out, ['Market', 'Income From Trades', 'Referral Earnings', 'Number of Trades', 'Base Volume', 'Quote Volume']);
                    foreach ($reports as $r) {
                        fputcsv($out, [
                            $r->name,
                            $r->income . ' ' . ($r->symbol ?? ''),
                            $r->referrals . ' ' . ($r->symbol ?? ''),
                            $r->total,
                            $r->basevolume . ' ' . ($r->basesymbol ?? ''),
                            $r->quotevolume . ' ' . ($r->symbol ?? ''),
                        ]);
                    }
                    break;
                case 'peer_trades':
                    fputcsv($out, ['Pair', 'Maker Income', 'Taker Income', 'Total Income', 'Number of Trades']);
                    foreach ($reports as $r) {
                        $totalIncome = (float)$r->maker_income + (float)$r->taker_income;
                        fputcsv($out, [
                            $r->name,
                            $r->maker_income . ' ' . ($r->symbol ?? ''),
                            $r->taker_income . ' ' . ($r->symbol ?? ''),
                            $totalIncome . ' ' . ($r->symbol ?? ''),
                            $r->total,
                        ]);
                    }
                    break;
                case 'deposits':
                case 'withdrawals':
                case 'fiat_deposits':
                case 'fiat_withdrawals':
                    fputcsv($out, ['Currency', ucfirst(explode('_', $type)[0]) . ' Amount', 'Income From ' . ucfirst(str_replace('_', ' ', $type)), 'Number of ' . ucfirst(str_replace('_', ' ', $type))]);
                    foreach ($reports as $r) {
                        fputcsv($out, [
                            $r->name,
                            $r->volume . ' ' . $r->name,
                            $r->income . ' ' . $r->name,
                            $r->total,
                        ]);
                    }
                    break;
                case 'options':
                    fputcsv($out, ['Pair', 'Income', 'Number of Bids']);
                    foreach ($reports as $r) {
                        fputcsv($out, [
                            $r->pair,
                            $r->income . ' ' . ($r->symbol ?? ''),
                            $r->total,
                        ]);
                    }
                    break;
                case 'futures':
                    fputcsv($out, ['Pair', 'Income', 'Number of Positions']);
                    foreach ($reports as $r) {
                        fputcsv($out, [
                            $r->pair,
                            $r->income . ' ' . ($r->symbol ?? ''),
                            $r->total,
                        ]);
                    }
                    break;
                default:
                    fputcsv($out, ['No data']);
            }

            fclose($out);
        }, 'admin_finances_export.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }



    public function systemWallets() {

        $currencyRepository = new CurrencyRepository();

        $requests = request()->only(['search','type']);

        $currencies = $currencyRepository->getReport($requests);

        $search = request()->get('search');
        $type = request()->get('type', 'all');
        $referrer = request()->get('referrer');

        return Inertia::render('Admin/Reports/SystemWallets', [
            'filters' => [
                'search' => $search,
                'type' => $type,
                'referrer' => $referrer
            ],
            'currencies' => $currencies,
        ]);
    }

    public function referralTransactions() {

        $transactionRepository = new ReferralTransactionRepository();

        $transactions = $transactionRepository->getReport();

        return Inertia::render('Admin/Reports/ReferralTransactions', [
            'filters' => request()->all(['search', 'referrer']),
            'transactions' => $transactions,
        ]);
    }

    public function launchpadTransactions() {

        $transactionRepository = new LaunchpadRepository();

        $transactions = $transactionRepository->getReport();

        return Inertia::render('Admin/Reports/LaunchpadTransactions', [
            'filters' => request()->all(['search','referrer']),
            'transactions' => $transactions,
        ]);
    }

    public function stakingTransactions() {

        $transactionRepository = new StakingUserRepository();

        $transactions = $transactionRepository->get(true);

        return Inertia::render('Admin/Reports/StakingTransactions', [
            'filters' => request()->all(['search', 'referrer']),
            'transactions' => $transactions,
        ]);
    }

    public function transferCommissions() {

        $repository = new TransferCommissionRepository();
        $commissions = $repository->getReport();

        return Inertia::render('Admin/Reports/TransferCommissions', [
            'filters' => request()->all(['search', 'referrer', 'period']),
            'commissions' => $commissions,
        ]);
    }

    public function transferCommissionsExport() {
        // Stream CSV of transfer commissions with optional date range
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'ID', 'User Email', 'Currency', 'Direction', 'Transfer Amount', 'Percent (%)', 'Commission Amount', 'Credited Amount', 'Date'
            ]);

            $query = \App\Models\Wallet\TransferCommission::query();
            $query->filter(request()->only(['search', 'referrer']))->orderByLatest();
            $query->has('currency')->has('user');
            $query->with(['currency', 'user']);

            $period = request()->get('period', []);
            $start = null; $end = null;
            if (is_array($period)) {
                if (!empty($period[0])) { $start = $period[0]; if (strlen($start) <= 10) { $start .= ' 00:00:01'; } }
                if (!empty($period[1])) { $end = $period[1]; if (strlen($end) <= 10) { $end .= ' 23:59:59'; } }
            }
            if ($start && $end) {
                $query->whereBetween('created_at', [$start, $end]);
            }

            $query->chunk(1000, function ($rows) use ($out) {
                foreach ($rows as $c) {
                    fputcsv($out, [
                        $c->id,
                        optional($c->user)->email,
                        optional($c->currency)->symbol,
                        $c->direction,
                        $c->amount . ' ' . (optional($c->currency)->symbol),
                        $c->percent,
                        $c->commission_amount . ' ' . (optional($c->currency)->symbol),
                        $c->credited_amount . ' ' . (optional($c->currency)->symbol),
                        $c->created_at,
                    ]);
                }
            });

            fclose($out);
        }, 'admin_transfer_commissions_export.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * Moderate withdrawal action
     *
     * @return \Illuminate\Http\Response
     */
    public function moderateWithdrawal(Request $request, Withdrawal $withdrawal)
    {
        if($request->get('manual')) {

            $result = (new WithdrawalRepository())->moderateManual($withdrawal, $request->get('txn'));


            return Redirect::route('admin.reports.withdrawals');
        }

        $result = (new WithdrawalRepository())->moderate($withdrawal, $request->get('action'), $request->get('txn'));

        return Redirect::route('admin.reports.withdrawals');
    }


    /**
     * Moderate Fiat Deposit
     */
    public function moderateFiatDeposit(Request $request, FiatDeposit $deposit) {

        $result = (new FiatDepositRepository())->moderate($deposit, $request->get('action'));

        return Redirect::route('admin.reports.deposits.fiat');
    }

    /**
     * Moderate Fiat Withdrawal
     */
    public function moderateFiatWithdrawal(Request $request, FiatWithdrawal $withdrawal) {

        $result = (new FiatWithdrawalRepository())->moderate($withdrawal, $request->get('action'));

        return Redirect::route('admin.reports.withdrawals.fiat');
    }

    public function closeOption(Request $request)
    {
        $id = $request->get('id');

        $option = Option::where('id', $id)->where('status', 'scheduled')->lockForUpdate()->first();

        if (!$option) {
            return response()->json(['success' => false, 'error' => 'Only active options can be closed'], 422);
        }

        $option->status = 'closed';
        $option->pnl = 0;
        $option->save();

        $wallet = (new WalletRepository())->getWalletByCurrency($option->user_id, $option->currency_id);
        (new WalletService())->increase($wallet, $option->amount, 'trade');
        event(new WalletUpdated($wallet));

        return response()->json(['success' => true]);
    }

}
