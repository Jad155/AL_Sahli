<?php

namespace App\Services;

use App\Contracts\Repositories\CategoryRepositoryInterface;
use App\DTOs\CategoryData;
use App\Models\Category;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class CategoryService
{
    public function __construct(
        private readonly CategoryRepositoryInterface $categories,
    ) {}

    public function tree(bool $activeOnly): Collection
    {
        return $this->categories->tree($activeOnly);
    }

    public function list(array $filters): Collection
    {
        return $this->categories->list($filters);
    }

    public function show(Category $category): Category
    {
        return $this->categories->loadDetails($category);
    }

    public function create(CategoryData $data): Category
    {
        $this->assertValidParent(null, $data->parentId);

        return $this->categories->loadDetails($this->categories->create($data->toAttributes()));
    }

    public function update(Category $category, CategoryData $data): Category
    {
        $this->assertValidParent($category, $data->parentId);

        return $this->categories->loadDetails($this->categories->update($category, $data->toAttributes()));
    }

    public function delete(Category $category): void
    {
        if ($this->categories->hasChildren($category)) {
            throw ValidationException::withMessages([
                'category' => 'لا يمكن حذف فئة فيها تصنيفات، احذف التصنيفات أو انقلها أولاً.',
            ]);
        }

        if ($this->categories->hasProducts($category)) {
            throw ValidationException::withMessages([
                'category' => 'لا يمكن حذف فئة فيها منتجات، انقل المنتجات لفئة ثانية أولاً.',
            ]);
        }

        $this->categories->delete($category);
    }

    /** مستويين فقط: فئة رئيسية ← تصنيف */
    private function assertValidParent(?Category $category, ?int $parentId): void
    {
        if ($parentId === null) {
            return;
        }

        if ($category !== null && $parentId === (int) $category->id) {
            throw ValidationException::withMessages(['parent_id' => 'الفئة ما بتصير أب لنفسها.']);
        }

        $parent = Category::query()->find($parentId);

        if ($parent === null || $parent->parent_id !== null) {
            throw ValidationException::withMessages([
                'parent_id' => 'الأب لازم يكون فئة رئيسية (مو تصنيف فرعي).',
            ]);
        }

        if ($category !== null && $this->categories->hasChildren($category)) {
            throw ValidationException::withMessages([
                'parent_id' => 'هالفئة فيها تصنيفات، ما بتصير تصنيف فرعي.',
            ]);
        }
    }
}
