<?php

namespace App\Services;

use App\Contracts\Repositories\ProductRepositoryInterface;
use App\DTOs\ProductData;
use App\DTOs\StockChangeData;
use App\Enums\StockMovementType;
use App\Enums\StockSource;
use App\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Throwable;

class ProductService
{
    public function __construct(
        private readonly ProductRepositoryInterface $products,
        private readonly CategoryFilter $categories,
        private readonly StockService $stock,
        private readonly ImageUploader $uploader,
        private readonly ProductImageService $images,
        private readonly CurrencyConverter $converter,
        private readonly ConnectionInterface $db,
    ) {}

    public function list(array $filters, int $perPage): LengthAwarePaginator
    {
        // الفئة الرئيسية بترجع منتجات كل تصنيفاتها كمان
        $filters = $this->categories->resolve($filters);

        return $this->products->paginate($filters, $perPage);
    }

    /** بحث فوري خفيف (أثناء الكتابة) بدون عدّ صفحات */
    public function search(string $term, array $filters, int $limit): Collection
    {
        $filters = $this->categories->resolve($filters);

        return $this->products->search($term, $filters, $limit);
    }

    public function show(Product $product): Product
    {
        return $product->load(['category.parent', 'images']);
    }

    public function findByBarcode(string $barcode): Product
    {
        return ($this->products->findByBarcode($barcode) ?? $this->products->findByCode($barcode))?->load(['category.parent', 'images'])
            ?? throw (new ModelNotFoundException)->setModel(Product::class);
    }

    public function create(ProductData $data, int $userId): Product
    {
        $this->images->ensureFits(0, count($data->images) + ($data->image ? 1 : 0));

        return $this->withUploads($data, function (?string $primary, array $added) use ($data, $userId) {
            $product = $this->products->create($data->toAttributes($this->converter->rate()) + ['stock_quantity' => 0]);
            $this->images->attach($product, $primary, $added);

            if ($data->initialStock > 0) {
                $this->stock->apply(new StockChangeData(
                    productId: $product->id,
                    quantity: $data->initialStock,
                    type: StockMovementType::Purchase,
                    source: StockSource::Manual,
                    userId: $userId,
                    note: 'رصيد افتتاحي',
                ));
            }

            return [$product, null];
        });
    }

    public function update(Product $product, ProductData $data): Product
    {
        $newPrimary = $data->image && $product->image_path === null ? 1 : 0;
        $this->images->ensureFits($product->images()->count(), count($data->images) + $newPrimary);

        return $this->withUploads($data, function (?string $primary, array $added) use ($data, $product) {
            $product = $this->products->findForUpdate($product->id);
            $product = $this->products->update($product, $data->toAttributes($this->converter->rate(), $product));

            return [$product, $this->images->attach($product, $primary, $added)];
        });
    }

    /**
     * بيرفع الصور قبل الـ transaction (حتى ما يضل المنتج مقفول وقت الرفع)، وإذا فشل الحفظ بيمسحها.
     *
     * @param  callable(?string, list<string>): array{Product, ?string}  $save  بيرجّع المنتج ومسار الصورة المستبدلة
     */
    private function withUploads(ProductData $data, callable $save): Product
    {
        $primary = null;
        $added = [];

        try {
            $primary = $data->image ? $this->uploader->store($data->image) : null;
            foreach ($data->images as $image) {
                $added[] = $this->uploader->store($image);
            }

            [$product, $replaced] = $this->db->transaction(fn () => $save($primary, $added));
        } catch (Throwable $e) {
            foreach ([$primary, ...$added] as $path) {
                $this->uploader->delete($path);
            }

            throw $e;
        }

        $this->uploader->delete($replaced);

        return $this->show($product->refresh());
    }

    /** @param  list<int>  $ids  موجودين كلهم (BulkMoveProductsRequest) */
    public function moveToCategory(array $ids, int $categoryId): void
    {
        $this->products->setCategory($ids, $categoryId);
    }

    public function delete(Product $product): void
    {
        $this->products->delete($product);
    }
}
