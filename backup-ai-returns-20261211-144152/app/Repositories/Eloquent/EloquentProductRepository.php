<?php

namespace App\Repositories\Eloquent;

use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class EloquentProductRepository implements ProductRepositoryInterface
{
    public function paginate(?string $search, bool $lowStockOnly, int $perPage): LengthAwarePaginator
    {
        return Product::query()
            ->when($search, fn ($q, $term) => $q->where(
                fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('barcode', 'like', "%{$term}%")
            ))
            ->when($lowStockOnly, fn ($q) => $q->whereColumn('stock_quantity', '<=', 'min_stock_alert'))
            ->orderBy('name')
            ->paginate($perPage);
    }

    public function find(int $id): Product
    {
        return Product::query()->findOrFail($id);
    }

    public function findForUpdate(int $id): Product
    {
        return Product::withTrashed()->lockForUpdate()->findOrFail($id);
    }

    public function findByBarcode(string $barcode): ?Product
    {
        return Product::query()->where('barcode', $barcode)->first();
    }

    public function findActiveByIds(array $ids): Collection
    {
        if ($ids === []) {
            return new Collection;
        }

        return Product::query()->whereIn('id', $ids)->where('is_active', true)->get();
    }

    public function findManyByIds(array $ids): Collection
    {
        if ($ids === []) {
            return new Collection;
        }

        return Product::withTrashed()->whereIn('id', $ids)->get();
    }

    public function catalog(int $limit): array
    {
        return $this->toCatalog(
            Product::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->limit($limit)
                ->get(['id', 'name', 'barcode', 'description'])
        );
    }

    public function catalogByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $this->toCatalog(
            Product::withTrashed()
                ->whereIn('id', $ids)
                ->orderBy('name')
                ->get(['id', 'name', 'barcode', 'description'])
        );
    }

    private function toCatalog(Collection $products): array
    {
        return $products
            ->map(fn (Product $p) => [
                'id' => (int) $p->id,
                'name' => $p->name,
                'barcode' => $p->barcode,
                'description' => $p->description,
            ])
            ->values()
            ->all();
    }

    public function create(array $attributes): Product
    {
        return Product::create($attributes);
    }

    public function update(Product $product, array $attributes): Product
    {
        $product->update($attributes);

        return $product->refresh();
    }

    public function delete(Product $product): void
    {
        $product->delete();
    }

    public function changeStock(Product $product, int $delta): Product
    {
        $product->stock_quantity += $delta;
        $product->save();

        return $product;
    }
}
