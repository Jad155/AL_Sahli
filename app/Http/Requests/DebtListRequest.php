<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DebtListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['sort' => ['nullable', Rule::in(['amount', 'oldest'])]];
    }

    public function sort(): string
    {
        return $this->input('sort', 'amount');
    }
}