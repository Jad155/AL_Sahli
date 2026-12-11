<?php

namespace App\DTOs;

final readonly class CategoryData
{
    public function __construct(
        public string $name,
        public ?int $parentId,
        public ?string $description,
        public int $sortOrder,
        public bool $isActive,
    ) {}

    public function toAttributes(): array
    {
        return [
            'name' => $this->name,
            'parent_id' => $this->parentId,
            'description' => $this->description,
            'sort_order' => $this->sortOrder,
            'is_active' => $this->isActive,
        ];
    }
}
