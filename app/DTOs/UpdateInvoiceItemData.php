<?php

namespace App\DTOs;

use App\Enums\Currency;
use App\Enums\PriceTier;

final readonly class UpdateInvoiceItemData
{
    public function __construct(
        public ?int $quantity,
        public ?float $adjustedUnitPrice,
        public Currency $currency,
        public int $actorId,
        public ?PriceTier $priceTier = null,
        public ?string $reason = null,
        public ?int $productUnitId = null,
    ) {}
}