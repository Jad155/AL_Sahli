<?php

namespace App\Http\Resources;

use App\DTOs\ScannedProduct;
use App\Enums\PriceTier;
use App\Models\ProductImage;
use App\Services\CurrencyConverter;
use App\Services\ImageUploader;
use App\Support\LinePrice;
use App\Support\PriceName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * الأسعار بالدولار وبالليرة. price_currency = العملة يلي المنتج مسعّر فيها، والتانية محسوبة من سعر الصرف الحالي.
 * السعر الناقص بيطلع صفر واسمه بـ missing_prices.
 * ?price_tier=first|second بيضيف "price" = سعر هالفئة.
 *
 * @mixin \App\Models\Product
 */
class ProductResource extends JsonResource
{
    private ?ScannedProduct $scanned = null;

    /** جواب الباركود: المنتج ومعه matched_unit */
    public static function scanned(ScannedProduct $scanned): self
    {
        $resource = new self($scanned->product);
        $resource->scanned = $scanned;

        return $resource;
    }

    public function toArray(Request $request): array
    {
        $rate = app(CurrencyConverter::class)->rate();
        $tier = PriceTier::tryFrom((string) $request->query('price_tier'));

        $viewsCost = (bool) $request->user()?->role->canViewCostPrice();

        $prices = ['cost' => $this->when($viewsCost, fn () => LinePrice::json(LinePrice::fromUsd((float) $this->cost_price_usd, $rate)))];
        $minPrices = [];

        foreach (PriceTier::cases() as $case) {
            $price = LinePrice::listPrice($this->resource, $case, $rate);
            $lowest = $price?->lowest($this->resource, $case);
            $prices[$case->value] = LinePrice::json($price);
            $minPrices[$case->value] = $lowest === null ? null : LinePrice::json($lowest);
        }

        return [
            'id' => $this->id,
            'name' => $this->name,
            'product_code' => $this->product_code,
            'manufacturer' => $this->manufacturer,
            'barcode' => $this->barcode,
            'description' => $this->description,
            'recognition_texts' => $this->recognition_texts ?? [], // للتعرّف من الصورة بس، مو للعرض على الفواتير
            'image_url' => app(ImageUploader::class)->url($this->image_path),
            // كل الصور بالترتيب (لحد 6)، و image_url هي نفسها الأساسية
            'images' => $this->images->map(fn (ProductImage $image) => [
                'id' => $image->id,
                'url' => app(ImageUploader::class)->url($image->path),
                'sort_order' => $image->sort_order,
                'is_primary' => $image->path === $this->image_path,
            ])->values(),
            'category_key' => $this->mainCategoryKey(), // مفتاح الفئة الرئيسية
            ...$this->mainCategoryInfo(), // main_category_id, first_price_label, second_price_label
            'category' => $this->whenLoaded('category', fn () => $this->category ? [
                'id' => $this->category->id,
                'key' => $this->category->key,
                'name' => $this->category->name,
                'parent' => $this->category->parent ? [
                    'id' => $this->category->parent->id,
                    'key' => $this->category->parent->key,
                    'name' => $this->category->parent->name,
                ] : null,
            ] : null),
            'price_currency' => $this->price_currency->value,
            'prices' => $prices,
            'missing_prices' => $this->missingPrices(), // ما بينباع بهالأسعار (price_missing)
            'cost_missing' => $this->when($viewsCost, fn () => $this->cost_price_usd === null),
            'first_max_discount_percent' => $this->maxDiscountPercent(PriceTier::First),
            'second_max_discount_percent' => $this->maxDiscountPercent(PriceTier::Second),
            'min_prices' => $minPrices, // أقل سعر بيع للأدمن والوركر، null = بلا حد
            'price' => $this->when($tier !== null, fn () => [
                'tier' => $tier->value,
                'tier_label' => PriceName::ofProduct($this->resource, $tier),
            ] + $prices[$tier->value]),
            'units' => ProductUnitResource::ofProduct($this->resource), // فاضية = منتج بلا وحدات
            'matched_unit' => $this->when($this->scanned !== null, fn () => ProductUnitResource::matched($this->resource, $this->scanned->unit)),
            'stock_quantity' => $this->stock_quantity, // بالوحدة الأساسية
            'stock_breakdown' => $this->resource->stockBreakdown(),
            'min_stock_alert' => $this->min_stock_alert,
            'is_low_stock' => $this->isLowStock(),
            'is_active' => $this->is_active,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
