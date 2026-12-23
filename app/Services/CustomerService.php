<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\PaymentRepositoryInterface;
use App\DTOs\CustomerData;
use App\Models\Customer;
use App\Support\ErrorCode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class CustomerService
{
    public function __construct(
        private readonly CustomerRepositoryInterface $customers,
        private readonly PaymentRepositoryInterface $payments,
    ) {}

    public function list(array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->customers->paginate($filters, $perPage);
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
            throw BusinessException::rule(
                ErrorCode::CUSTOMER_HAS_DEBT, 'customer', 'لا يمكن حذف زبون عليه ديون غير مسدّدة.'
            );
        }

        $this->customers->delete($customer);
    }
}