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
        public float $studentPriceUsd,    // سعر الطالب
        public float $doctorPriceUsd,     // سعر الطبيب
        public float $pharmacistPriceUsd, // سعر الصيدلي
        public float $publicPriceUsd,     // سعر العموم
        public int $minStockAlert,
        public bool $isActive,
        public int $initialStock = 0,
        public ?UploadedFile $image = null,
    ) {}

    public function toAttributes(): array
    {
        return [
            'name' => $this->name,
            'category_id' => $this->categoryId,
            'product_code' => $this->productCode,
            'manufacturer' => $this->manufacturer,
            'barcode' => $this->barcode,
            'description' => $this->description,
            'cost_price_usd' => $this->costPriceUsd,
            'student_price_usd' => $this->studentPriceUsd,
            'doctor_price_usd' => $this->doctorPriceUsd,
            'pharmacist_price_usd' => $this->pharmacistPriceUsd,
            'public_price_usd' => $this->publicPriceUsd,
            'min_stock_alert' => $this->minStockAlert,
            'is_active' => $this->isActive,
        ];
    }
}
