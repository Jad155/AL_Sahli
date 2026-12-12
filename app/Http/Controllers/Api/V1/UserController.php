<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function __construct(
        private readonly UserService $service,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::paginated($this->service->list($this->perPage($request)), UserResource::class);
    }

    public function show(User $user): JsonResponse
    {
        return ApiResponse::success(UserResource::make($user), ApiResponse::MSG_FETCHED);
    }

    public function store(SaveUserRequest $request): JsonResponse
    {
        return ApiResponse::success(UserResource::make($this->service->create($request->toDto())), ApiResponse::MSG_CREATED, 201);
    }

    public function update(SaveUserRequest $request, User $user): JsonResponse
    {
        return ApiResponse::success(
            UserResource::make($this->service->update($user, $request->toDto(), $request->user())),
            ApiResponse::MSG_UPDATED,
        );
    }
}