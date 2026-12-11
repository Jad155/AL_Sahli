<?php

namespace App\Http\Resources;

use App\DTOs\ProductMatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductMatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var ProductMatch $match */
        $match = $this->resource;

        return [
            'found' => $match->found(),
            'method' => $match->method,
            'confidence' => round($match->confidence, 3),
            'barcode_read' => $match->barcodeRead,
            'reason' => $match->reason,
            'product' => $match->product ? ProductResource::make($match->product) : null,
            'candidates' => ProductResource::collection($match->candidates),
        ];
    }
}
