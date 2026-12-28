<?php

namespace App\Http\Resources;

use App\DTOs\ReturnScanOutcome;
use App\Models\InvoiceItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReturnScanOutcomeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var ReturnScanOutcome $outcome */
        $outcome = $this->resource;

        return [
            'result' => $outcome->status->value,
            'method' => $outcome->match->method,
            'confidence' => round($outcome->match->confidence, 3),
            'quantity' => $outcome->quantity,
            'reason' => $outcome->match->reason,
            'matched_product' => $outcome->match->product ? [
                'id' => $outcome->match->product->id,
                'name' => $outcome->match->product->name,
                'barcode' => $outcome->match->product->barcode,
            ] : null,
            // للتأكيد: أرسل invoice_item_id المختار إلى POST /invoices/{invoice}/returns
            'candidate_items' => $outcome->candidateItems->map(fn (InvoiceItem $item) => [
                'invoice_item_id' => $item->id,
                'product_id' => $item->product_id,
                'product_name' => $item->product_name,
                'unit_name' => $item->unit_name,
                'unit_factor' => $item->unit_factor,
                'sold_quantity' => $item->quantity,
                'returnable_quantity' => $item->quantity - (int) $item->returned_quantity,
            ])->values()->all(),
            'return' => $outcome->return ? InvoiceReturnResource::make($outcome->return) : null,
        ];
    }
}
