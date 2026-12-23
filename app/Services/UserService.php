<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Contracts\Repositories\UserRepositoryInterface;
use App\DTOs\UserData;
use App\Models\User;
use App\Support\ErrorCode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class UserService
{
    public function __construct(
        private readonly UserRepositoryInterface $users,
    ) {}

    public function list(int $perPage): LengthAwarePaginator
    {
        return $this->users->paginate($perPage);
    }

    public function create(UserData $data): User
    {
        return $this->users->create($data->toAttributes());
    }

    public function update(User $user, UserData $data, User $actor): User
    {
        if ($actor->is($user) && ($data->role !== $user->role || ! $data->isActive)) {
            throw BusinessException::rule(
                ErrorCode::CANNOT_CHANGE_OWN_ACCOUNT, 'user', 'لا يمكنك تغيير دورك أو إيقاف حسابك بنفسك.'
            );
        }

        $user = $this->users->update($user, $data->toAttributes());

        if (! $user->is_active) {
            $this->users->expireAllTokens($user);
        } elseif ($data->password !== null) {
            $this->users->revokeAllTokens($user);
        }

        return $user;
    }

    /** كلمة مرور جديدة من السوبر أدمن: بيطلع المستخدم من كل أجهزته */
    public function resetPassword(User $user, string $password): User
    {
        $user = $this->users->update($user, ['password' => $password]);
        $this->users->revokeAllTokens($user);

        return $user;
    }
}
