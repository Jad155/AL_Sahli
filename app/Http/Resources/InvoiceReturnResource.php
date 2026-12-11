<?php

namespace App\Http\Resources;

use App\Support\SypRounding;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\InvoiceReturn */
class InvoiceReturnResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $rate = (float) $this->exchange_rate;
        $money = fn ($usd) => ['usd' => round((float) $usd, 4), 'syp' => round((float) $usd * $rate, 2)];
        // سعر الوحدة بالليرة مقرّب متل الفاتورة
        $unit = fn ($usd) => ['usd' => round((float) $usd, 4), 'syp' => SypRounding::unitPrice($usd, $rate)];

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
            'total' => $money($this->total_usd),
            'settlement' => [
                'debt_reduced' => $money($this->credit_applied_usd),
                'store_credit' => $money($this->store_credit_usd),
                'refund' => [
                    'usd' => round((float) $this->refund_usd, 4),
                    'currency' => $this->refund_currency,
                    'amount' => $this->refund_amount !== null ? (float) $this->refund_amount : null,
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
                    'restocked' => $i->restocked,
                    'unit_price' => $unit($i->adjusted_unit_price_usd),
                    'line_total' => [
                        'usd' => round($i->quantity * (float) $i->adjusted_unit_price_usd, 4),
                        'syp' => round($i->quantity * SypRounding::unitPrice($i->adjusted_unit_price_usd, $rate), 2),
                    ],
                ]
            )->all()),
        ];
    }
}