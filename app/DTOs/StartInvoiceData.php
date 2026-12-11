<?php

namespace App\DTOs;

use App\Enums\SaleType;

final readonly class StartInvoiceData
{
    public function __construct(
        public ?int $customerId,
        public int $sellerId,
        public SaleType $saleType,
        public ?string $notes,
    ) {}
}