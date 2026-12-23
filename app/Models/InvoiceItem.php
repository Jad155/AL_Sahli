<?php

namespace App\Models;

use App\Enums\PriceTier;
use App\Support\Amount;
use App\Support\MoneyRounding;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceItem extends Model
{
    protected $attributes = ['returned_quantity' => 0, 'price_tier' => 'first'];

    protected $fillable = [
        'invoice_id', 'product_id', 'product_name', 'quantity', 'price_tier', 'returned_quantity',
        'cost_price_usd', 'real_unit_price_usd', 'adjusted_unit_price_usd',
        'real_unit_price_syp', 'adjusted_unit_price_syp',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'price_tier' => PriceTier::class,
            'returned_quantity' => 'integer',
            'cost_price_usd' => 'decimal:4',
            'real_unit_price_usd' => 'decimal:4',
            'adjusted_unit_price_usd' => 'decimal:4',
            'real_unit_price_syp' => 'decimal:2',
            'adjusted_unit_price_syp' => 'decimal:2',
        ];
    }

    /** مجموع الكمية بسعر البيع: سعر الوحدة المقرّب × الكمية */
    public function adjustedTotal(?int $quantity = null): Amount
    {
        return $this->lineTotal($this->adjusted_unit_price_usd, $this->adjusted_unit_price_syp, $quantity);
    }

    /** مجموع الكمية بالسعر قبل الزيادة */
    public function realTotal(?int $quantity = null): Amount
    {
        return $this->lineTotal($this->real_unit_price_usd, $this->real_unit_price_syp, $quantity);
    }

    private function lineTotal(mixed $usd, mixed $syp, ?int $quantity): Amount
    {
        $quantity ??= $this->quantity;

        return new Amount(MoneyRounding::times($usd, $quantity), MoneyRounding::times($syp, $quantity));
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function product(): BelongsTo
    {
        // المنتج المحذوف بيضل مربوط بفواتيره
        return $this->belongsTo(Product::class)->withTrashed();
    }
}