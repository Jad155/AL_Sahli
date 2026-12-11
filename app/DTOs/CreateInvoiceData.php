<?php

namespace App\DTOs;

use App\Enums\Currency;
use App\Enums\SaleType;

final readonly class CreateInvoiceData
{
    /** @param list<InvoiceItemData> $items */
    public function __construct(
        public ?int $customerId,
        public int $sellerId,
        public SaleType $saleType,
        public Currency $currency,
        public ?string $notes,
        public array $items,
        public PaymentPlanData $payment,
    ) {}
}