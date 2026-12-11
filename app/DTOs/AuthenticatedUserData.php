<?php

namespace App\DTOs;

use App\Models\User;

final readonly class AuthenticatedUserData
{
    public function __construct(
        public User $user,
        public string $token,
    ) {}
}