<?php

namespace App\Http\Requests;

use App\DTOs\UpdateInvoiceItemData;
use App\Enums\Currency;
use App\Enums\PriceTier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInvoiceItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'quantity' => ['required_without_all:adjusted_unit_price,price_tier', 'nullable', 'integer', 'min:1'],
            'adjusted_unit_price' => ['required_without_all:quantity,price_tier', 'nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', Rule::enum(Currency::class)],
            'price_tier' => ['nullable', Rule::enum(PriceTier::class)],
            'reason' => ['nullable', 'string', 'max:255'], // سبب تعديل فاتورة نهائية (بينحفظ بسجلها)
        ];
    }

    public function messages(): array
    {
        return [
            'quantity.required_without_all' => 'أرسل quantity أو adjusted_unit_price أو price_tier.',
            'adjusted_unit_price.required_without_all' => 'أرسل quantity أو adjusted_unit_price أو price_tier.',
        ];
    }

    public function toDto(): UpdateInvoiceItemData
    {
        return new UpdateInvoiceItemData(
            quantity: $this->validated('quantity') !== null ? (int) $this->validated('quantity') : null,
            adjustedUnitPrice: $this->validated('adjusted_unit_price') !== null ? (float) $this->validated('adjusted_unit_price') : null,
            currency: Currency::from($this->validated('currency') ?? 'usd'),
            actorId: $this->user()->id,
            priceTier: PriceTier::tryFrom((string) $this->validated('price_tier')),
            reason: $this->validated('reason'),
        );
    }
}