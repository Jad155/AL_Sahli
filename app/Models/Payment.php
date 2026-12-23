<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    protected $fillable = [
        'customer_id', 'received_by', 'currency', 'amount', 'exchange_rate', 'amount_usd', 'amount_syp',
        'method', 'note', 'paid_at', 'voided_at', 'voided_by', 'void_reason',
    ];

    protected function casts(): array
    {
        return [
            'currency' => Currency::class,
            'method' => PaymentMethod::class,
            'amount' => 'decimal:4',
            'exchange_rate' => 'decimal:6',
            'amount_usd' => 'decimal:4',
            'amount_syp' => 'decimal:2',
            'paid_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }
}