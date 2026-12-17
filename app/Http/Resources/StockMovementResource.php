<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\StockMovement */
class StockMovementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product' => $this->whenLoaded('product', fn () => [
                'id' => $this->product->id,
                'name' => $this->product->name,
                'stock_quantity' => $this->product->stock_quantity,
            ]),
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user?->id,
                'name' => $this->user?->name,
            ]),
            'quantity' => $this->quantity,
            'type' => $this->type->value,
            'source' => $this->source->value,
            'invoice_id' => $this->invoice_id,
            'purchase_invoice_id' => $this->purchase_invoice_id,
            'note' => $this->note,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}   