<?php

namespace App\Contracts\Repositories;

use App\Models\Category;
use Illuminate\Support\Collection;

interface CategoryRepositoryInterface
{
    /** الفئات الرئيسية مع تصنيفاتها (شجرة) */
    public function tree(bool $activeOnly): Collection;

    /** قائمة مسطحة مع فلترة */
    public function list(array $filters): Collection;

    /** رقم الفئة من مفتاحها الثابت (human, labs, ...) */
    public function idByKey(string $key): ?int;

    /** رقم الفئة + أرقام كل تصنيفاتها الفرعية */
    public function idsWithChildren(int $categoryId): array;

    public function create(array $attributes): Category;

    public function update(Category $category, array $attributes): Category;

    public function delete(Category $category): void;

    public function hasProducts(Category $category): bool;

    public function hasChildren(Category $category): bool;

    public function loadDetails(Category $category): Category;
}
