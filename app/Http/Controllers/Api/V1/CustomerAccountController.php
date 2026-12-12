<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\StorePaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Customer;
use App\Services\PaymentQueryService;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerAccountController extends Controller
{
    public function __construct(
        private readonly PaymentService $service,
        private readonly PaymentQueryService $queries,
    ) {}

    public function account(Customer $customer): JsonResponse
    {
        return ApiResponse::success($this->queries->customerAccount($customer), ApiResponse::MSG_FETCHED);
    }

    public function payments(Request $request, Customer $customer): JsonResponse
    {
        return ApiResponse::paginated($this->queries->forCustomer($customer, $this->perPage($request)), PaymentResource::class);
    }

    public function storePayment(StorePaymentRequest $request, Customer $customer): JsonResponse
    {
        return ApiResponse::success(PaymentResource::make($this->service->payOnAccount($customer, $request->toDto())), ApiResponse::MSG_CREATED, 201);
    }

    /** استخدام رصيد الزبون لتسديد فواتيره المفتوحة */
    public function applyCredit(Customer $customer): JsonResponse
    {
        return ApiResponse::success($this->service->applyCredit($customer), ApiResponse::MSG_DONE);
    }
}