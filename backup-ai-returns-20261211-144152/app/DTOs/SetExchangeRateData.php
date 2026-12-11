<?php

namespace App\DTOs;

final readonly class SetExchangeRateData
{
    public function __construct(
        public float $usdToAed,
        public int $setBy,
    ) {}
}