<?php

namespace App\Http\Resources;

use App\Enums\InvoiceStatus;
use App\Models\InvoiceItem;
use App\Models\PaymentAllocation;
use App\Services\CurrencyConverter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Invoice */
class InvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $rate = (float) $this->exchange_rate;
        $converter = app(CurrencyConverter::class);
        $money = fn ($usd) => ['usd' => round((float) $usd, 4), 'syp' => $converter->usdToSyp($usd, $rate)];
        $due = max(0.0, (float) $this->adjusted_total_usd - (float) $this->paid_usd);

        $windowDays = (int) config('returns.window_days');
        $deadline = $this->finalized_at?->copy()->addDays($windowDays)->endOfDay();

        return [
            'id' => $this->id,
            'invoice_number' => $this->invoice_number,
            'status' => $this->status->value,
            'sale_type' => $this->sale_type->value,
            'exchange_rate' => $rate,
            'customer' => $this->whenLoaded('customer', fn () => $this->customer ? [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
                'phone' => $this->customer->phone,
            ] : null),
            'seller' => $this->whenLoaded('seller', fn () => [
                'id' => $this->seller->id,
                'name' => $this->seller->name,
            ]),
            'totals' => [
                'real' => $money($this->real_total_usd),
                'adjusted' => $money($this->adjusted_total_usd),
            ],
            'payment' => [
                'status' => $this->payment_status->value,
                'paid' => $money($this->paid_usd),
                'due' => $money($due),
                'due_date' => $this->due_date?->toDateString(),
                'is_overdue' => $this->due_date !== null
                    && $due > 0.01
                    && $this->due_date->lt(today()),
            ],
            'returns' => [
                'window_days' => $windowDays,
                'deadline' => $deadline?->toIso8601String(),
                'is_window_open' => $this->status === InvoiceStatus::Final
                    && $deadline !== null
                    && now()->lte($deadline),
                'returned' => $money($this->returned_usd),
            ],
            'notes' => $this->notes,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(
                fn (InvoiceItem $item) => [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'product_name' => $item->product_name,
                    'quantity' => $item->quantity,
                    'returned_quantity' => (int) $item->returned_quantity,
                    'returnable_quantity' => $item->quantity - (int) $item->returned_quantity,
                    'real_unit_price' => $money($item->real_unit_price_usd),
                    'adjusted_unit_price' => $money($item->adjusted_unit_price_usd),
                    'real_line_total' => $money($item->quantity * (float) $item->real_unit_price_usd),
                    'adjusted_line_total' => $money($item->quantity * (float) $item->adjusted_unit_price_usd),
                ]
            )->all()),
            'payments' => $this->whenLoaded('allocations', fn () => $this->allocations->map(
                fn (PaymentAllocation $a) => [
                    'payment_id' => $a->payment_id,
                    'amount' => $money($a->amount_usd),
                    'currency' => $a->payment?->currency->value,
                    'method' => $a->payment?->method->value,
                    'paid_at' => $a->payment?->paid_at->toIso8601String(),
                    'is_voided' => $a->payment?->voided_at !== null,
                ]
            )->all()),
            'finalized_at' => $this->finalized_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}