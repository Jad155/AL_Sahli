<?php

namespace App\Services;

use App\Contracts\Repositories\UserRepositoryInterface;
use App\DTOs\UserData;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;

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
            throw ValidationException::withMessages([
                'user' => 'لا يمكنك تغيير دورك أو إيقاف حسابك بنفسك.',
            ]);
        }

        $user = $this->users->update($user, $data->toAttributes());

        if (! $user->is_active) {
            $this->users->revokeAllTokens($user);
        }

        return $user;
    }
}