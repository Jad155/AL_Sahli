<?php

namespace App\DTOs;

/**
 * سطر مرتجع: يُحدَّد البند بإحدى الطرق الثلاث
 * invoice_item_id  أو  product_id  أو  barcode
 */
final readonly class ReturnItemData
{
    public function __construct(
        public ?int $invoiceItemId,
        public int $quantity,
        public bool $restock,
        public ?int $productId = null,
        public ?string $barcode = null,
    ) {}
}
