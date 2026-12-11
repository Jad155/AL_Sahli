<?php

namespace App\DTOs;

use App\Enums\PriceTier;

final readonly class StartInvoiceData
{
    public function __construct(
        public ?int $customerId,
        public int $sellerId,
        public ?PriceTier $priceTier, // null = حسب دور الزبون (أو عموم بدون زبون)
        public ?string $notes,
    ) {}
}