<?php

namespace App\Http\Requests;

use App\DTOs\SetExchangeRateData;
use Illuminate\Foundation\Http\FormRequest;

class StoreExchangeRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role->canManageExchangeRate() ?? false;
    }

    public function rules(): array
    {
        return [
            'usd_to_aed' => ['required', 'numeric', 'between:0.01,100'],
        ];
    }

    public function messages(): array
    {
        return [
            'usd_to_aed.required' => 'أدخل سعر الصرف.',
            'usd_to_aed.numeric' => 'سعر الصرف يجب أن يكون رقماً.',
            'usd_to_aed.between' => 'سعر الصرف يجب أن يكون بين 0.01 و 100.',
        ];
    }

    public function toDto(): SetExchangeRateData
    {
        return new SetExchangeRateData(
            usdToAed: (float) $this->validated('usd_to_aed'),
            setBy: $this->user()->id,
        );
    }
}