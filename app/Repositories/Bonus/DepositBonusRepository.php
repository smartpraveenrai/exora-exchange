<?php

namespace App\Repositories\Bonus;

use App\Models\Bonus\DepositBonus;

class DepositBonusRepository
{
    protected $model;

    public function __construct()
    {
        $this->model = new DepositBonus();
    }

    public function store(array $data): DepositBonus
    {
        return $this->model->create($data);
    }

    public function findExisting(string $depositId, int $userId, string $type): ?DepositBonus
    {
        return DepositBonus::where('deposit_id', $depositId)
            ->where('user_id', $userId)
            ->where('type', $type)
            ->first();
    }

    public function getReport()
    {
        $q = DepositBonus::query();
        $q->with(['user', 'sourceUser', 'currency']);
        $q->orderBy('created_at', 'desc');
        return $q->paginate(50)->withQueryString();
    }

    public function getReportForUser(int $userId)
    {
        $q = DepositBonus::query();
        $q->where('user_id', $userId);
        $q->with(['currency', 'sourceUser']);
        $q->orderBy('created_at', 'desc');
        return $q->paginate(50)->withQueryString();
    }
}
