<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceItem extends Model
{
    protected $attributes = ['returned_quantity' => 0];

    protected $fillable = [
        'invoice_id', 'product_id', 'product_name', 'quantity', 'returned_quantity',
        'cost_price_usd', 'real_unit_price_usd', 'adjusted_unit_price_usd',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'returned_quantity' => 'integer',
            'cost_price_usd' => 'decimal:4',
            'real_unit_price_usd' => 'decimal:4',
            'adjusted_unit_price_usd' => 'decimal:4',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}