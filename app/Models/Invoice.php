<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\PriceTier;
use App\Enums\ReissueReason;
use App\Support\Amount;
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
        'paid_syp' => 0,
        'returned_usd' => 0,
        'returned_syp' => 0,
        'payment_status' => 'unpaid',
    ];

    protected $fillable = [
        'invoice_number', 'customer_id', 'seller_id', 'price_tier',
        'exchange_rate', 'real_total_usd', 'adjusted_total_usd',
        'real_total_syp', 'adjusted_total_syp',
        'paid_usd', 'paid_syp', 'returned_usd', 'returned_syp', 'payment_status', 'due_date',
        'status', 'notes', 'finalized_at', 'expires_at',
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
            'paid_syp' => 'decimal:2',
            'returned_usd' => 'decimal:4',
            'returned_syp' => 'decimal:2',
            'price_tier' => PriceTier::class,
            'reissue_reason' => ReissueReason::class,
            'status' => InvoiceStatus::class,
            'payment_status' => PaymentStatus::class,
            'due_date' => 'date',
            'finalized_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function total(): Amount
    {
        return new Amount((float) $this->adjusted_total_usd, (float) $this->adjusted_total_syp);
    }

    public function paid(): Amount
    {
        return new Amount((float) $this->paid_usd, (float) $this->paid_syp);
    }

    /** المتبقي = المجموع - المدفوع، كل عملة لحالها بدون تحويل */
    public function due(): Amount
    {
        return $this->payment_status === PaymentStatus::Paid ? Amount::zero() : $this->total()->minus($this->paid());
    }

    /**
     * سعر الصرف الفعلي للفاتورة (مجموع الليرة المقرّب ÷ مجموع الدولار).
     * بيُستعمل بس لاشتقاق العملة التانية من دفعة جزئية.
     */
    public function sypRate(): float
    {
        $usd = (float) $this->adjusted_total_usd;
        $syp = (float) $this->adjusted_total_syp;

        return $usd > 0 && $syp > 0 ? $syp / $usd : (float) $this->exchange_rate;
    }

    /** مسودة خلصت مدتها ولسا ما انلغت */
    public function isExpiredDraft(): bool
    {
        return $this->status === InvoiceStatus::Draft && (bool) $this->expires_at?->isPast();
    }

    /** انلغت وهي مسودة (ما صارت فاتورة نهائية أبداً) */
    public function isCancelledDraft(): bool
    {
        return $this->status === InvoiceStatus::Cancelled && $this->finalized_at === null;
    }

    /** سجل الإلغاء والتعديل وإبطال الدفعات، الأحدث أولاً */
    public function audits(): HasMany
    {
        return $this->hasMany(InvoiceAudit::class)->latest('id');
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