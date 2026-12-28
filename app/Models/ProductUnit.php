<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * وحدة بيع لمنتج: factor = كم وحدة أساسية فيها.
 * الأسعار والتكلفة والحد الأدنى بينقروا من Product::inUnit، مو من هون مباشرة.
 */
class ProductUnit extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'product_id', 'unit_id', 'factor', 'is_base',
        'first_price_usd', 'second_price_usd', 'first_price_syp', 'second_price_syp',
        'barcode', 'first_max_discount_percent', 'second_max_discount_percent', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'unit_id' => 'integer',
            'factor' => 'integer',
            'is_base' => 'boolean',
            'first_price_usd' => 'decimal:4',
            'second_price_usd' => 'decimal:4',
            'first_price_syp' => 'decimal:2',
            'second_price_syp' => 'decimal:2',
            'first_max_discount_percent' => 'decimal:2',
            'second_max_discount_percent' => 'decimal:2',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** أعمدة الوحدة على سطر بيع أو شراء. null = منتج بلا وحدات */
    public static function lineColumns(?self $unit): array
    {
        return [
            'product_unit_id' => $unit?->id,
            'unit_name' => $unit?->unit->name,
            'unit_factor' => $unit->factor ?? 1,
        ];
    }
}
