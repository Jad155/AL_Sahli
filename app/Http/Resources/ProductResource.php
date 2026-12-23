<?php

namespace App\Http\Resources;

use App\Enums\PriceTier;
use App\Models\ProductImage;
use App\Services\CurrencyConverter;
use App\Services\ImageUploader;
use App\Support\MoneyRounding;
use App\Support\UsdAmount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * الأسعار بالدولار (بدون تقريب) وبالليرة (مقرّبة).
 * ?price_tier=first|second بيضيف "price" = سعر هالفئة.
 *
 * @mixin \App\Models\Product
 */
class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $rate = app(CurrencyConverter::class)->rate();
        $price = fn ($usd) => ['usd' => UsdAmount::of($usd), 'syp' => MoneyRounding::unitSyp($usd, $rate)];
        $tier = PriceTier::tryFrom((string) $request->query('price_tier'));

        $prices = ['cost' => $this->when(
            (bool) $request->user()?->role->canViewCostPrice(),
            fn () => $price($this->cost_price_usd)
        )];

        foreach (PriceTier::cases() as $case) {
            $prices[$case->value] = $price($this->priceFor($case));
        }

        return [
            'id' => $this->id,
            'name' => $this->name,
            'product_code' => $this->product_code,
            'manufacturer' => $this->manufacturer,
            'barcode' => $this->barcode,
            'description' => $this->description,
            'image_url' => app(ImageUploader::class)->url($this->image_path),
            // كل الصور بالترتيب (لحد 6)، و image_url هي نفسها الأساسية
            'images' => $this->images->map(fn (ProductImage $image) => [
                'id' => $image->id,
                'url' => app(ImageUploader::class)->url($image->path),
                'sort_order' => $image->sort_order,
                'is_primary' => $image->path === $this->image_path,
            ])->values(),
            'category_key' => $this->mainCategoryKey(), // مفتاح الفئة الرئيسية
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
            'prices' => $prices,
            'price' => $this->when($tier !== null, fn () => [
                'tier' => $tier->value,
                'tier_label' => $tier->label(),
            ] + $price($this->priceFor($tier))),
            'stock_quantity' => $this->stock_quantity,
            'min_stock_alert' => $this->min_stock_alert,
            'is_low_stock' => $this->isLowStock(),
            'is_active' => $this->is_active,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
