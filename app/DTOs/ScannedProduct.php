<?php

namespace App\DTOs;

use App\Models\Product;
use App\Models\ProductUnit;

/** نتيجة الباركود: المنتج والوحدة صاحبة الباركود (null = منتج بلا وحدات) */
final readonly class ScannedProduct
{
    public function __construct(
        public Product $product,
        public ?ProductUnit $unit,
    ) {}
}
