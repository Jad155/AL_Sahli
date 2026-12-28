<?php

namespace App\Services;

use App\Contracts\Repositories\ProductRepositoryInterface;
use App\DTOs\ProductData;
use App\DTOs\ScannedProduct;
use App\DTOs\StockChangeData;
use App\Enums\CompletionReason;
use App\Enums\StockMovementType;
use App\Enums\StockSource;
use App\Enums\UserRole;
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
        private readonly ProductUnitService $units,
    ) {}

    public function list(array $filters, int $perPage): LengthAwarePaginator
    {
        // الفئة الرئيسية بترجع منتجات كل تصنيفاتها كمان
        $filters = $this->categories->resolve($filters);

        return $this->products->paginate($filters, $perPage);
    }

    /** @return array<string, int> all = عندو سبب واحد عالأقل (المنتج ممكن ينعد بأكتر من سبب) */
    public function needsCompletionCounts(array $filters, UserRole $role): array
    {
        return $this->products->needsCompletionCounts($this->categories->resolve($filters), CompletionReason::visibleTo($role));
    }

    /** بحث فوري خفيف (أثناء الكتابة) بدون عدّ صفحات */
    public function search(string $term, array $filters, int $limit): Collection
    {
        $filters = $this->categories->resolve($filters);

        return $this->products->search($term, $filters, $limit);
    }

    public function show(Product $product): Product
    {
        return $product->load(['category.parent', 'images', 'units.unit']);
    }

    /** باركود المنتج أو وحدة من وحداته، وإلا رمز المنتج */
    public function findByBarcode(string $barcode): ScannedProduct
    {
        $scanned = $this->products->findByBarcode($barcode);

        if ($scanned === null) {
            $product = $this->products->findByCode($barcode) ?? throw (new ModelNotFoundException)->setModel(Product::class);
            $scanned = new ScannedProduct($product, $product->baseUnit());
        }

        $this->show($scanned->product);

        return $scanned;
    }

    public function create(ProductData $data, int $userId): Product
    {
        $this->images->ensureFits(0, count($data->images) + ($data->image ? 1 : 0));

        return $this->withUploads($data, function (?string $primary, array $added) use ($data, $userId) {
            $product = $this->products->create($data->toAttributes($this->converter->rate()) + ['stock_quantity' => 0]);
            $this->saveUnits($product, $data);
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
            $this->saveUnits($product, $data);

            return [$product, $this->images->attach($product, $primary, $added)];
        });
    }

    private function saveUnits(Product $product, ProductData $data): void
    {
        if ($data->units !== null) {
            $this->units->sync($product->refresh(), $data->units, $data->priceCurrency, $this->converter->rate());
        }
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
