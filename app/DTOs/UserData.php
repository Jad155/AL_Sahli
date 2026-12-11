<?php

namespace App\DTOs;

use App\Enums\UserRole;

final readonly class UserData
{
    public function __construct(
        public string $name,
        public string $email,
        public UserRole $role,
        public ?string $phone,
        public bool $isActive,
        public ?string $password = null,
    ) {}

    public function toAttributes(): array
    {
        return [
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'phone' => $this->phone,
            'is_active' => $this->isActive,
        ] + ($this->password !== null ? ['password' => $this->password] : []);
    }
}