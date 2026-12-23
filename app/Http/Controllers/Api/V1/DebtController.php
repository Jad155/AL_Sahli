<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\DebtListRequest;
use App\Services\PaymentQueryService;
use Illuminate\Http\JsonResponse;

class DebtController extends Controller
{
    public function __construct(
        private readonly PaymentQueryService $queries,
    ) {}

    public function index(DebtListRequest $request): JsonResponse
    {
        return ApiResponse::success($this->queries->debts($request->filters('customer_id', 'seller_id', 'date_from', 'date_to'), $request->sort(), $this->perPage($request)), ApiResponse::MSG_FETCHED);
    }
}