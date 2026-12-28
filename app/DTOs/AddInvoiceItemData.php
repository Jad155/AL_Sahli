<?php

namespace App\DTOs;

use App\Enums\Currency;
use App\Enums\PriceTier;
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
        public ?PriceTier $priceTier = null, // null = فئة الفاتورة (الافتراضي: الأول)
        public ?string $reason = null, // سبب التعديل على فاتورة نهائية
        public ?int $productUnitId = null, // null = وحدة الباركود، وإلا الوحدة الأساسية
    ) {}
}