<?php

namespace App\Contracts\Repositories;

use App\Models\ExchangeRate;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface ExchangeRateRepositoryInterface
{
    public function currentRate(): float;

    public function history(int $perPage = 10): LengthAwarePaginator;

    public function create(float $usdToSyp, int $setBy): ExchangeRate;
}