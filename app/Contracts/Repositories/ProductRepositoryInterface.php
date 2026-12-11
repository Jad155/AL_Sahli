<?php

namespace App\Contracts\Repositories;

use App\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface ProductRepositoryInterface
{
    /** filters: search, category_id (مع تصنيفاتها), manufacturer, low_stock, active_only */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator;

    public function findByCode(string $code): ?Product;

    public function find(int $id): Product;

    public function findForUpdate(int $id): Product;

    public function findByBarcode(string $barcode): ?Product;

    /** @param list<int> $ids */
    public function findActiveByIds(array $ids): Collection;

    /** منتجات محددة حتى لو كانت غير فعّالة أو محذوفة (للمرتجعات) */
    /** @param list<int> $ids */
    public function findManyByIds(array $ids): Collection;

    /** @return list<array{id:int,name:string,barcode:?string,description:?string}> */
    public function catalog(int $limit): array;

    /**
     * كتالوج مقيّد بمنتجات محددة (مثلاً أصناف فاتورة عند الإرجاع)
     *
     * @param  list<int>  $ids
     * @return list<array{id:int,name:string,barcode:?string,description:?string}>
     */
    public function catalogByIds(array $ids): array;

    public function create(array $attributes): Product;

    public function update(Product $product, array $attributes): Product;

    public function delete(Product $product): void;

    public function changeStock(Product $product, int $delta): Product;
}
