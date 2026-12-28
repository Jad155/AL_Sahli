<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Contracts\Repositories\CategoryRepositoryInterface;
use App\DTOs\CategoryData;
use App\Models\Category;
use App\Models\User;
use App\Support\ErrorCode;
use Illuminate\Support\Collection;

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

    public function create(CategoryData $data, User $actor): Category
    {
        if ($data->parentId === null) {
            $this->assertCanManageMain($actor);
        }

        $this->assertValidParent(null, $data->parentId);

        return $this->categories->loadDetails($this->categories->create($data->toAttributes()));
    }

    public function update(Category $category, CategoryData $data, User $actor): Category
    {
        $becomesMain = $category->parent_id !== null && $data->parentId === null;
        $changesLabels = $data->setsLabels() && $category->only(['first_price_label', 'second_price_label'])
            !== ['first_price_label' => $data->firstPriceLabel, 'second_price_label' => $data->secondPriceLabel];

        if ($becomesMain || $changesLabels) {
            $this->assertCanManageMain($actor);
        }

        $this->assertValidParent($category, $data->parentId);

        // الفئة الأساسية (إلها key) بتضل رئيسية
        if ($category->key !== null && $data->parentId !== null) {
            throw BusinessException::rule(
                ErrorCode::CATEGORY_PROTECTED, 'parent_id', 'هذه فئة أساسية ولا يمكن تحويلها إلى تصنيف فرعي.'
            );
        }

        return $this->categories->loadDetails($this->categories->update($category, $data->toAttributes()));
    }

    public function delete(Category $category): void
    {
        if ($category->key !== null) {
            throw BusinessException::rule(
                ErrorCode::CATEGORY_PROTECTED, 'category', 'هذه فئة أساسية ولا يمكن حذفها. يمكنك تعديل اسمها أو إيقافها.'
            );
        }

        if ($this->categories->hasChildren($category)) {
            throw BusinessException::rule(
                ErrorCode::CATEGORY_NOT_EMPTY, 'category', 'لا يمكن حذف فئة فيها تصنيفات، احذف التصنيفات أو انقلها أولاً.'
            );
        }

        if ($this->categories->hasProducts($category)) {
            throw BusinessException::rule(
                ErrorCode::CATEGORY_NOT_EMPTY, 'category', 'لا يمكن حذف فئة فيها منتجات، انقل المنتجات إلى فئة أخرى أولاً.'
            );
        }

        $this->categories->delete($category);
    }

    /** الفئات الرئيسية وأسماء أسعارها: السوبر أدمن بس */
    private function assertCanManageMain(User $actor): void
    {
        if (! $actor->role->canManageMainCategories()) {
            throw new BusinessException('إضافة فئة رئيسية أو تغيير أسماء أسعارها متاح للمدير العام فقط.', ErrorCode::FORBIDDEN, 403);
        }
    }

    /** مستويين فقط: فئة رئيسية ← تصنيف */
    private function assertValidParent(?Category $category, ?int $parentId): void
    {
        if ($parentId === null) {
            return;
        }

        if ($category !== null && $parentId === (int) $category->id) {
            throw BusinessException::rule(ErrorCode::INVALID_PARENT_CATEGORY, 'parent_id', 'لا يمكن أن تكون الفئة تابعة لنفسها.');
        }

        $parent = Category::query()->find($parentId);

        if ($parent === null || $parent->parent_id !== null) {
            throw BusinessException::rule(
                ErrorCode::INVALID_PARENT_CATEGORY, 'parent_id', 'يجب اختيار فئة رئيسية، لا تصنيف فرعي.'
            );
        }

        if ($category !== null && $this->categories->hasChildren($category)) {
            throw BusinessException::rule(
                ErrorCode::INVALID_PARENT_CATEGORY, 'parent_id', 'تحتوي هذه الفئة على تصنيفات، لذلك لا يمكن تحويلها إلى تصنيف فرعي.'
            );
        }
    }
}
