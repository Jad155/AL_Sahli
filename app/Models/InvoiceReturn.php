<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InvoiceReturn extends Model
{
    protected $fillable = [
        'return_number', 'invoice_id', 'customer_id', 'processed_by', 'exchange_rate',
        'total_usd', 'credit_applied_usd', 'store_credit_usd', 'refund_usd',
        'total_syp', 'credit_applied_syp', 'store_credit_syp', 'refund_syp',
        'refund_currency', 'refund_amount', 'refund_method',
        'credit_payment_id', 'store_credit_payment_id',
        'reason', 'window_overridden', 'deferred', 'reissued_invoice_id', 'returned_at',
    ];

    protected function casts(): array
    {
        return [
            'exchange_rate' => 'decimal:6',
            'total_usd' => 'decimal:4',
            'credit_applied_usd' => 'decimal:4',
            'store_credit_usd' => 'decimal:4',
            'refund_usd' => 'decimal:4',
            'refund_amount' => 'decimal:4',
            'total_syp' => 'decimal:2',
            'credit_applied_syp' => 'decimal:2',
            'store_credit_syp' => 'decimal:2',
            'refund_syp' => 'decimal:2',
            'window_overridden' => 'boolean',
            'deferred' => 'boolean',
            'returned_at' => 'datetime',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** الفاتورة الجديدة يلي طلعت بعد هالمرتجع */
    public function reissuedInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'reissued_invoice_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceReturnItem::class);
    }
}