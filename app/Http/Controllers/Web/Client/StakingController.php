<?php

namespace App\Http\Controllers\Web\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Staking\StakingPurchaseRequest;
use App\Http\Requests\Web\Staking\StakingRedeemRequest;
use App\Http\Resources\Staking\Staking as StakingResource;
use App\Http\Resources\Staking\StakingCollection;
use App\Http\Resources\Staking\StakingUserCollection;
use App\Models\Staking\Staking;
use App\Models\Staking\StakingUser;
use App\Repositories\Staking\StakingRepository;
use App\Repositories\Staking\StakingUserRepository;
use App\Repositories\Wallet\WalletRepository;
use App\Services\Wallet\WalletService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Inertia\Inertia;

class StakingController extends Controller
{

    public function index($sort = "all")
    {
        // staking index
        $stakings = [];

        if(auth()->user() && $sort == "my") {
            $stakings = new StakingUserCollection((new StakingUserRepository())->get(false, auth()->user()));
        } elseif($sort == "all") {
            $stakings = new StakingCollection((new StakingRepository())->get(false));
        }

        return Inertia::render('Staking/Stakings', [
            'stakings' => $stakings,
            'sort' => $sort
        ]);
    }


    public function show(Staking $staking)
    {
        $staking = (new StakingRepository())->getStakingById($staking->id);

        $walletRepository = new WalletRepository();

        $wallet = null;
        $balance = 0;

        if(auth()->user()) {
            $wallet = $walletRepository->getWalletByCurrency(auth()->user()->getAuthIdentifier(), $staking->currency_id, false);
            $balance = $wallet ? $wallet->balance_in_wallet : 0;
        }

        if(!$staking) {
            throw new ModelNotFoundException();
        }

        return Inertia::render('Staking/Staking', [
            'staking' => new StakingResource($staking),
            'balance' => $balance
        ]);
    }

    public function submit(StakingPurchaseRequest $request) {

        $staking = Staking::where('id', $request->get('id'))->lockForUpdate()->first();

        if (!$staking) {
            return response()->json(['success' => false, 'message' => 'Staking not found'], 404);
        }

        $user = auth()->user();
        $days = $request->get('days');
        $amount = $request->get('amount');

        // Validate APY exists for the selected days
        $apy = get_apy_by_day($days, $staking->allowed_days, $staking->rewards_percentage);
        
        if ($apy === null) {
            return response()->json(['success' => false, 'message' => 'Invalid staking duration'], 422);
        }

        $wallet = (new WalletRepository())->getWalletByCurrency($user->id, $staking->currency->id, false);

        if (!$wallet) {
            return response()->json(['success' => false, 'message' => 'Wallet not found'], 404);
        }

        // Check sufficient balance
        if (math_compare($wallet->balance_in_wallet, $amount) < 0) {
            return response()->json(['success' => false, 'message' => 'Insufficient balance'], 422);
        }

        (new WalletService())->decrease($wallet, $amount, 'wallet');

        $valueDate = Carbon::now()->addDays(1);

        $stakingUser = new StakingUser();
        $stakingUser->user_id = $user->id;
        $stakingUser->staking_id = $staking->id;
        $stakingUser->currency_id = $staking->currency_id;
        $stakingUser->amount = $amount;
        $stakingUser->days = $days;
        $stakingUser->apy = $apy;
        $stakingUser->reward = '0';
        $stakingUser->value_date = $valueDate->format('Y-m-d 00:00:00');
        $stakingUser->redemption_date = $valueDate->addDays((int)$days)->format('Y-m-d 00:00:00');
        $stakingUser->save();

        return response()->json(['success' => true]);

    }

    public function redeem(StakingRedeemRequest $request) {

        $staking = StakingUser::where('id', $request->get('id'))->with('currency')->lockForUpdate()->first();

        $user = auth()->user();

        $wallet = (new WalletRepository())->getWalletByCurrency($user->id, $staking->currency->id, false);
        
        // Return principal amount + accumulated rewards
        $totalAmount = math_sum($staking->amount, $staking->reward ?? '0');
        (new WalletService())->increase($wallet, $totalAmount, 'wallet');

        $staking->status = "redeemed";
        $staking->save();

        return response()->json(['success' => true]);
    }

    public function redemptionCalculate(Request $request) {

        $date = Carbon::now()->addDays(1);

        return response()->json([
            'value_date' => $date->format('Y-m-d 00:00:00'),
            'redemption_date' => $date->addDays((int)$request->get('days'))->format('Y-m-d 00:00:00')
        ]);
    }
}
