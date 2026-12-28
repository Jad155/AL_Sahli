<?php

namespace App\Models;

use App\Models\Concerns\HasLineUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceReturnItem extends Model
{
    use HasLineUnit;

    protected $attributes = ['unit_factor' => 1];

    protected $fillable = [
        'invoice_return_id', 'invoice_item_id', 'product_id', 'product_name', 'unit_name', 'unit_factor', 'quantity', 'restocked',
        'real_unit_price_usd', 'adjusted_unit_price_usd', 'cost_price_usd',
        'real_unit_price_syp', 'adjusted_unit_price_syp',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_factor' => 'integer',
            'restocked' => 'boolean',
            'real_unit_price_usd' => 'decimal:4',
            'adjusted_unit_price_usd' => 'decimal:4',
            'real_unit_price_syp' => 'decimal:2',
            'adjusted_unit_price_syp' => 'decimal:2',
            'cost_price_usd' => 'decimal:4',
        ];
    }

    public function invoiceReturn(): BelongsTo
    {
        return $this->belongsTo(InvoiceReturn::class);
    }
}