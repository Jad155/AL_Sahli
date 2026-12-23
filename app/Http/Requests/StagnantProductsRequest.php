<?php

namespace App\Http\Requests;

class StagnantProductsRequest extends ListRequest
{
    public function rules(): array
    {
        return ['days' => ['nullable', 'integer', 'min:1', 'max:3650']] + parent::rules();
    }

    /** المنتج راكد إذا ما انباع من هالعدد من الأيام */
    public function days(): int
    {
        return (int) ($this->validated('days') ?? 60);
    }
}
