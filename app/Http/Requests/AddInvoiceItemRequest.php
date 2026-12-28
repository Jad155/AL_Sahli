<?php

namespace App\Http\Requests;

use App\DTOs\AddInvoiceItemData;
use App\Enums\Currency;
use App\Enums\PriceTier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AddInvoiceItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'product_id' => [
                'required_without:barcode', 'nullable', 'integer',
                Rule::exists('products', 'id')->whereNull('deleted_at'),
            ],
            'barcode' => ['required_without:product_id', 'nullable', 'string', 'max:64'],
            'product_unit_id' => ['nullable', 'integer'], // من units المنتج، والافتراضي الوحدة الأساسية (أو وحدة الباركود)
            'quantity' => ['nullable', 'integer', 'min:1'],
            'adjusted_unit_price' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', Rule::enum(Currency::class)],
            'price_tier' => ['nullable', Rule::enum(PriceTier::class)],
            'reason' => ['nullable', 'string', 'max:255'], // سبب تعديل فاتورة نهائية (بينحفظ بسجلها)
        ];
    }

    public function messages(): array
    {
        return [
            'product_id.required_without' => 'أرسل product_id أو barcode.',
            'barcode.required_without' => 'أرسل product_id أو barcode.',
            'quantity.min' => 'الكمية يجب أن تكون 1 على الأقل.',
        ];
    }

    public function toDto(): AddInvoiceItemData
    {
        return new AddInvoiceItemData(
            productId: $this->validated('product_id') !== null ? (int) $this->validated('product_id') : null,
            barcode: $this->validated('barcode'),
            quantity: (int) ($this->validated('quantity') ?? 1),
            adjustedUnitPrice: $this->validated('adjusted_unit_price') !== null ? (float) $this->validated('adjusted_unit_price') : null,
            currency: Currency::from($this->validated('currency') ?? 'usd'),
            actorId: $this->user()->id,
            priceTier: PriceTier::tryFrom((string) $this->validated('price_tier')),
            reason: $this->validated('reason'),
            productUnitId: $this->validated('product_unit_id') !== null ? (int) $this->validated('product_unit_id') : null,
        );
    }
}