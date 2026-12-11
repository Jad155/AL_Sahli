<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Services\CustomerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class CustomerController extends Controller
{
    public function __construct(
        private readonly CustomerService $service,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return CustomerResource::collection(
            $this->service->list($request->query('search'), $request->query('role'), $this->perPage($request))
        );
    }

    public function show(Customer $customer): CustomerResource
    {
        return CustomerResource::make($customer);
    }

    public function store(SaveCustomerRequest $request): JsonResponse
    {
        $customer = $this->service->create($request->toDto(), $request->user()->id);

        return CustomerResource::make($customer)->response()->setStatusCode(201);
    }

    public function update(SaveCustomerRequest $request, Customer $customer): CustomerResource
    {
        return CustomerResource::make($this->service->update($customer, $request->toDto()));
    }

    public function destroy(Customer $customer): Response
    {
        $this->service->delete($customer);

        return response()->noContent();
    }
}