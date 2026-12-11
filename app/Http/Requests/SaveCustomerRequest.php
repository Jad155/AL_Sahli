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
            // الدور بيحدد السعر: student | doctor | pharmacist | public
            'role' => ['nullable', Rule::enum(PriceTier::class)],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'اسم الزبون مطلوب.',
            'role.Illuminate\Validation\Rules\Enum' => 'دور الزبون لازم يكون: student أو doctor أو pharmacist أو public.',
        ];
    }

    public function toDto(): CustomerData
    {
        return new CustomerData(
            name: $this->validated('name'),
            shopName: $this->validated('shop_name'),
            role: PriceTier::from($this->validated('role') ?? PriceTier::Public->value),
            phone: $this->validated('phone'),
            address: $this->validated('address'),
            notes: $this->validated('notes'),
        );
    }
}
