<?php

namespace App\DTOs;

use Illuminate\Http\UploadedFile;

final readonly class ProductData
{
    public function __construct(
        public string $name,
        public ?string $barcode,
        public ?string $description,
        public float $costPriceUsd,
        public float $wholesalePriceUsd,
        public float $retailPriceUsd,
        public int $minStockAlert,
        public bool $isActive,
        public int $initialStock = 0,
        public ?UploadedFile $image = null,
    ) {}

    public function toAttributes(): array
    {
        return [
            'name' => $this->name,
            'barcode' => $this->barcode,
            'description' => $this->description,
            'cost_price_usd' => $this->costPriceUsd,
            'wholesale_price_usd' => $this->wholesalePriceUsd,
            'retail_price_usd' => $this->retailPriceUsd,
            'min_stock_alert' => $this->minStockAlert,
            'is_active' => $this->isActive,
        ];
    }
}