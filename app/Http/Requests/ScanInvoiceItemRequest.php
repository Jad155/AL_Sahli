<?php

namespace App\Http\Requests;

use App\Enums\Currency;
use App\Enums\PriceTier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ScanInvoiceItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'image' => ['required_without:barcode', 'nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif', 'max:5120'],
            'barcode' => ['required_without:image', 'nullable', 'string', 'max:64'],
            'product_unit_id' => ['nullable', 'integer'], // من units المنتج، والافتراضي الوحدة الأساسية (أو وحدة الباركود)
            'quantity' => ['nullable', 'integer', 'min:1'],
            'adjusted_unit_price' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', Rule::enum(Currency::class)],
            'price_tier' => ['nullable', Rule::enum(PriceTier::class)],
        ];
    }

    public function messages(): array
    {
        return [
            'image.required_without' => 'أرسل صورة الصنف أو الباركود.',
            'barcode.required_without' => 'أرسل صورة الصنف أو الباركود.',
            'image.mimes' => 'الصورة يجب أن تكون jpg أو png أو webp.',
            'image.max' => 'حجم الصورة يجب ألا يتجاوز 5 ميغابايت.',
            'quantity.min' => 'الكمية يجب أن تكون 1 على الأقل.',
        ];
    }

    public function barcode(): ?string
    {
        $barcode = $this->validated('barcode');

        return $barcode !== null && trim($barcode) !== '' ? trim($barcode) : null;
    }

    public function quantity(): int
    {
        return (int) ($this->validated('quantity') ?? 1);
    }

    public function productUnitId(): ?int
    {
        return $this->validated('product_unit_id') !== null ? (int) $this->validated('product_unit_id') : null;
    }

    public function adjustedPrice(): ?float
    {
        return $this->validated('adjusted_unit_price') !== null ? (float) $this->validated('adjusted_unit_price') : null;
    }

    public function priceTier(): ?PriceTier
    {
        return PriceTier::tryFrom((string) $this->validated('price_tier'));
    }

    public function currency(): Currency
    {
        return Currency::from($this->validated('currency') ?? 'usd');
    }
}
