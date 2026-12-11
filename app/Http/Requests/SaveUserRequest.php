<?php

namespace App\Http\Requests;

use App\DTOs\UserData;
use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $user = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8'],
            'role' => ['required', Rule::enum(UserRole::class)],
            'phone' => ['nullable', 'string', 'max:30'],
            'is_active' => [$user ? 'required' : 'nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.unique' => 'هذا البريد مستخدم لحساب آخر.',
            'password.min' => 'كلمة المرور يجب ألا تقل عن 8 أحرف.',
            'role.Illuminate\Validation\Rules\Enum' => 'الدور غير صالح.',
        ];
    }

    public function toDto(): UserData
    {
        return new UserData(
            name: $this->validated('name'),
            email: $this->validated('email'),
            role: UserRole::from($this->validated('role')),
            phone: $this->validated('phone'),
            isActive: $this->boolean('is_active', true),
            password: $this->validated('password'),
        );
    }
}