<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Customer;
use App\Services\PaymentQueryService;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CustomerAccountController extends Controller
{
    public function __construct(
        private readonly PaymentService $service,
        private readonly PaymentQueryService $queries,
    ) {}

    public function account(Customer $customer): JsonResponse
    {
        return response()->json(['data' => $this->queries->customerAccount($customer)]);
    }

    public function payments(Request $request, Customer $customer): AnonymousResourceCollection
    {
        return PaymentResource::collection($this->queries->forCustomer($customer, $this->perPage($request)));
    }

    public function storePayment(StorePaymentRequest $request, Customer $customer): JsonResponse
    {
        return PaymentResource::make($this->service->payOnAccount($customer, $request->toDto()))
            ->response()
            ->setStatusCode(201);
    }

    /** استخدام رصيد الزبون لتسديد فواتيره المفتوحة */
    public function applyCredit(Customer $customer): JsonResponse
    {
        return response()->json(['data' => $this->service->applyCredit($customer)]);
    }
}