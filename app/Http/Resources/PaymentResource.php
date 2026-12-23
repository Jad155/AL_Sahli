<?php

namespace App\Http\Resources;

use App\Enums\Currency;
use App\Support\UsdAmount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Payment */
class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'customer' => $this->whenLoaded('customer', fn () => $this->customer
                ? ['id' => $this->customer->id, 'name' => $this->customer->name]
                : null),
            'received_by' => $this->whenLoaded('receiver', fn () => $this->receiver
                ? ['id' => $this->receiver->id, 'name' => $this->receiver->name]
                : null),
            'currency' => $this->currency->value,
            'amount' => $this->currency === Currency::Usd ? UsdAmount::of($this->amount) : (float) $this->amount,
            'value' => [
                'usd' => UsdAmount::of($this->amount_usd),
                'syp' => (float) $this->amount_syp,
            ],
            'exchange_rate' => (float) $this->exchange_rate,
            'method' => $this->method->value,
            'note' => $this->note,
            'paid_at' => $this->paid_at->toIso8601String(),
            'is_voided' => $this->voided_at !== null,
            'voided_at' => $this->voided_at?->toIso8601String(),
            'void_reason' => $this->void_reason,
            'allocations' => $this->whenLoaded('allocations', fn () => $this->allocations->map(
                fn ($a) => [
                    'invoice_id' => $a->invoice_id,
                    'invoice_number' => $a->invoice?->invoice_number,
                    'amount_usd' => UsdAmount::of($a->amount_usd),
                    'amount_syp' => (float) $a->amount_syp,
                ]
            )->all()),
        ];
    }
}