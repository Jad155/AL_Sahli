<?php

namespace App\Http\Requests;

use App\DTOs\InvoiceDetailsData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInvoiceDetailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['sometimes', 'nullable', Rule::exists('customers', 'id')->whereNull('deleted_at')],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function toDto(): InvoiceDetailsData
    {
        return new InvoiceDetailsData($this->validated());
    }
}