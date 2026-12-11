<?php

namespace App\DTOs;

final readonly class RecognitionResult
{
    /**
     * @param  list<int>  $alternativeIds
     * @param  array<int, float>  $alternativeConfidences  [product_id => confidence]
     */
    public function __construct(
        public ?int $productId,
        public float $confidence,
        public ?string $barcodeRead,
        public array $alternativeIds,
        public ?string $reason,
        public array $alternativeConfidences = [],
    ) {}
}
