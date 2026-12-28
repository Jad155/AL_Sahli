<?php

namespace App\Http\Resources;

use App\Enums\PriceTier;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Services\CurrencyConverter;
use App\Support\LinePrice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * وحدة منتج مع أسعارها. cost (للسوبر أدمن بس) = تكلفة الوحدة الأساسية × المعامل.
 *
 * @mixin ProductUnit
 */
class ProductUnitResource extends JsonResource
{
    public function __construct(ProductUnit $unit, private readonly Product $product)
    {
        parent::__construct($unit);
    }

    /** @return list<self> */
    public static function ofProduct(Product $product): array
    {
        return $product->units->map(fn (ProductUnit $unit) => new self($unit, $product))->all();
    }

    public static function matched(Product $product, ?ProductUnit $unit): ?self
    {
        return $unit === null ? null : new self($unit, $product);
    }

    public function toArray(Request $request): array
    {
        $rate = app(CurrencyConverter::class)->rate();
        $priced = $this->product->inUnit($this->resource);
        $prices = $request->user()?->role->canViewCostPrice()
            ? ['cost' => LinePrice::json(LinePrice::fromUsd((float) $priced->cost_price_usd, $rate))]
            : [];
        $minPrices = [];

        foreach (PriceTier::cases() as $tier) {
            $price = LinePrice::listPrice($priced, $tier, $rate);
            $lowest = $price?->lowest($priced, $tier);
            $prices[$tier->value] = LinePrice::json($price);
            $minPrices[$tier->value] = $lowest === null ? null : LinePrice::json($lowest);
        }

        return [
            'id' => $this->id, // هو product_unit_id بسطور البيع والشراء
            'unit_id' => $this->unit_id,
            'name' => $this->unit->name,
            'factor' => $this->factor,
            'is_base' => $this->is_base,
            'barcode' => $this->is_base ? $this->product->barcode : $this->barcode,
            'prices' => $prices,
            'min_prices' => $minPrices,
            'missing_prices' => $priced->missingPrices(),
            // المحفوظ على الوحدة نفسها: null = نفس نسبة المنتج
            'first_max_discount_percent' => $this->maxDiscount('first'),
            'second_max_discount_percent' => $this->maxDiscount('second'),
            'sort_order' => $this->sort_order,
        ];
    }

    private function maxDiscount(string $tier): ?float
    {
        $percent = ($this->is_base ? $this->product : $this->resource)->{"{$tier}_max_discount_percent"};

        return $percent === null ? null : (float) $percent;
    }
}
