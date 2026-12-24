<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\DailySalesRequest;
use App\Http\Requests\DebtReportRequest;
use App\Http\Requests\ListRequest;
use App\Http\Requests\ReportRangeRequest;
use App\Http\Requests\StagnantProductsRequest;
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

    /** بضاعة موجودة بالمخزون وما انباعت من مدة */
    public function stagnantProducts(StagnantProductsRequest $request): JsonResponse
    {
        return ApiResponse::paginated($this->service->stagnantProducts(
            $request->days(), $request->filters('category_id', 'category_key'), $this->perPage($request)
        ));
    }

    /** الديون حسب عمرها: 0-30 و 31-60 و 61-90 وأكتر من 90 يوم */
    public function debtAging(ListRequest $request): JsonResponse
    {
        return ApiResponse::success($this->service->debtAging(
            $request->filters('customer_id', 'seller_id'), $this->perPage($request)
        ), ApiResponse::MSG_FETCHED);
    }

    /** قديش كل بياع غيّر أسعار */
    public function priceEdits(ReportRangeRequest $request): JsonResponse
    {
        return ApiResponse::success($this->service->priceEdits($request->from(), $request->to()), ApiResponse::MSG_FETCHED);
    }

    /** هامش الربح: الكل، وحسب الفئة الرئيسية */
    public function margin(ReportRangeRequest $request): JsonResponse
    {
        return ApiResponse::success($this->service->margin($request->from(), $request->to()), ApiResponse::MSG_FETCHED);
    }

    /** المبيعات حسب الفئة الرئيسية */
    public function categories(ReportRangeRequest $request): JsonResponse
    {
        return ApiResponse::success($this->service->categories($request->from(), $request->to()), ApiResponse::MSG_FETCHED);
    }

    /** مبيعات يوم (الافتراضي اليوم) لكل الأدوار: الوركر بيشوف مبيعاته بس */
    public function dailySales(DailySalesRequest $request): JsonResponse
    {
        return ApiResponse::success($this->service->dailySales($request->day(), $request->user()), ApiResponse::MSG_FETCHED);
    }

    public function inventory(): JsonResponse
    {
        return ApiResponse::success($this->service->inventory(), ApiResponse::MSG_FETCHED);
    }
}