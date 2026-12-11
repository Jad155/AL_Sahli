<?php

namespace App\DTOs;

use App\Models\Product;
use Illuminate\Support\Collection;

/** نتيجة البحث عن منتج بالصورة أو بالباركود */
final readonly class ProductMatch
{
    public const METHOD_BARCODE = 'barcode';

    public const METHOD_IMAGE = 'image';

    /** @param Collection<int, Product> $candidates */
    public function __construct(
        public string $method,
        public ?Product $product,
        public float $confidence,
        public Collection $candidates,
        public ?string $barcodeRead = null,
        public ?string $reason = null,
    ) {}

    public function found(): bool
    {
        return $this->product !== null;
    }

    public function isConfident(float $threshold): bool
    {
        return $this->product !== null && $this->confidence >= $threshold;
    }

    public function hasCandidates(): bool
    {
        return $this->candidates->isNotEmpty();
    }

    /** @return list<int> */
    public function productIds(): array
    {
        return array_values(array_unique(array_filter([
            $this->product?->id,
            ...$this->candidates->pluck('id')->all(),
        ])));
    }
}
