<?php

namespace App\Repositories\Eloquent;

use App\Contracts\Repositories\CategoryRepositoryInterface;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Collection;

class EloquentCategoryRepository implements CategoryRepositoryInterface
{
    public function tree(bool $activeOnly): Collection
    {
        return Category::query()
            ->whereNull('parent_id')
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->with(['children' => fn ($q) => $q
                ->when($activeOnly, fn ($q) => $q->where('is_active', true))
                ->with('parent')
                ->withCount('products')])
            ->withCount('products')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    public function list(array $filters): Collection
    {
        return Category::query()
            ->with('parent')
            ->withCount('products')
            ->when(array_key_exists('parent_id', $filters), fn ($q) => $filters['parent_id'] === null
                ? $q->whereNull('parent_id')
                : $q->where('parent_id', $filters['parent_id']))
            ->when($filters['search'] ?? null, fn ($q, $term) => $q->where('name', 'like', "%{$term}%"))
            ->when($filters['active_only'] ?? false, fn ($q) => $q->where('is_active', true))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    public function idByKey(string $key): ?int
    {
        $id = Category::query()->where('key', $key)->value('id');

        return $id !== null ? (int) $id : null;
    }

    public function idsWithChildren(int $categoryId): array
    {
        return Category::query()
            ->where('id', $categoryId)
            ->orWhere('parent_id', $categoryId)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function create(array $attributes): Category
    {
        return Category::create($attributes);
    }

    public function update(Category $category, array $attributes): Category
    {
        $category->update($attributes);

        return $category->refresh();
    }

    public function delete(Category $category): void
    {
        $category->delete();
    }

    public function hasProducts(Category $category): bool
    {
        return Product::query()->where('category_id', $category->id)->exists();
    }

    public function hasChildren(Category $category): bool
    {
        return $category->children()->exists();
    }

    public function loadDetails(Category $category): Category
    {
        return $category->load(['parent', 'children' => fn ($q) => $q->with('parent')->withCount('products')])
            ->loadCount('products');
    }
}
