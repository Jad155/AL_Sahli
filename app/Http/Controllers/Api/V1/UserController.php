<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserController extends Controller
{
    public function __construct(
        private readonly UserService $service,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return UserResource::collection($this->service->list($this->perPage($request)));
    }

    public function show(User $user): UserResource
    {
        return UserResource::make($user);
    }

    public function store(SaveUserRequest $request): JsonResponse
    {
        return UserResource::make($this->service->create($request->toDto()))
            ->response()
            ->setStatusCode(201);
    }

    public function update(SaveUserRequest $request, User $user): UserResource
    {
        return UserResource::make(
            $this->service->update($user, $request->toDto(), $request->user())
        );
    }
}