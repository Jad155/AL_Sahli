<?php

namespace App\DTOs;

use App\Enums\StockMovementType;
use App\Enums\StockSource;

final readonly class StockChangeData
{
    public function __construct(
        public int $productId,
        public int $quantity, // موجب = زيادة، سالب = نقصان
        public StockMovementType $type,
        public StockSource $source,
        public ?int $userId = null,
        public ?int $invoiceId = null,
        public ?string $note = null,
        public ?int $purchaseInvoiceId = null,
    ) {}
}