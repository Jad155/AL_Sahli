<?php

namespace App\Repositories\Eloquent;

use App\Contracts\Repositories\ExchangeRateRepositoryInterface;
use App\Models\ExchangeRate;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class EloquentExchangeRateRepository implements ExchangeRateRepositoryInterface
{
    public function currentRate(): float
    {
        $rate = ExchangeRate::query()->latest('id')->value('usd_to_aed');

        return (float) ($rate ?? config('pricing.default_usd_to_aed'));
    }

    public function history(int $perPage = 10): LengthAwarePaginator
    {
        return ExchangeRate::query()
            ->with('setBy')
            ->latest('id')
            ->paginate($perPage);
    }

    public function create(float $usdToAed, int $setBy): ExchangeRate
    {
        return ExchangeRate::create([
            'usd_to_aed' => $usdToAed,
            'set_by' => $setBy,
        ]);
    }
}   