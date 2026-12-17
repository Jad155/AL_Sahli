<?php

namespace App\Services;

use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\PaymentRepositoryInterface;
use App\DTOs\CustomerData;
use App\Models\Customer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;

class CustomerService
{
    public function __construct(
        private readonly CustomerRepositoryInterface $customers,
        private readonly PaymentRepositoryInterface $payments,
    ) {}

    public function list(?string $search, ?string $priceTier, int $perPage): LengthAwarePaginator
    {
        return $this->customers->paginate($search, $priceTier, $perPage);
    }

    public function create(CustomerData $data, int $userId): Customer
    {
        return $this->customers->create($data->toAttributes() + ['created_by' => $userId]);
    }

    public function update(Customer $customer, CustomerData $data): Customer
    {
        return $this->customers->update($customer, $data->toAttributes());
    }

    public function delete(Customer $customer): void
    {
        if ($this->payments->hasOpenDebt($customer->id)) {
            throw ValidationException::withMessages([
                'customer' => 'لا يمكن حذف زبون عليه ديون غير مسدّدة.',
            ]);
        }

        $this->customers->delete($customer);
    }
}