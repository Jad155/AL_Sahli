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

    protected $attributes = ['role' => 'public'];

    protected $fillable = ['name', 'shop_name', 'role', 'phone', 'address', 'notes', 'created_by'];

    protected function casts(): array
    {
        return [
            'role' => PriceTier::class, // طالب / طبيب / صيدلي / عموم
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
