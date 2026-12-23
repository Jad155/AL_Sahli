<?php

namespace App\Models;

use App\Enums\InvoiceAuditAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سطر بسجل الفاتورة: شو صار، ليش، مين، وإيمتى */
class InvoiceAudit extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['invoice_id', 'user_id', 'payment_id', 'action', 'reason'];

    protected function casts(): array
    {
        return ['action' => InvoiceAuditAction::class];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
