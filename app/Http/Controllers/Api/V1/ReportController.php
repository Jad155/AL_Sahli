<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\ApiResponse;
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
        return ApiResponse::success($this->service->dashboard($request->from(), $request->to()), ApiResponse::MSG_FETCHED);
    }

    public function series(ReportRangeRequest $request): JsonResponse
    {
        return ApiResponse::success($this->service->series($request->from(), $request->to(), $request->group()), ApiResponse::MSG_FETCHED);
    }

    public function topProducts(ReportRangeRequest $request): JsonResponse
    {
        return ApiResponse::success($this->service->topProducts(
            $request->from(), $request->to(), $request->limit(), $request->sort()
        ), ApiResponse::MSG_FETCHED);
    }

    public function sellers(ReportRangeRequest $request): JsonResponse
    {
        return ApiResponse::success($this->service->sellers($request->from(), $request->to()), ApiResponse::MSG_FETCHED);
    }

    public function customers(ReportRangeRequest $request): JsonResponse
    {
        return ApiResponse::success($this->service->customers($request->from(), $request->to(), $request->limit()), ApiResponse::MSG_FETCHED);
    }

    public function adjustments(ReportRangeRequest $request): JsonResponse
    {
        return ApiResponse::paginated($this->service->adjustments($request->from(), $request->to(), $this->perPage($request)));
    }

    /** الديون: مين مدين ومين دافع دفعة، وقديش دافع من كل فاتورة */
    public function debts(DebtReportRequest $request): JsonResponse
    {
        return ApiResponse::success($this->service->debts($request->filters(), $this->perPage($request)), ApiResponse::MSG_FETCHED);
    }

    /** الديون مجمّعة حسب الزبون */
    public function debtors(DebtReportRequest $request): JsonResponse
    {
        return ApiResponse::paginated($this->service->debtors($request->filters(), $this->perPage($request)));
    }

    public function inventory(): JsonResponse
    {
        return ApiResponse::success($this->service->inventory(), ApiResponse::MSG_FETCHED);
    }
}