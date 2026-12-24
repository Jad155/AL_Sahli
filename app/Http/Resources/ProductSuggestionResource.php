<?php

namespace App\Http\Resources;

use App\Enums\PriceTier;
use App\Models\Product;
use App\Services\CurrencyConverter;
use App\Services\ImageUploader;
use App\Support\LinePrice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * نتيجة خفيفة للبحث الفوري: بيانات التعرّف + المخزون + سعر واحد.
 * السعر = سعر ?price_tier= (first|second) إذا انبعت، وإلا السعر الأول.
 * للتفاصيل الكاملة استخدم GET products/{id}.
 *
 * @mixin Product
 */
class ProductSuggestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tier = PriceTier::tryFrom((string) $request->query('price_tier')) ?? PriceTier::First;
        $price = LinePrice::listPrice($this->resource, $tier, app(CurrencyConverter::class)->rate());
        $lowest = $price?->lowest($this->resource, $tier);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'product_code' => $this->product_code,
            'manufacturer' => $this->manufacturer,
            'barcode' => $this->barcode,
            'category_key' => $this->mainCategoryKey(),
            'image_url' => app(ImageUploader::class)->url($this->image_path),
            'price' => [
                'tier' => $tier->value,
                'tier_label' => $tier->label(),
            ] + LinePrice::json($price),
            'price_currency' => $this->price_currency->value,
            'price_missing' => $price === null,
            'min_price' => $lowest === null ? null : LinePrice::json($lowest),
            'stock_quantity' => $this->stock_quantity,
            'is_low_stock' => $this->isLowStock(),
            'is_active' => $this->is_active,
        ];
    }
}
