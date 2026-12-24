<?php

namespace App\Models;

use App\Enums\Currency;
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
        'cost_price_usd', 'first_price_usd', 'second_price_usd',
        'price_currency', 'first_price_syp', 'second_price_syp',
        'first_max_discount_percent', 'second_max_discount_percent',
        'stock_quantity', 'min_stock_alert', 'is_active',
    ];

    protected $attributes = ['price_currency' => 'usd'];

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
            'first_price_usd' => 'decimal:4',
            'second_price_usd' => 'decimal:4',
            'price_currency' => Currency::class,
            'first_price_syp' => 'decimal:2',
            'second_price_syp' => 'decimal:2',
            'first_max_discount_percent' => 'decimal:2',
            'second_max_discount_percent' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /** السعر المحفوظ (أول/ثاني) بعملة المنتج price_currency. null = ما إلو سعر */
    public function storedPrice(PriceTier $tier): ?float
    {
        $price = (float) $this->{$tier->priceColumn($this->price_currency)};

        return $price > 0 ? $price : null;
    }

    /** @return list<string> أسماء الأسعار الناقصة: first أو second */
    public function missingPrices(): array
    {
        return array_values(array_filter(PriceTier::values(), fn (string $tier) => $this->storedPrice(PriceTier::from($tier)) === null));
    }

    /** أقصى خصم مسموح على هالسعر بالمية. null = بلا حد */
    public function maxDiscountPercent(PriceTier $tier): ?float
    {
        $percent = $this->{"{$tier->value}_max_discount_percent"};

        return $percent === null ? null : (float) $percent;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** صور المنتج بالترتيب، والأساسية هي يلي مسارها = image_path */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order')->orderBy('id');
    }

    /** مفتاح الفئة الرئيسية (human, dental...) حتى لو المنتج بتصنيف فرعي */
    public function mainCategoryKey(): ?string
    {
        return $this->category?->key ?? $this->category?->parent?->key;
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