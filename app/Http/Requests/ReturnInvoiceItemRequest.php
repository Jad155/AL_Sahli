<?php

namespace App\Http\Requests;

use App\DTOs\CreateReturnData;
use Illuminate\Foundation\Http\FormRequest;

/** كبسة على عنصر بالفاتورة لترجيعو (quantity فاضية = كل الكمية الباقية) */
class ReturnInvoiceItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'quantity' => ['nullable', 'integer', 'min:1'],
            'restock' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:255'],
            'override_window' => ['nullable', 'boolean'],
        ];
    }

    public function quantity(): ?int
    {
        return $this->validated('quantity') !== null ? (int) $this->validated('quantity') : null;
    }

    public function restock(): bool
    {
        return $this->boolean('restock', true);
    }

    public function base(): CreateReturnData
    {
        return CreateReturnRequest::settlementDto($this, []);
    }
}
