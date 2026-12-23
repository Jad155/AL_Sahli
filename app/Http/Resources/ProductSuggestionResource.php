<?php

namespace App\Http\Resources;

use App\Enums\PriceTier;
use App\Models\Product;
use App\Services\CurrencyConverter;
use App\Services\ImageUploader;
use App\Support\MoneyRounding;
use App\Support\UsdAmount;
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
        $usd = $this->priceFor($tier);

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
                'usd' => UsdAmount::of($usd),
                'syp' => MoneyRounding::unitSyp($usd, app(CurrencyConverter::class)->rate()),
            ],
            'stock_quantity' => $this->stock_quantity,
            'is_low_stock' => $this->isLowStock(),
            'is_active' => $this->is_active,
        ];
    }
}
