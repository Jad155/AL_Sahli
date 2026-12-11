<?php

namespace App\DTOs;

final readonly class RecognitionResult
{
    /** @param list<int> $alternativeIds */
    public function __construct(
        public ?int $productId,
        public float $confidence,
        public ?string $barcodeRead,
        public array $alternativeIds,
        public ?string $reason,
    ) {}
}