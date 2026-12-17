<?php

namespace App\DTOs;

use App\Enums\Currency;
use App\Enums\PriceTier;

final readonly class CreateInvoiceData
{
    /** @param list<InvoiceItemData> $items */
    public function __construct(
        public ?int $customerId,
        public int $sellerId,
        public ?PriceTier $priceTier, // null = حسب فئة سعر الزبون (أو السعر الأول بدون زبون)
        public Currency $currency,
        public ?string $notes,
        public array $items,
        public PaymentPlanData $payment,
    ) {}
}