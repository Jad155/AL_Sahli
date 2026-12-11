<?php

namespace App\Http\Resources;

use App\Services\CurrencyConverter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Payment */
class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $converter = app(CurrencyConverter::class);

        return [
            'id' => $this->id,
            'customer' => $this->whenLoaded('customer', fn () => $this->customer
                ? ['id' => $this->customer->id, 'name' => $this->customer->name]
                : null),
            'received_by' => $this->whenLoaded('receiver', fn () => $this->receiver
                ? ['id' => $this->receiver->id, 'name' => $this->receiver->name]
                : null),
            'currency' => $this->currency->value,
            'amount' => (float) $this->amount,
            'value' => [
                'usd' => round((float) $this->amount_usd, 4),
                'aed' => $converter->usdToAed($this->amount_usd, (float) $this->exchange_rate),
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
                    'amount_usd' => round((float) $a->amount_usd, 4),
                ]
            )->all()),
        ];
    }
}