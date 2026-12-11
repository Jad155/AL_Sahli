<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name', 'barcode', 'description', 'image_path',
        'cost_price_usd', 'wholesale_price_usd', 'retail_price_usd',
        'stock_quantity', 'min_stock_alert', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'cost_price_usd' => 'decimal:4',
            'wholesale_price_usd' => 'decimal:4',
            'retail_price_usd' => 'decimal:4',
            'is_active' => 'boolean',
        ];
    }

    public function isLowStock(): bool
    {
        return $this->stock_quantity <= $this->min_stock_alert;
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}