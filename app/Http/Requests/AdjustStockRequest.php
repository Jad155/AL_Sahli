<?php

namespace App\Http\Requests;

use App\DTOs\StockChangeData;
use App\Enums\StockMovementType;
use App\Enums\StockSource;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdjustStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $mustBePositive = in_array($this->input('type'), ['purchase', 'return'], true);

        return [
            'type' => ['required', Rule::in(['purchase', 'adjustment', 'return'])],
            'quantity' => array_merge(['required', 'integer', 'not_in:0'], $mustBePositive ? ['gt:0'] : []),
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'quantity.gt' => 'كمية الشراء أو المرتجع يجب أن تكون موجبة. لإنقاص الكمية استخدم التعديل اليدوي (adjustment).',
            'quantity.not_in' => 'الكمية لا يمكن أن تكون صفراً.',
        ];
    }

    public function toDto(): StockChangeData
    {
        return new StockChangeData(
            productId: $this->route('product')->id,
            quantity: (int) $this->validated('quantity'),
            type: StockMovementType::from($this->validated('type')),
            source: StockSource::Manual,
            userId: $this->user()->id,
            note: $this->validated('note'),
        );
    }
}