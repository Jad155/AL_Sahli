<?php

namespace App\Repositories\Eloquent;

use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class EloquentCustomerRepository implements CustomerRepositoryInterface
{
    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        return Customer::query()
            ->when($filters['search'] ?? null, fn ($q, $term) => $q->where(
                fn ($q) => $q->where('name', 'like', "%{$term}%")
                    ->orWhere('shop_name', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")
            ))
            ->when($filters['price_tier'] ?? null, fn ($q, $v) => $q->where('price_tier', $v))
            ->when(isset($filters['has_debt']), fn ($q) => $q->whereHas('invoices', fn ($i) => $i
                ->where('status', InvoiceStatus::Final->value)
                ->where('payment_status', '!=', PaymentStatus::Paid->value), $filters['has_debt'] ? '>=' : '<'))
            ->when($filters['date_from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($filters['date_to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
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