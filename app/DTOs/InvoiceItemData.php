<?php

namespace App\DTOs;

final readonly class InvoiceItemData
{
    public function __construct(
        public int $productId,
        public int $quantity,
        public ?float $adjustedUnitPrice = null,
    ) {}
}