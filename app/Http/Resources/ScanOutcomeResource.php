<?php

namespace App\Http\Resources;

use App\DTOs\ScanOutcome;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ScanOutcomeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var ScanOutcome $outcome */
        $outcome = $this->resource;

        return [
            'scan_id' => $outcome->scan?->id,
            'result' => $outcome->status->value,
            'method' => $outcome->method,
            'confidence' => round($outcome->confidence, 3),
            'quantity' => $outcome->quantity,
            'reason' => $outcome->scan?->reason,
            'matched_product' => $outcome->product ? ProductResource::make($outcome->product) : null,
            'candidates' => ProductResource::collection($outcome->candidates),
            'invoice' => $outcome->invoice ? InvoiceResource::make($outcome->invoice) : null,
        ];
    }
}
