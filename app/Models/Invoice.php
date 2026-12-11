<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\PriceTier;
use App\Enums\ReissueReason;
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
        'real_total_syp' => 0,
        'adjusted_total_syp' => 0,
        'paid_usd' => 0,
        'returned_usd' => 0,
        'payment_status' => 'unpaid',
    ];

    protected $fillable = [
        'invoice_number', 'customer_id', 'seller_id', 'price_tier',
        'exchange_rate', 'real_total_usd', 'adjusted_total_usd',
        'real_total_syp', 'adjusted_total_syp',
        'paid_usd', 'returned_usd', 'payment_status', 'due_date',
        'status', 'notes', 'finalized_at',
        'replaces_invoice_id', 'replaced_by_invoice_id', 'reissue_reason',
    ];

    protected function casts(): array
    {
        return [
            'exchange_rate' => 'decimal:6',
            'real_total_usd' => 'decimal:4',
            'adjusted_total_usd' => 'decimal:4',
            'real_total_syp' => 'decimal:2',
            'adjusted_total_syp' => 'decimal:2',
            'paid_usd' => 'decimal:4',
            'returned_usd' => 'decimal:4',
            'price_tier' => PriceTier::class,
            'reissue_reason' => ReissueReason::class,
            'status' => InvoiceStatus::class,
            'payment_status' => PaymentStatus::class,
            'due_date' => 'date',
            'finalized_at' => 'datetime',
        ];
    }

    /**
     * سعر الصرف الفعلي لتحويل دفعات الليرة على هالفاتورة:
     * مجموع الليرة المقرّب ÷ مجموع الدولار، فدفع المبلغ المقرّب بالليرة = تسديد كامل.
     */
    public function sypRate(): float
    {
        $usd = (float) $this->adjusted_total_usd;
        $syp = (float) $this->adjusted_total_syp;

        return $usd > 0 && $syp > 0 ? $syp / $usd : (float) $this->exchange_rate;
    }

    public function replacesInvoice(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_invoice_id');
    }

    public function replacedByInvoice(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaced_by_invoice_id');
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