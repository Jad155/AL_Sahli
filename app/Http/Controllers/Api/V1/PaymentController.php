<?php

namespace App\Http\Controllers\Api\V1;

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
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentService $service,
        private readonly PaymentQueryService $queries,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return PaymentResource::collection($this->queries->list(
            $request->only(['customer_id', 'method', 'date_from', 'date_to', 'voided']),
            $this->perPage($request),
        ));
    }

    public function summary(ReportRangeRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->queries->collections($request->from(), $request->to())]);
    }

    public function storeForInvoice(StorePaymentRequest $request, Invoice $invoice): JsonResponse
    {
        return PaymentResource::make($this->service->payInvoice($invoice, $request->toDto()))
            ->response()
            ->setStatusCode(201);
    }

    public function void(VoidPaymentRequest $request, Payment $payment): PaymentResource
    {
        return PaymentResource::make(
            $this->service->void($payment, $request->validated('reason'), $request->user()->id)
        );
    }
}