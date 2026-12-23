<?php

namespace App\Models;

use App\Support\Amount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentAllocation extends Model
{
    protected $fillable = ['payment_id', 'invoice_id', 'amount_usd', 'amount_syp'];

    protected function casts(): array
    {
        return ['amount_usd' => 'decimal:4', 'amount_syp' => 'decimal:2'];
    }

    public function money(): Amount
    {
        return new Amount((float) $this->amount_usd, (float) $this->amount_syp);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}