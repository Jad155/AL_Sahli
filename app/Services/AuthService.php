<?php

namespace App\Services;

use App\Support\ApiResponse;
use App\Support\ErrorCode;
use App\Exceptions\BusinessException;
use App\Contracts\Repositories\UserRepositoryInterface;
use App\DTOs\AuthenticatedUserData;
use App\DTOs\LoginData;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class AuthService
{
    public function __construct(
        private readonly UserRepositoryInterface $users,
    ) {}

    public function login(LoginData $data): AuthenticatedUserData
    {
        $user = $this->users->findByEmail($data->email);

        if ($user === null || ! Hash::check($data->password, $user->password)) {
            throw new BusinessException('بيانات الدخول غير صحيحة.', ErrorCode::INVALID_CREDENTIALS, 401);
        }

        // كلمة السر الافتراضية مكتوبة بالكود العام: ما بتدخّل حدا على السيرفر (php artisan accounts:secure)
        $isDemoLogin = $data->password === User::DEFAULT_PASSWORD && ! app()->environment(User::DEMO_ENVIRONMENTS);

        if (! $user->is_active || $isDemoLogin) {
            throw new BusinessException(ApiResponse::MSG_ACCOUNT_DISABLED, ErrorCode::ACCOUNT_DISABLED, 403);
        }

        return new AuthenticatedUserData(
            user: $user,
            token: $this->users->createToken($user, $data->deviceName),
        );
    }

    public function logout(User $user): void
    {
        $this->users->revokeCurrentToken($user);
    }
}