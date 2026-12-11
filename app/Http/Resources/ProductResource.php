<?php

namespace App\Http\Resources;

use App\Services\CurrencyConverter;
use App\Services\ImageUploader;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Product */
class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $converter = app(CurrencyConverter::class);
        $price = fn ($usd) => ['usd' => (float) $usd, 'syp' => $converter->usdToSyp($usd)];

        return [
            'id' => $this->id,
            'name' => $this->name,
            'barcode' => $this->barcode,
            'description' => $this->description,
            'image_url' => app(ImageUploader::class)->url($this->image_path),
            'prices' => [
                'cost' => $this->when(
                    $request->user()->role->canViewCostPrice(),
                    fn () => $price($this->cost_price_usd)
                ),
                'wholesale' => $price($this->wholesale_price_usd),
                'retail' => $price($this->retail_price_usd),
            ],
            'stock_quantity' => $this->stock_quantity,
            'min_stock_alert' => $this->min_stock_alert,
            'is_low_stock' => $this->isLowStock(),
            'is_active' => $this->is_active,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}