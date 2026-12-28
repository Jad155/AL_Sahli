<?php

namespace App\DTOs;

use App\Enums\PriceTier;

final readonly class InvoiceItemData
{
    public function __construct(
        public int $productId,
        public int $quantity,
        public ?float $adjustedUnitPrice = null,
        public ?PriceTier $priceTier = null,
        public ?int $productUnitId = null,
    ) {}
}