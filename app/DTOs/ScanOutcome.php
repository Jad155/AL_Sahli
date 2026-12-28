<?php

namespace App\DTOs;

use App\Enums\AiScanStatus;
use App\Models\AiScan;
use App\Models\Invoice;
use App\Models\Product;
use Illuminate\Support\Collection;

final readonly class ScanOutcome
{
    public function __construct(
        public AiScanStatus $status,
        public ?AiScan $scan,              // null عند الإضافة بالباركود (لا توجد صورة)
        public ?Product $product,
        public Collection $candidates,
        public ?Invoice $invoice,
        public string $method = ProductMatch::METHOD_IMAGE,
        public float $confidence = 0.0,
        public int $quantity = 1,
        public int $baseQuantity = 1, // بالوحدة الأساسية
    ) {}
}
