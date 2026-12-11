<?php

namespace App\DTOs;

use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Enums\PaymentMode;

/** خطة الدفع عند إنهاء الفاتورة */
final readonly class PaymentPlanData
{
    public function __construct(
        public PaymentMode $mode,
        public ?float $amount,
        public Currency $currency,
        public PaymentMethod $method,
        public ?string $dueDate,
        public ?string $note,
    ) {}
}