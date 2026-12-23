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
        public ?string $firstPriceLabel = null, // null = ما انبعت (بيضل القديم)
        public ?string $secondPriceLabel = null,
    ) {}

    public function toAttributes(): array
    {
        return [
            'name' => $this->name,
            'parent_id' => $this->parentId,
            'description' => $this->description,
            'sort_order' => $this->sortOrder,
            'is_active' => $this->isActive,
        ] + ($this->setsLabels() ? [
            'first_price_label' => $this->firstPriceLabel,
            'second_price_label' => $this->secondPriceLabel,
        ] : []);
    }

    /** أسماء الأسعار للفئة الرئيسية بس */
    public function setsLabels(): bool
    {
        return $this->parentId === null && $this->firstPriceLabel !== null;
    }
}
