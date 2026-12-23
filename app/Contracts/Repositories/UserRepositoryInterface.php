<?php

namespace App\Contracts\Repositories;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface UserRepositoryInterface
{
    public function findByEmail(string $email): ?User;

    public function paginate(int $perPage): LengthAwarePaginator;

    public function create(array $attributes): User;

    public function update(User $user, array $attributes): User;

    /** يُرجع النص الصريح للتوكن (يظهر مرة واحدة فقط) */
    public function createToken(User $user, string $deviceName): string;

    public function revokeCurrentToken(User $user): void;

    public function revokeAllTokens(User $user): void;

    /** يوقف كل التوكنات بدون حذفها (حتى نعرف نقول للحساب الموقوف account_disabled مو "انتهت الجلسة") */
    public function expireAllTokens(User $user): void;
}