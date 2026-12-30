<?php

namespace App\DTOs;

use App\Enums\Currency;
use App\Enums\PriceTier;
use App\Models\Product;
use App\Support\LinePrice;
use App\Support\MoneyRounding;
use App\Support\ProductPrices;
use Illuminate\Http\UploadedFile;

/** الأسعار متل ما انبعتت: البيع بـ priceCurrency والتكلفة بـ costCurrency. null = عملة المنتج الحالية */
final readonly class ProductData
{
    public function __construct(
        public string $name,
        public ?int $categoryId,
        public ?string $productCode,
        public ?string $manufacturer,
        public ?string $barcode,
        public ?string $description,
        public ?float $costPrice,         // السعر يلي جايبو فيه
        public array $prices,             // [first|second => السعر] يلي انبعتوا بس
        public int $minStockAlert,
        public bool $isActive,
        public ?Currency $priceCurrency = null,
        public ?Currency $costCurrency = null,
        public ?float $firstMaxDiscountPercent = null,
        public ?float $secondMaxDiscountPercent = null,
        public int $initialStock = 0,
        public ?UploadedFile $image = null,
        public array $images = [],       // صور إضافية (UploadedFile[])
        public ?array $only = null,       // بالتعديل: الأعمدة يلي بتتغير بس
        public ?array $units = null,      // list<ProductUnitData>: null = ما انبعتت (بتضل)، فاضية = بلا وحدات
        public array $recognitionTexts = [], // نضيفة (RecognitionTexts)
    ) {}

    /** @param  Product|null  $product  المنتج الحالي بالتعديل */
    public function toAttributes(float $rate, ?Product $product = null): array
    {
        $current = $product?->price_currency ?? Currency::Usd;
        $typed = $this->priceCurrency ?? $current;
        $cost = (float) $this->costPrice;
        $costUsd = ($this->costCurrency ?? $typed) === Currency::Syp ? $cost / $rate : $cost;

        $attributes = [
            'name' => $this->name,
            'category_id' => $this->categoryId,
            'product_code' => $this->productCode,
            'manufacturer' => $this->manufacturer,
            'barcode' => $this->barcode,
            'description' => $this->description,
            'recognition_texts' => $this->recognitionTexts ?: null,
            'cost_price' => $this->costPrice,
            'first_max_discount_percent' => $this->firstMaxDiscountPercent,
            'second_max_discount_percent' => $this->secondMaxDiscountPercent,
            'min_stock_alert' => $this->minStockAlert,
            'is_active' => $this->isActive,
        ];

        if ($this->only !== null) {
            $attributes = array_intersect_key($attributes, array_flip($this->only));
        }

        if (array_key_exists('cost_price', $attributes)) {
            unset($attributes['cost_price']);
            $attributes['cost_price_usd'] = $costUsd > 0 ? round($costUsd, 4) : null; // صفر = التكلفة مو معروفة
        }

        $pricesSent = $this->prices !== [] || $this->priceCurrency !== null;

        return $pricesSent && ! $this->echoesUsdOf($product, $rate)
            ? $attributes + ProductPrices::columns($product, $typed, $typed, $this->prices, $rate)
            : $attributes;
    }

    /**
     * نموذج بيعرض ويرجّع الدولار بس (متل اللوحة الحالية) على منتج مسعّر بالليرة:
     * إذا رجّع نفس الدولار يلي وصله فما حدا غيّر السعر، والمنتج بيضل بالليرة.
     */
    private function echoesUsdOf(?Product $product, float $rate): bool
    {
        if ($product?->price_currency !== Currency::Syp || $this->priceCurrency !== Currency::Usd || $this->prices === []) {
            return false;
        }

        foreach ($this->prices as $tier => $price) {
            $shown = LinePrice::listPrice($product, PriceTier::from($tier), $rate)?->usd ?? 0.0;
            if (MoneyRounding::usd($price) !== $shown) {
                return false;
            }
        }

        return true;
    }
}
