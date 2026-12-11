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
            'usd_to_syp' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
        ];
    }

    public function messages(): array
    {
        return [
            'usd_to_syp.required' => 'أدخل سعر الصرف.',
            'usd_to_syp.numeric' => 'سعر الصرف يجب أن يكون رقماً.',
            'usd_to_syp.gt' => 'سعر الصرف يجب أن يكون أكبر من صفر.',
            'usd_to_syp.max' => 'سعر الصرف كبير جداً.',
        ];
    }

    public function toDto(): SetExchangeRateData
    {
        return new SetExchangeRateData(
            usdToSyp: (float) $this->validated('usd_to_syp'),
            setBy: $this->user()->id,
        );
    }
}
