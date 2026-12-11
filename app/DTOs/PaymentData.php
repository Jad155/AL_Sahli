<?php

namespace App\DTOs;

use App\Enums\Currency;
use App\Enums\PaymentMethod;

final readonly class PaymentData
{
    public function __construct(
        public float $amount,
        public Currency $currency,
        public PaymentMethod $method,
        public ?string $note,
        public int $receivedBy,
    ) {}
}