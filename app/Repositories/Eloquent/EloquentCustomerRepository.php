<?php

namespace App\Repositories\Eloquent;

use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Models\Customer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class EloquentCustomerRepository implements CustomerRepositoryInterface
{
    public function paginate(?string $search, ?string $priceTier, int $perPage): LengthAwarePaginator
    {
        return Customer::query()
            ->when($search, fn ($q, $term) => $q->where(
                fn ($q) => $q->where('name', 'like', "%{$term}%")
                    ->orWhere('shop_name', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")
            ))
            ->when($priceTier, fn ($q, $v) => $q->where('price_tier', $v))
            ->orderBy('name')
            ->paginate($perPage);
    }

    public function find(int $id): ?Customer
    {
        return Customer::query()->find($id);
    }

    public function create(array $attributes): Customer
    {
        return Customer::create($attributes);
    }

    public function update(Customer $customer, array $attributes): Customer
    {
        $customer->update($attributes);

        return $customer->refresh();
    }

    public function delete(Customer $customer): void
    {
        $customer->delete();
    }
}