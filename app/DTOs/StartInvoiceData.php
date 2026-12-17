<?php

namespace App\DTOs;

use App\Enums\PriceTier;

final readonly class StartInvoiceData
{
    public function __construct(
        public ?int $customerId,
        public int $sellerId,
        public ?PriceTier $priceTier, // null = حسب فئة سعر الزبون (أو السعر الأول بدون زبون)
        public ?string $notes,
    ) {}
}