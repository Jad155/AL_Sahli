<?php

namespace App\DTOs;

final readonly class SetExchangeRateData
{
    public function __construct(
        public float $usdToSyp,
        public int $setBy,
    ) {}
}