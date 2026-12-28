<?php

namespace App\Http\Resources;

use App\Support\MoneyRounding;
use App\Support\UsdAmount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\InvoiceReturn */
class InvoiceReturnResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // الليرة محفوظة: سعر الوحدة المقرّب × الكمية (متل الفاتورة)
        $money = fn ($usd, $syp) => ['usd' => UsdAmount::of($usd), 'syp' => (float) $syp];

        return [
            'id' => $this->id,
            'return_number' => $this->return_number,
            'invoice' => $this->whenLoaded('invoice', fn () => [
                'id' => $this->invoice->id,
                'invoice_number' => $this->invoice->invoice_number,
            ]),
            'customer' => $this->whenLoaded('customer', fn () => $this->customer
                ? ['id' => $this->customer->id, 'name' => $this->customer->name]
                : null),
            'processed_by' => $this->whenLoaded('processor', fn () => $this->processor
                ? ['id' => $this->processor->id, 'name' => $this->processor->name]
                : null),
            'total' => $money($this->total_usd, $this->total_syp),
            'settlement' => [
                'debt_reduced' => $money($this->credit_applied_usd, $this->credit_applied_syp),
                'store_credit' => $money($this->store_credit_usd, $this->store_credit_syp),
                'refund' => [
                    'usd' => UsdAmount::of($this->refund_usd),
                    'currency' => $this->refund_currency,
                    'amount' => match (true) {
                        $this->refund_amount === null => null,
                        $this->refund_currency === 'usd' => UsdAmount::of($this->refund_amount),
                        default => (float) $this->refund_amount,
                    },
                    'method' => $this->refund_method,
                ],
            ],
            // deferred = العنصر رجع عالمخزون والحساب بيصير لما تطلع الفاتورة الجديدة
            'deferred' => (bool) $this->deferred,
            'reissued_invoice_id' => $this->reissued_invoice_id,
            'reason' => $this->reason,
            'window_overridden' => $this->window_overridden,
            'returned_at' => $this->returned_at->toIso8601String(),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(
                fn ($i) => [
                    'invoice_item_id' => $i->invoice_item_id,
                    'product_id' => $i->product_id,
                    'product_name' => $i->product_name,
                    'quantity' => $i->quantity,
                    ...$i->unitFields(),
                    'restocked' => $i->restocked,
                    'unit_price' => $money($i->adjusted_unit_price_usd, $i->adjusted_unit_price_syp),
                    'line_total' => $money(
                        MoneyRounding::times($i->adjusted_unit_price_usd, $i->quantity),
                        MoneyRounding::times($i->adjusted_unit_price_syp, $i->quantity),
                    ),
                ]
            )->all()),
        ];
    }
}