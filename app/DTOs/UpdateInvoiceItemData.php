<?php

namespace App\DTOs;

use App\Enums\Currency;

final readonly class UpdateInvoiceItemData
{
    public function __construct(
        public ?int $quantity,
        public ?float $adjustedUnitPrice,
        public Currency $currency,
        public int $actorId,
    ) {}
}