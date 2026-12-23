<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * فئة رئيسية (parent_id = null) أو تصنيف فرعي تحتها.
 * key = مفتاح ثابت للفئات الأساسية (human, labs, dental, pharmacists, braces, medical_devices)، وللباقي null.
 */
class Category extends Model
{
    use SoftDeletes;

    /** المفاتيح الثابتة للفئات الأساسية بالترتيب */
    public const KEYS = ['human', 'labs', 'dental', 'pharmacists', 'braces', 'medical_devices'];

    protected $fillable = ['key', 'parent_id', 'name', 'description', 'first_price_label', 'second_price_label', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return [
            'parent_id' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /** أسماء السعر الأول والثاني: للتصنيف الفرعي أسماء الفئة الرئيسية */
    public function priceLabels(): array
    {
        $main = $this->isMain() ? $this : $this->parent;

        return [
            'first_price_label' => $main?->first_price_label,
            'second_price_label' => $main?->second_price_label,
        ];
    }

    public function isMain(): bool
    {
        return $this->parent_id === null;
    }
}
