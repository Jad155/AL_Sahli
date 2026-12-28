<?php

namespace App\Services;

use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Exceptions\BusinessException;
use App\Models\Product;
use App\Models\ProductImage;
use App\Support\ErrorCode;
use Illuminate\Database\ConnectionInterface;

/** صور المنتج (لحد 6). الصورة الأساسية = products.image_path */
class ProductImageService
{
    public const MAX = 6;

    public function __construct(
        private readonly ProductRepositoryInterface $products,
        private readonly ImageUploader $uploader,
        private readonly ConnectionInterface $db,
    ) {}

    /** بينفحص قبل رفع الملفات، وكمان جوا الـ transaction */
    public function ensureFits(int $current, int $added): void
    {
        if ($current + $added > self::MAX) {
            throw BusinessException::rule(
                ErrorCode::TOO_MANY_IMAGES, 'images',
                'الحد الأقصى لصور المنتج هو '.self::MAX.' صور.'
            );
        }
    }

    /**
     * بينّادى جوا transaction والمنتج مقفول.
     * $primary بتبدّل الصورة الأساسية (الحقل القديم image)، و$added بتنضاف بالآخر.
     *
     * @param  list<string>  $added
     * @return string|null مسار الصورة القديمة يلي لازم ينحذف ملفها بعد الـ commit
     */
    public function attach(Product $product, ?string $primary, array $added): ?string
    {
        $replaced = null;
        $current = $product->images()->get();
        $old = $current->firstWhere('path', $product->image_path);

        $this->ensureFits($current->count(), count($added) + ($primary !== null && $old === null ? 1 : 0));

        if ($primary !== null) {
            if ($old !== null) {
                $replaced = $old->path;
                $old->update(['path' => $primary]);
            } else {
                array_unshift($added, $primary);
            }
        }

        $next = $current->isEmpty() ? 0 : $current->max('sort_order') + 1;
        foreach ($added as $i => $path) {
            $product->images()->create(['path' => $path, 'sort_order' => $next + $i]);
        }

        $this->setPrimary($product, $primary ?? $product->image_path ?? $added[0] ?? null);

        return $replaced;
    }

    /** @param list<int>|null $order كل أرقام الصور بالترتيب الجديد */
    public function arrange(Product $product, ?array $order, ?int $primaryId): Product
    {
        return $this->db->transaction(function () use ($product, $order, $primaryId) {
            $product = $this->products->findForUpdate($product->id);
            $images = $product->images()->get()->keyBy('id');

            if ($order !== null) {
                $ids = $images->keys()->sort()->values()->all();
                if (collect($order)->sort()->values()->all() !== $ids) {
                    throw BusinessException::rule(ErrorCode::VALIDATION_FAILED, 'order', 'أرسل أرقام جميع صور المنتج بالترتيب الجديد.');
                }
                foreach ($order as $position => $id) {
                    $images[$id]->update(['sort_order' => $position]);
                }
            }

            if ($primaryId !== null) {
                $primary = $images->get($primaryId)
                    ?? throw BusinessException::rule(ErrorCode::VALIDATION_FAILED, 'primary_id', 'هذه الصورة ليست من صور المنتج.');
                $this->setPrimary($product, $primary->path);
            }

            return $product;
        });
    }

    /** إذا انحذفت الأساسية بتصير يلي بعدها هي الأساسية */
    public function delete(Product $product, ProductImage $image): Product
    {
        $product = $this->db->transaction(function () use ($product, $image) {
            $product = $this->products->findForUpdate($product->id);
            $image->delete();

            if ($product->image_path === $image->path) {
                $this->setPrimary($product, $product->images()->first()?->path);
            }

            return $product;
        });

        $this->uploader->delete($image->path);

        return $product;
    }

    private function setPrimary(Product $product, ?string $path): void
    {
        if ($product->image_path !== $path) {
            $this->products->update($product, ['image_path' => $path]);
        }
    }
}
