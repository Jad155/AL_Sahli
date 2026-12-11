<?php

namespace App\Http\Controllers\Api\V1;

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
        return response()->json($this->queries->debts($request->sort(), $this->perPage($request)));
    }
}