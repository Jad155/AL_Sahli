<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Services\CustomerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function __construct(
        private readonly CustomerService $service,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::paginated(
            $this->service->list($request->query('search'), $request->query('price_tier'), $this->perPage($request)),
            CustomerResource::class,
        );
    }

    public function show(Customer $customer): JsonResponse
    {
        return ApiResponse::success(CustomerResource::make($customer), ApiResponse::MSG_FETCHED);
    }

    public function store(SaveCustomerRequest $request): JsonResponse
    {
        $customer = $this->service->create($request->toDto(), $request->user()->id);

        return ApiResponse::success(CustomerResource::make($customer), ApiResponse::MSG_CREATED, 201);
    }

    public function update(SaveCustomerRequest $request, Customer $customer): JsonResponse
    {
        return ApiResponse::success(CustomerResource::make($this->service->update($customer, $request->toDto())), ApiResponse::MSG_UPDATED);
    }

    public function destroy(Customer $customer): JsonResponse
    {
        $this->service->delete($customer);

        return ApiResponse::success(null, 'تم الحذف بنجاح.');
    }
}