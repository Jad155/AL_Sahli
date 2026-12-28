<?php

namespace App\Repositories\Eloquent;

use App\Contracts\Repositories\ExchangeRateRepositoryInterface;
use App\Models\ExchangeRate;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class EloquentExchangeRateRepository implements ExchangeRateRepositoryInterface
{
    public function currentRate(): float
    {
        $rate = ExchangeRate::query()->latest('id')->value('usd_to_syp');

        return (float) ($rate ?? config('pricing.default_usd_to_syp'));
    }

    public function rateAt(CarbonInterface $at): ?float
    {
        $rate = ExchangeRate::query()->where('created_at', '<=', $at)->latest('id')->value('usd_to_syp');

        return $rate === null ? null : (float) $rate;
    }

    public function history(int $perPage = 10): LengthAwarePaginator
    {
        return ExchangeRate::query()
            ->with('setBy')
            ->latest('id')
            ->paginate($perPage);
    }

    public function create(float $usdToSyp, int $setBy): ExchangeRate
    {
        return ExchangeRate::create([
            'usd_to_syp' => $usdToSyp,
            'set_by' => $setBy,
        ]);
    }
}   