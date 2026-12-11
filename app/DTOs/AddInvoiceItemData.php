<?php

namespace App\DTOs;

use App\Enums\Currency;
use App\Enums\StockSource;

final readonly class AddInvoiceItemData
{
    public function __construct(
        public ?int $productId,
        public ?string $barcode,
        public int $quantity,
        public ?float $adjustedUnitPrice,
        public Currency $currency,
        public int $actorId,
        public StockSource $stockSource = StockSource::Invoice,
    ) {}
}