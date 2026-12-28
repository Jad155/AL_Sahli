<?php

namespace App\Http\Resources;

use App\Models\PurchaseInvoiceItem;
use App\Support\MoneyRounding;
use App\Support\UsdAmount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * فاتورة الشراء: كل سطر إلو سعر الوحدة (unit_cost) ومجموع السطر (line_total)، والفاتورة إلها المجموع (total).
 * الأدمن بيدخّل فاتورة الشراء، بس مبالغها (unit_cost, line_total, total) بترجع للسوبر أدمن بس. لغيرو المفاتيح مو موجودة أبداً.
 * الليرة متل فواتير البيع: سعر الوحدة مقرّب لأقرب 10، ومجموع البند = سعر الوحدة المقرّب × الكمية.
 *
 * @mixin \App\Models\PurchaseInvoice
 */
class PurchaseInvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $rate = (float) $this->exchange_rate;
        $showCost = (bool) $request->user()?->role->canViewCostPrice();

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
            'total_quantity' => $this->total_quantity, // بالوحدة الأساسية
            'total' => $this->when($showCost, fn () => ['usd' => UsdAmount::of($this->total_usd), 'syp' => (float) $this->total_syp]),
            'notes' => $this->notes,
            'user' => $this->whenLoaded('user', fn () => $this->user ? ['id' => $this->user->id, 'name' => $this->user->name] : null),
            'cancelled_by' => $this->whenLoaded('canceller', fn () => $this->canceller ? ['id' => $this->canceller->id, 'name' => $this->canceller->name] : null),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancel_reason' => $this->cancel_reason,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (PurchaseInvoiceItem $item) => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_name' => $item->product_name,
                'product_code' => $item->relationLoaded('product') ? $item->product?->product_code : null,
                'barcode' => $item->relationLoaded('product') ? $item->product?->barcode : null,
                'product_unit_id' => $item->product_unit_id,
                'quantity' => $item->quantity, // بوحدة السطر، و unit_cost للوحدة نفسها
                ...$item->unitFields(),
                'stock_quantity_now' => $item->relationLoaded('product') ? $item->product?->stock_quantity : null,
                'unit_cost' => $this->when($showCost, fn () => $item->unit_cost_usd === null ? null : [
                    'usd' => UsdAmount::of($item->unit_cost_usd),
                    'syp' => (float) $item->unit_cost_syp,
                ]),
                'line_total' => $this->when($showCost, fn () => $item->unit_cost_usd === null ? null : [
                    'usd' => UsdAmount::of($item->line_total_usd),
                    'syp' => MoneyRounding::times($item->unit_cost_syp, $item->quantity),
                ]),
            ])->all()),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
