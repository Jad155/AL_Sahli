<?php

namespace App\Services;

use App\Contracts\Repositories\ExchangeRateRepositoryInterface;
use App\Enums\Currency;

class CurrencyConverter
{
    public function __construct(
        private readonly ExchangeRateRepositoryInterface $rates
    ) {
    }

    public function rate(): float
    {
        return $this->rates->currentRate();
    }

    public function usdToSyp(
        float|string|null $usd,
        ?float $rate = null
    ): float {
        if ($usd === null || $usd === '') {
            return 0.0;
        }

        $exchangeRate = $rate ?? $this->rate();

        return round((float) $usd * $exchangeRate, 2);
    }

    public function toUsd(
        float $amount,
        Currency $currency,
        ?float $rate = null
    ): float {
        if ($currency === Currency::Syp) {
            $exchangeRate = $rate ?? $this->rate();

            if ($exchangeRate <= 0) {
                throw new \InvalidArgumentException(
                    'Exchange rate must be greater than zero.'
                );
            }

            return round($amount / $exchangeRate, 4);
        }

        return round($amount, 4);
    }
}
