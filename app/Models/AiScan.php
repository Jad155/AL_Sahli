<?php

namespace App\Models;

use App\Enums\AiScanStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiScan extends Model
{
    protected $fillable = [
        'user_id', 'invoice_id', 'product_id', 'image_path', 'status',
        'confidence', 'quantity', 'barcode_read', 'candidate_ids', 'reason',
    ];

    protected function casts(): array
    {
        return [
            'status' => AiScanStatus::class,
            'confidence' => 'float',
            'candidate_ids' => 'array',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}