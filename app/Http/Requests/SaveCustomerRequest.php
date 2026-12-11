<?php

namespace App\Http\Requests;

use App\DTOs\CustomerData;
use Illuminate\Foundation\Http\FormRequest;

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
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return ['name.required' => 'اسم الزبون مطلوب.'];
    }

    public function toDto(): CustomerData
    {
        return new CustomerData(
            name: $this->validated('name'),
            phone: $this->validated('phone'),
            address: $this->validated('address'),
            notes: $this->validated('notes'),
        );
    }
}