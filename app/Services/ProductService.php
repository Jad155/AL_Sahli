<?php

namespace App\Services;

use App\Contracts\Repositories\CategoryRepositoryInterface;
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
        private readonly CategoryRepositoryInterface $categories,
        private readonly StockService $stock,
        private readonly ImageUploader $images,
        private readonly ConnectionInterface $db,
    ) {}

    public function list(array $filters, int $perPage): LengthAwarePaginator
    {
        if (! empty($filters['category_id'])) {
            // الفئة الرئيسية بترجع منتجات كل تصنيفاتها كمان
            $filters['category_ids'] = $this->categories->idsWithChildren((int) $filters['category_id']);
        }

        return $this->products->paginate($filters, $perPage);
    }

    /** بحث فوري خفيف (أثناء الكتابة) بدون عدّ صفحات */
    public function search(string $term, array $filters, int $limit): Collection
    {
        if (! empty($filters['category_id'])) {
            $filters['category_ids'] = $this->categories->idsWithChildren((int) $filters['category_id']);
        }

        return $this->products->search($term, $filters, $limit);
    }

    public function show(Product $product): Product
    {
        return $product->load('category.parent');
    }

    public function findByBarcode(string $barcode): Product
    {
        return ($this->products->findByBarcode($barcode) ?? $this->products->findByCode($barcode))?->load('category.parent')
            ?? throw (new ModelNotFoundException)->setModel(Product::class);
    }

    public function create(ProductData $data, int $userId): Product
    {
        $imagePath = $data->image ? $this->images->store($data->image) : null;

        try {
            return $this->db->transaction(function () use ($data, $userId, $imagePath) {
                $product = $this->products->create(
                    $data->toAttributes() + ['image_path' => $imagePath, 'stock_quantity' => 0]
                );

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

                return $product->refresh()->load('category.parent');
            });
        } catch (Throwable $e) {
            $this->images->delete($imagePath);

            throw $e;
        }
    }

    public function update(Product $product, ProductData $data): Product
    {
        $oldImage = $product->image_path;
        $newImage = $data->image ? $this->images->store($data->image) : null;

        $attributes = $data->toAttributes();
        if ($newImage !== null) {
            $attributes['image_path'] = $newImage;
        }

        $product = $this->products->update($product, $attributes);

        if ($newImage !== null) {
            $this->images->delete($oldImage);
        }

        return $product->load('category.parent');
    }

    public function delete(Product $product): void
    {
        $this->products->delete($product);
    }
}