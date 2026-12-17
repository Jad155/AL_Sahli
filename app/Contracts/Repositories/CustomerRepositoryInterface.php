<?php

namespace App\Contracts\Repositories;

use App\Models\Customer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface CustomerRepositoryInterface
{
    /** search = الاسم أو اسم المحل أو الهاتف، price_tier = فئة السعر (first|second) */
    public function paginate(?string $search, ?string $priceTier, int $perPage): LengthAwarePaginator;

    public function find(int $id): ?Customer;

    public function create(array $attributes): Customer;

    public function update(Customer $customer, array $attributes): Customer;

    public function delete(Customer $customer): void;
}