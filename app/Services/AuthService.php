<?php

namespace App\Services;

use App\Support\ErrorCode;
use App\Exceptions\BusinessException;
use App\Contracts\Repositories\UserRepositoryInterface;
use App\DTOs\AuthenticatedUserData;
use App\DTOs\LoginData;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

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

        if (! $user->is_active) {
            throw new AccessDeniedHttpException('هذا الحساب موقوف، راجع المدير.');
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