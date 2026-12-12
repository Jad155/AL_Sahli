<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReportRangeRequest;
use App\Http\Requests\StorePaymentRequest;
use App\Http\Requests\VoidPaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\PaymentQueryService;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentService $service,
        private readonly PaymentQueryService $queries,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::paginated($this->queries->list(
            $request->only(['customer_id', 'method', 'date_from', 'date_to', 'voided']),
            $this->perPage($request),
        ), PaymentResource::class);
    }

    public function summary(ReportRangeRequest $request): JsonResponse
    {
        return ApiResponse::success($this->queries->collections($request->from(), $request->to()), ApiResponse::MSG_FETCHED);
    }

    public function storeForInvoice(StorePaymentRequest $request, Invoice $invoice): JsonResponse
    {
        return ApiResponse::success(PaymentResource::make($this->service->payInvoice($invoice, $request->toDto())), ApiResponse::MSG_CREATED, 201);
    }

    public function void(VoidPaymentRequest $request, Payment $payment): JsonResponse
    {
        return ApiResponse::success(
            PaymentResource::make($this->service->void($payment, $request->validated('reason'), $request->user()->id)),
            ApiResponse::MSG_DONE,
        );
    }
}