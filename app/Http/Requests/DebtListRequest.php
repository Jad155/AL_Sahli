<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class DebtListRequest extends ListRequest
{
    public function rules(): array
    {
        return ['sort' => ['nullable', Rule::in(['amount', 'oldest'])]] + parent::rules();
    }

    public function sort(): string
    {
        return $this->validated('sort') ?? 'amount';
    }
}
