<?php

namespace App\DTOs;

use App\Enums\Currency;
use App\Enums\PaymentMethod;

/** تسديد دين فاتورة (amount = null يعني كل الباقي) */
final readonly class SettleInvoiceData
{
    public function __construct(
        public ?float $amount,
        public Currency $currency,
        public PaymentMethod $method,
        public ?string $note,
        public int $actorId,
    ) {}
}
