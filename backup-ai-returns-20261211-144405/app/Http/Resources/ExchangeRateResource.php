<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ExchangeRate */
class ExchangeRateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'usd_to_syp' => (float) $this->usd_to_syp,
            'set_by' => $this->whenLoaded('setBy', fn () => [
                'id' => $this->setBy?->id,
                'name' => $this->setBy?->name,
            ]),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}