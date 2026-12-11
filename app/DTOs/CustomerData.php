<?php

namespace App\DTOs;

use App\Enums\PriceTier;

final readonly class CustomerData
{
    public function __construct(
        public string $name,
        public ?string $shopName,
        public PriceTier $role,
        public ?string $phone,
        public ?string $address,
        public ?string $notes,
    ) {}

    public function toAttributes(): array
    {
        return [
            'name' => $this->name,
            'shop_name' => $this->shopName,
            'role' => $this->role,
            'phone' => $this->phone,
            'address' => $this->address,
            'notes' => $this->notes,
        ];
    }
}
