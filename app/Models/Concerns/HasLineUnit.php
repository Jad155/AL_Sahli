<?php

namespace App\Models\Concerns;

/** سطر محفوظ عليه اسم الوحدة ومعاملها وقت العملية (بيع، مرتجع، شراء) */
trait HasLineUnit
{
    /** الكمية بالوحدة الأساسية: هي يلي بتتحرك بالمخزون */
    public function baseQuantity(?int $quantity = null): int
    {
        return ($quantity ?? $this->quantity) * $this->unit_factor;
    }

    /** اسم المنتج للرسائل، ومعه الوحدة إذا مو أساسية */
    public function displayName(): string
    {
        return $this->unit_factor > 1 ? "{$this->product_name} ({$this->unit_name})" : $this->product_name;
    }

    /** حقول الوحدة بالـ JSON */
    public function unitFields(): array
    {
        return [
            'unit_name' => $this->unit_name,
            'unit_factor' => $this->unit_factor,
            'base_quantity' => $this->baseQuantity(),
        ];
    }
}
