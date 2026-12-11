<?php

namespace App\Http\Requests;

use App\DTOs\StartInvoiceData;
use App\Enums\SaleType;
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
            'sale_type' => ['required', Rule::enum(SaleType::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function toDto(): StartInvoiceData
    {
        return new StartInvoiceData(
            customerId: $this->validated('customer_id') !== null ? (int) $this->validated('customer_id') : null,
            sellerId: $this->user()->id,
            saleType: SaleType::from($this->validated('sale_type')),
            notes: $this->validated('notes'),
        );
    }
}