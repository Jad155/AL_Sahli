<?php

namespace App\Models;

use App\Models\Concerns\HasLineUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseInvoiceItem extends Model
{
    use HasLineUnit;

    protected $attributes = ['unit_factor' => 1];

    protected $fillable = [
        'purchase_invoice_id', 'product_id', 'product_name', 'product_unit_id', 'unit_name', 'unit_factor', 'quantity',
        'unit_cost_usd', 'unit_cost_syp', 'line_total_usd', 'previous_cost_price_usd',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_factor' => 'integer',
            'unit_cost_usd' => 'decimal:4',
            'unit_cost_syp' => 'decimal:2',
            'line_total_usd' => 'decimal:4',
            'previous_cost_price_usd' => 'decimal:4',
        ];
    }

    public function purchaseInvoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
