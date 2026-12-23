<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\PurchaseInvoiceStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** فاتورة شراء: بضاعة داخلة عالمستودع */
class PurchaseInvoice extends Model
{
    protected $attributes = [
        'total_usd' => 0,
        'total_syp' => 0,
        'items_count' => 0,
        'total_quantity' => 0,
        'status' => 'final',
        'currency' => 'usd',
    ];

    protected $fillable = [
        'purchase_number', 'supplier_name', 'supplier_invoice_number', 'user_id',
        'exchange_rate', 'currency', 'total_usd', 'total_syp', 'items_count', 'total_quantity',
        'status', 'purchased_at', 'notes', 'cancelled_by', 'cancelled_at', 'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'exchange_rate' => 'decimal:6',
            'total_usd' => 'decimal:4',
            'total_syp' => 'decimal:2',
            'items_count' => 'integer',
            'total_quantity' => 'integer',
            'currency' => Currency::class,
            'status' => PurchaseInvoiceStatus::class,
            'purchased_at' => 'date',
            'cancelled_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseInvoiceItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
