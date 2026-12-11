<?php

namespace App\Services;

use App\Contracts\Repositories\ExchangeRateRepositoryInterface;
use App\DTOs\SetExchangeRateData;
use App\Models\ExchangeRate;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ExchangeRateService
{
    public function __construct(
        private readonly ExchangeRateRepositoryInterface $rates,
    ) {}

    public function currentRate(): float
    {
        return $this->rates->currentRate();
    }

    public function history(int $perPage = 10): LengthAwarePaginator
    {
        return $this->rates->history($perPage);
    }

    public function update(SetExchangeRateData $data): ExchangeRate
    {
        return $this->rates->create($data->usdToAed, $data->setBy);
    }
}