<?php

namespace App\Http\Requests;

use App\DTOs\InvoiceDetailsData;
use App\Enums\PriceTier;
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
            // بالمسودة: بيحط فئة السعر على كل البنود
            'price_tier' => ['sometimes', Rule::enum(PriceTier::class)],
            'reason' => ['nullable', 'string', 'max:255'], // سبب تعديل فاتورة نهائية (بينحفظ بسجلها)
        ];
    }

    public function toDto(): InvoiceDetailsData
    {
        return new InvoiceDetailsData(
            $this->safe()->except('reason'),
            $this->user()->id,
            $this->validated('reason'),
        );
    }
}