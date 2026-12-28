<?php

namespace App\Http\Requests;

use App\DTOs\CustomerData;
use App\Enums\PriceTier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'shop_name' => ['nullable', 'string', 'max:255'],
            // فئة السعر يلي بتنحسب بفواتيرو: first (السعر الأول، الافتراضي) | second (السعر الثاني)
            'price_tier' => ['nullable', Rule::enum(PriceTier::class)],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'اسم الزبون مطلوب.',
            'price_tier.Illuminate\Validation\Rules\Enum' => 'فئة السعر يجب أن تكون first أو second.',
        ];
    }

    public function toDto(): CustomerData
    {
        return new CustomerData(
            name: $this->validated('name'),
            shopName: $this->validated('shop_name'),
            priceTier: PriceTier::from($this->validated('price_tier') ?? PriceTier::First->value),
            phone: $this->validated('phone'),
            address: $this->validated('address'),
            notes: $this->validated('notes'),
        );
    }
}
