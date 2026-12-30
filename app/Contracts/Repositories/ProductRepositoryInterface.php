<?php

namespace App\Contracts\Repositories;

use App\DTOs\ScannedProduct;
use App\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface ProductRepositoryInterface
{
    /** filters: search, category_id (مع تصنيفاتها), manufacturer, low_stock, active_only, completion_reasons */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator;

    /**
     * @param  list<\App\Enums\CompletionReason>  $reasons
     * @return array<string, int> all + رقم لكل سبب
     */
    public function needsCompletionCounts(array $filters, array $reasons): array;

    /**
     * بحث فوري خفيف (بدون عدّ الصفحات) - نفس فلاتر paginate
     *
     * @return Collection<int, Product>
     */
    public function search(string $term, array $filters, int $limit): Collection;

    /**
     * المنتجات الفعّالة التانية يلي عندها نفس نصوص التعرّف
     *
     * @param  list<string>  $texts
     * @return array<string, list<array{id: int, name: string, product_code: ?string}>> المفتاح RecognitionTexts::key
     */
    public function sharingRecognitionTexts(array $texts, int $exceptId): array;

    /** @return iterable<Product> كل المنتجات بأعمدة ملف الإكسل */
    public function forExport(): iterable;

    public function activeCount(): int;

    /**
     * كتالوج مضيّق بكلمات (مثلاً كلمات قرأها الذكاء الاصطناعي من العلبة) - الأقرب أولاً
     *
     * @param  list<string>  $keywords
     * @return list<array{id:int,name:string,barcode:?string,description:?string}>
     */
    public function catalogMatching(array $keywords, int $limit): array;

    public function findByCode(string $code): ?Product;

    public function find(int $id): Product;

    public function findForUpdate(int $id): Product;

    /** باركود المنتج (= وحدته الأساسية) أو باركود وحدة من وحداته */
    public function findByBarcode(string $barcode): ?ScannedProduct;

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

    public function setCategory(array $ids, int $categoryId): void;

    public function delete(Product $product): void;

    public function changeStock(Product $product, int $delta): Product;
}
