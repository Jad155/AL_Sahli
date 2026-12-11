<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\DebtReportRequest;
use App\Http\Requests\ReportRangeRequest;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $service,
    ) {}

    public function dashboard(ReportRangeRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->service->dashboard($request->from(), $request->to())]);
    }

    public function series(ReportRangeRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->service->series($request->from(), $request->to(), $request->group())]);
    }

    public function topProducts(ReportRangeRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->service->topProducts(
            $request->from(), $request->to(), $request->limit(), $request->sort()
        )]);
    }

    public function sellers(ReportRangeRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->service->sellers($request->from(), $request->to())]);
    }

    public function customers(ReportRangeRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->service->customers($request->from(), $request->to(), $request->limit())]);
    }

    public function adjustments(ReportRangeRequest $request): JsonResponse
    {
        return response()->json($this->service->adjustments($request->from(), $request->to(), $this->perPage($request)));
    }

    /** الديون: مين مدين ومين دافع دفعة، وقديش دافع من كل فاتورة */
    public function debts(DebtReportRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->service->debts($request->filters(), $this->perPage($request))]);
    }

    /** الديون مجمّعة حسب الزبون */
    public function debtors(DebtReportRequest $request): JsonResponse
    {
        return response()->json($this->service->debtors($request->filters(), $this->perPage($request)));
    }

    public function inventory(): JsonResponse
    {
        return response()->json(['data' => $this->service->inventory()]);
    }
}