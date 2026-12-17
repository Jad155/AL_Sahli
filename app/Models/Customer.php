<?php

namespace App\Models;

use App\Enums\PriceTier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use SoftDeletes;

    protected $attributes = ['price_tier' => 'first'];

    protected $fillable = ['name', 'shop_name', 'price_tier', 'phone', 'address', 'notes', 'created_by'];

    protected function casts(): array
    {
        return [
            'price_tier' => PriceTier::class, // السعر الأول / السعر الثاني
        ];
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
