<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\SaleType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Invoice extends Model
{
    use SoftDeletes;

    protected $attributes = [
        'real_total_usd' => 0,
        'adjusted_total_usd' => 0,
        'paid_usd' => 0,
        'returned_usd' => 0,
        'payment_status' => 'unpaid',
    ];

    protected $fillable = [
        'invoice_number', 'customer_id', 'seller_id', 'sale_type',
        'exchange_rate', 'real_total_usd', 'adjusted_total_usd',
        'paid_usd', 'returned_usd', 'payment_status', 'due_date',
        'status', 'notes', 'finalized_at',
    ];

    protected function casts(): array
    {
        return [
            'exchange_rate' => 'decimal:6',
            'real_total_usd' => 'decimal:4',
            'adjusted_total_usd' => 'decimal:4',
            'paid_usd' => 'decimal:4',
            'returned_usd' => 'decimal:4',
            'sale_type' => SaleType::class,
            'status' => InvoiceStatus::class,
            'payment_status' => PaymentStatus::class,
            'due_date' => 'date',
            'finalized_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(InvoiceReturn::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}