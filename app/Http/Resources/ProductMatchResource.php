<?php

namespace App\Http\Resources;

use App\DTOs\ProductMatch;
use App\Services\CurrencyConverter;
use App\Services\ImageUploader;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductMatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var ProductMatch $match */
        $match = $this->resource;

        $converter = app(CurrencyConverter::class);
        $price = fn ($usd) => ['usd' => (float) $usd, 'syp' => $converter->usdToSyp($usd)];
        $prices = fn ($product) => array_filter([
            'retail' => $price($product->retail_price_usd),
            'wholesale' => $price($product->wholesale_price_usd),
            'cost' => $request->user()?->role->canViewCostPrice() ? $price($product->cost_price_usd) : null,
        ]);

        return [
            'found' => $match->found(),
            'method' => $match->method,
            'confidence' => round($match->confidence, 3),
            'barcode_read' => $match->barcodeRead,
            'reason' => $match->reason,
            'product' => $match->product ? ProductResource::make($match->product) : null,
            'candidates' => ProductResource::collection($match->candidates),
            // كل المنتجات المحتملة مرتبة من الأقرب: اختار product_id وأضفه للفاتورة
            'matches' => array_map(fn (array $m, int $i) => [
                'rank' => $i + 1,
                'product_id' => $m['product']->id,
                'name' => $m['product']->name,
                'barcode' => $m['product']->barcode,
                'confidence' => round($m['confidence'], 3),
                'stock_quantity' => $m['product']->stock_quantity,
                'prices' => $prices($m['product']),
                'image_url' => app(ImageUploader::class)->url($m['product']->image_path),
            ], $match->rankedMatches(), array_keys($match->rankedMatches())),
        ];
    }
}
