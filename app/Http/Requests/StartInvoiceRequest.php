<?php

namespace App\Http\Requests;

use App\DTOs\StartInvoiceData;
use App\Enums\PriceTier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StartInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['nullable', Rule::exists('customers', 'id')->whereNull('deleted_at')],
            // اختياري: first|second، إذا ما انبعت بياخد فئة سعر الزبون (وبدون زبون: first)
            'price_tier' => ['nullable', Rule::enum(PriceTier::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function toDto(): StartInvoiceData
    {
        return new StartInvoiceData(
            customerId: $this->validated('customer_id') !== null ? (int) $this->validated('customer_id') : null,
            sellerId: $this->user()->id,
            priceTier: PriceTier::tryFrom((string) $this->validated('price_tier')),
            notes: $this->validated('notes'),
        );
    }
}