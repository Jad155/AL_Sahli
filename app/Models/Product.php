<?php

namespace App\Models;

use App\Enums\PriceTier;
use App\Support\SearchNormalizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'category_id', 'name', 'product_code', 'manufacturer', 'barcode', 'description', 'image_path',
        'cost_price_usd', 'student_price_usd', 'doctor_price_usd', 'pharmacist_price_usd', 'public_price_usd',
        'stock_quantity', 'min_stock_alert', 'is_active',
    ];

    protected $hidden = ['search_text'];

    protected static function booted(): void
    {
        // نص البحث الموحّد بيتحدّث لحالو مع كل حفظ
        static::saving(function (Product $product) {
            if ($product->isDirty(['name', 'product_code', 'barcode', 'manufacturer']) || $product->search_text === null) {
                $product->search_text = SearchNormalizer::forIndex(
                    $product->name, $product->product_code, $product->barcode, $product->manufacturer
                );
            }
        });
    }

    protected function casts(): array
    {
        return [
            'category_id' => 'integer',
            'cost_price_usd' => 'decimal:4',
            'student_price_usd' => 'decimal:4',
            'doctor_price_usd' => 'decimal:4',
            'pharmacist_price_usd' => 'decimal:4',
            'public_price_usd' => 'decimal:4',
            'is_active' => 'boolean',
        ];
    }

    /** سعر المنتج حسب دور الزبون (بالدولار) */
    public function priceFor(PriceTier $tier): float
    {
        return (float) $this->{$tier->priceColumn()};
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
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