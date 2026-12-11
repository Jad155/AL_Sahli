<?php

namespace App\DTOs;

final readonly class CustomerData
{
    public function __construct(
        public string $name,
        public ?string $phone,
        public ?string $address,
        public ?string $notes,
    ) {}

    public function toAttributes(): array
    {
        return [
            'name' => $this->name,
            'phone' => $this->phone,
            'address' => $this->address,
            'notes' => $this->notes,
        ];
    }
}