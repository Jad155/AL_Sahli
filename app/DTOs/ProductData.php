<?php

namespace App\DTOs;

use Illuminate\Http\UploadedFile;

/** كل الأسعار هون بالدولار (إذا انبعتت بالليرة بتتحول بالـ Request) */
final readonly class ProductData
{
    public function __construct(
        public string $name,
        public ?int $categoryId,
        public ?string $productCode,
        public ?string $manufacturer,
        public ?string $barcode,
        public ?string $description,
        public float $costPriceUsd,       // السعر يلي جايبو فيه
        public float $firstPriceUsd,      // السعر الأول
        public float $secondPriceUsd,     // السعر الثاني
        public int $minStockAlert,
        public bool $isActive,
        public int $initialStock = 0,
        public ?UploadedFile $image = null,
        public array $images = [],       // صور إضافية (UploadedFile[])
        public ?array $only = null,       // بالتعديل: الأعمدة يلي بتتغير بس
    ) {}

    public function toAttributes(): array
    {
        $attributes = [
            'name' => $this->name,
            'category_id' => $this->categoryId,
            'product_code' => $this->productCode,
            'manufacturer' => $this->manufacturer,
            'barcode' => $this->barcode,
            'description' => $this->description,
            'cost_price_usd' => $this->costPriceUsd,
            'first_price_usd' => $this->firstPriceUsd,
            'second_price_usd' => $this->secondPriceUsd,
            'min_stock_alert' => $this->minStockAlert,
            'is_active' => $this->isActive,
        ];

        return $this->only === null ? $attributes : array_intersect_key($attributes, array_flip($this->only));
    }
}
