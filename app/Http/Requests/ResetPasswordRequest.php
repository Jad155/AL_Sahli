<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['password' => ['required', 'string', 'min:8', 'max:255', Rule::notIn([User::DEFAULT_PASSWORD])]];
    }

    public function messages(): array
    {
        return [
            'password.required' => 'اكتب كلمة المرور الجديدة.',
            'password.min' => 'كلمة المرور يجب ألا تقل عن 8 أحرف.',
            'password.not_in' => 'كلمة المرور هذه غير آمنة، اختر كلمة أخرى.',
        ];
    }
}
