<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\PriceTier;
use App\Services\CurrencyConverter;
use App\Support\MoneyRounding;
use App\Support\ProductPrices;
use App\Support\SearchNormalizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

class Product extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'category_id', 'name', 'product_code', 'manufacturer', 'barcode', 'description', 'recognition_texts', 'image_path',
        'cost_price_usd', 'first_price_usd', 'second_price_usd',
        'price_currency', 'first_price_syp', 'second_price_syp',
        'first_max_discount_percent', 'second_max_discount_percent',
        'stock_quantity', 'min_stock_alert', 'is_active',
    ];

    protected $attributes = ['price_currency' => 'usd'];

    protected $hidden = ['search_text'];

    /** نسخة للأسعار من inUnit: ممنوع تنحفظ */
    private bool $isUnitView = false;

    protected static function booted(): void
    {
        // نص البحث الموحّد بيتحدّث لحالو مع كل حفظ
        static::saving(function (Product $product) {
            if ($product->isUnitView) {
                throw new LogicException('Product::inUnit is a read-only copy.');
            }

            if ($product->isDirty(['name', 'product_code', 'barcode', 'manufacturer', 'recognition_texts']) || $product->search_text === null) {
                $product->search_text = $product->searchText();
            }
        });

        // أسعار الوحدات بنفس عملة المنتج دايماً، مين ما كان يلي بدّلها (اللوحة أو الاستيراد)
        static::updated(function (Product $product) {
            if ($product->wasChanged('price_currency')) {
                $rate = app(CurrencyConverter::class)->rate();
                foreach ($product->units()->withTrashed()->where('is_base', false)->get() as $unit) {
                    $unit->update(ProductPrices::converted($unit, $product->price_currency, $rate));
                }
            }
        });
    }

    protected function casts(): array
    {
        return [
            'category_id' => 'integer',
            'recognition_texts' => 'array', // null = ما في. القواعد بـ RecognitionTexts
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

    /** وحدات البيع بالترتيب والأساسية أول وحدة. فاضية = منتج بلا وحدات */
    public function units(): HasMany
    {
        return $this->hasMany(ProductUnit::class)->orderByDesc('is_base')->orderBy('sort_order')->orderBy('id');
    }

    public function baseUnit(): ?ProductUnit
    {
        return $this->units->firstWhere('is_base', true);
    }

    /**
     * المنتج متل ما بينباع بهالوحدة: سعرها وحد خصمها، والتكلفة × المعامل، واسمه "المنتج (علبة)".
     * نسخة للقراءة بس. الوحدة الأساسية أو null = المنتج نفسه.
     */
    public function inUnit(?ProductUnit $unit): self
    {
        if ($unit === null || $unit->is_base) {
            return $this;
        }

        $view = clone $this;
        $view->isUnitView = true;
        $view->name = "{$this->name} ({$unit->unit->name})";
        $view->cost_price_usd = $this->cost_price_usd === null ? null : MoneyRounding::times($this->cost_price_usd, $unit->factor);

        foreach (PriceTier::cases() as $tier) {
            foreach (Currency::cases() as $currency) {
                $view->{$tier->priceColumn($currency)} = $unit->{$tier->priceColumn($currency)};
            }
            // null على الوحدة = نفس نسبة المنتج
            $view->{"{$tier->value}_max_discount_percent"} = $unit->{"{$tier->value}_max_discount_percent"} ?? $this->{"{$tier->value}_max_discount_percent"};
        }

        return $view;
    }

    /** المخزون مقسّم على الوحدات من الأكبر: 43 قطعة = 4 علب و 3 قطع. */
    public function stockBreakdown(): array
    {
        $left = max(0, (int) $this->stock_quantity);
        $parts = [];

        foreach ($this->units->sortByDesc('factor') as $unit) {
            $quantity = intdiv($left, $unit->factor);
            $left -= $quantity * $unit->factor;

            if ($quantity > 0 || ($unit->is_base && $parts === [])) {
                $parts[] = ['name' => $unit->unit->name, 'qty' => $quantity];
            }
        }

        return $parts;
    }

    /** نص البحث فيه باركودات الوحدات ونصوص التعرّف كمان */
    private function searchText(): string
    {
        $barcodes = $this->exists ? $this->units()->pluck('barcode')->filter()->all() : [];

        return SearchNormalizer::forIndex($this->name, $this->product_code, $this->barcode, $this->manufacturer, ...$barcodes, ...($this->recognition_texts ?? []));
    }

    public function refreshSearchText(): void
    {
        $this->search_text = null;
        $this->save();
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

    /** الفئة الرئيسية للمنتج: معرّفها واسمي السعرين فيها (للفئات الجديدة يلي key تبعها null) */
    public function mainCategoryInfo(): array
    {
        return [
            'main_category_id' => $this->category?->parent_id ?? $this->category?->id,
        ] + ($this->category?->priceLabels() ?? ['first_price_label' => null, 'second_price_label' => null]);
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