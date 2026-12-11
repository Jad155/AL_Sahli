<?php

namespace App\Http\Requests;

use App\DTOs\UpdateInvoiceItemData;
use App\Enums\Currency;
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
            'quantity' => ['required_without:adjusted_unit_price', 'nullable', 'integer', 'min:1'],
            'adjusted_unit_price' => ['required_without:quantity', 'nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', Rule::enum(Currency::class)],
        ];
    }

    public function messages(): array
    {
        return [
            'quantity.required_without' => 'أرسل quantity أو adjusted_unit_price.',
            'adjusted_unit_price.required_without' => 'أرسل quantity أو adjusted_unit_price.',
        ];
    }

    public function toDto(): UpdateInvoiceItemData
    {
        return new UpdateInvoiceItemData(
            quantity: $this->validated('quantity') !== null ? (int) $this->validated('quantity') : null,
            adjustedUnitPrice: $this->validated('adjusted_unit_price') !== null ? (float) $this->validated('adjusted_unit_price') : null,
            currency: Currency::from($this->validated('currency') ?? 'usd'),
            actorId: $this->user()->id,
        );
    }
}