<?php

namespace App\DTOs;

use App\Models\Product;
use App\Models\ProductUnit;
use Illuminate\Support\Collection;

/** نتيجة البحث عن منتج بالصورة أو بالباركود */
final readonly class ProductMatch
{
    public const METHOD_BARCODE = 'barcode';

    public const METHOD_IMAGE = 'image';

    /**
     * @param  Collection<int, Product>  $candidates
     * @param  array<int, float>  $candidateConfidences  [product_id => confidence]
     */
    public function __construct(
        public string $method,
        public ?Product $product,
        public float $confidence,
        public Collection $candidates,
        public ?string $barcodeRead = null,
        public ?string $reason = null,
        public array $candidateConfidences = [],
        public ?ProductUnit $unit = null, // الوحدة صاحبة الباركود، null = ما انقرأ باركود أو المنتج بلا وحدات
    ) {}

    /**
     * كل المنتجات المحتملة مرتبة من الأقرب للأبعد (الأفضل أولاً)
     *
     * @return list<array{product: Product, confidence: float}>
     */
    public function rankedMatches(): array
    {
        $matches = $this->product ? [['product' => $this->product, 'confidence' => $this->confidence]] : [];

        foreach ($this->candidates as $candidate) {
            $matches[] = [
                'product' => $candidate,
                'confidence' => (float) ($this->candidateConfidences[$candidate->id] ?? 0.0),
            ];
        }

        usort($matches, fn ($a, $b) => $b['confidence'] <=> $a['confidence']);

        return $matches;
    }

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
