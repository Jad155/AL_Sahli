<?php

namespace App\DTOs;

use App\Enums\Currency;

final readonly class AdjustInvoicePricesData
{
    /** @param array<int, float> $prices  [invoice_item_id => السعر الجديد] */
    public function __construct(
        public Currency $currency,
        public array $prices,
        public ?string $reason = null,
    ) {}
}