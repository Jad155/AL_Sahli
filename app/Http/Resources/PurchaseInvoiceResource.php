<?php

namespace App\Http\Resources;

use App\Models\PurchaseInvoiceItem;
use App\Support\SypRounding;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * فاتورة الشراء. المبالغ (سعر الشراء والمجموع) بترجع للسوبر أدمن بس
 * (سعر التكلفة سري). الأدمن بيشوف المنتجات والكميات.
 * الليرة متل فواتير البيع: سعر الوحدة مقرّب لأقرب 10، ومجموع البند = سعر الوحدة المقرّب × الكمية.
 *
 * @mixin \App\Models\PurchaseInvoice
 */
class PurchaseInvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $showCost = (bool) $request->user()?->role->canViewCostPrice();
        $rate = (float) $this->exchange_rate;
        $unit = fn ($usd) => $usd === null ? null : ['usd' => round((float) $usd, 4), 'syp' => SypRounding::unitPrice($usd, $rate)];
        $line = fn (int $qty, $usd) => $usd === null ? null : [
            'usd' => round($qty * (float) $usd, 4),
            'syp' => round($qty * SypRounding::unitPrice($usd, $rate), 2),
        ];

        return [
            'id' => $this->id,
            'purchase_number' => $this->purchase_number,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'supplier_name' => $this->supplier_name,
            'supplier_invoice_number' => $this->supplier_invoice_number,
            'purchased_at' => $this->purchased_at->toDateString(),
            'currency' => $this->currency->value,
            'exchange_rate' => $rate,
            'items_count' => $this->items_count,
            'total_quantity' => $this->total_quantity,
            'total' => $this->when($showCost, fn () => ['usd' => round((float) $this->total_usd, 4), 'syp' => (float) $this->total_syp]),
            'notes' => $this->notes,
            'user' => $this->whenLoaded('user', fn () => $this->user ? ['id' => $this->user->id, 'name' => $this->user->name] : null),
            'cancelled_by' => $this->whenLoaded('canceller', fn () => $this->canceller ? ['id' => $this->canceller->id, 'name' => $this->canceller->name] : null),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (PurchaseInvoiceItem $item) => array_filter([
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_name' => $item->product_name,
                'product_code' => $item->relationLoaded('product') ? $item->product?->product_code : null,
                'barcode' => $item->relationLoaded('product') ? $item->product?->barcode : null,
                'quantity' => $item->quantity,
                'stock_quantity_now' => $item->relationLoaded('product') ? $item->product?->stock_quantity : null,
                'unit_cost' => $showCost ? $unit($item->unit_cost_usd) : null,
                'line_total' => $showCost ? $line($item->quantity, $item->unit_cost_usd) : null,
            ], fn ($v, $k) => $showCost || ! in_array($k, ['unit_cost', 'line_total'], true), ARRAY_FILTER_USE_BOTH))->all()),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
