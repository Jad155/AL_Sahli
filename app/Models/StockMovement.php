<?php

namespace App\Models;

use App\Enums\StockMovementType;
use App\Enums\StockSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    protected $fillable = [
        'product_id', 'user_id', 'invoice_id', 'purchase_invoice_id',
        'quantity', 'type', 'source', 'note',
    ];

    protected function casts(): array
    {
        return [
            'type' => StockMovementType::class,
            'source' => StockSource::class,
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function purchaseInvoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class);
    }
}