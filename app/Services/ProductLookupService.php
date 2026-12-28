<?php

namespace App\Services;

use App\Support\ErrorCode;
use App\Exceptions\BusinessException;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Services\ProductRecognizerInterface;
use App\DTOs\ProductMatch;
use App\DTOs\RecognitionResult;
use App\Models\Product;
use App\Models\ProductUnit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * البحث عن منتج في قاعدة البيانات بالصورة (ذكاء اصطناعي) أو بالباركود.
 * لا يغيّر المخزون أبداً، فقط يرجع المنتج المطابق والمرشحين.
 */
class ProductLookupService
{
    public function __construct(
        private readonly ProductRecognizerInterface $recognizer,
        private readonly ProductRepositoryInterface $products,
    ) {}

    /**
     * @param  list<int>|null  $onlyProductIds  حصر البحث بمنتجات محددة (مثلاً أصناف فاتورة)
     */
    public function identify(?UploadedFile $image, ?string $barcode, ?array $onlyProductIds = null): ProductMatch
    {
        if ($barcode !== null && $barcode !== '') {
            return $this->byBarcode($barcode);
        }

        if ($image !== null) {
            return $this->byImage($image, $onlyProductIds);
        }

        throw ValidationException::withMessages(['image' => 'أرسل صورة المنتج أو الباركود.']);
    }

    public function byBarcode(string $barcode): ProductMatch
    {
        $scanned = $this->products->findByBarcode(trim($barcode))
            ?? throw new BusinessException("لا يوجد منتج بالباركود {$barcode}.", ErrorCode::PRODUCT_NOT_FOUND, 404);

        return new ProductMatch(
            method: ProductMatch::METHOD_BARCODE,
            product: $scanned->product,
            confidence: 1.0,
            candidates: new Collection,
            barcodeRead: $barcode,
            unit: $scanned->unit,
        );
    }

    /** @param list<int>|null $onlyProductIds */
    public function byImage(UploadedFile $image, ?array $onlyProductIds = null): ProductMatch
    {
        $restricted = $onlyProductIds !== null;
        $max = (int) config('ai.max_catalog');

        if ($restricted) {
            $catalog = $this->products->catalogByIds($onlyProductIds);
        } elseif ($this->products->activeCount() <= $max) {
            $catalog = $this->products->catalog($max);
        } else {
            // كتالوج كبير: نقرأ العلبة أولاً ثم منبعت أقرب المنتجات بس
            $label = $this->recognizer->readLabel($image);

            if ($label->barcode !== null
                && ($scanned = $this->products->findByBarcode($label->barcode)) !== null
                && $scanned->product->is_active) {
                return new ProductMatch(
                    method: ProductMatch::METHOD_IMAGE,
                    product: $scanned->product,
                    confidence: 0.95,
                    candidates: new Collection,
                    barcodeRead: $label->barcode,
                    reason: 'تمت المطابقة بالباركود المقروء من الصورة.',
                    unit: $scanned->unit,
                );
            }

            $catalog = $this->products->catalogMatching($label->keywords, (int) config('ai.narrowed_catalog', 80));

            if ($catalog === []) {
                return new ProductMatch(
                    method: ProductMatch::METHOD_IMAGE,
                    product: null,
                    confidence: 0.0,
                    candidates: new Collection,
                    barcodeRead: $label->barcode,
                    reason: 'لم يتم العثور على منتج يشبه المكتوب على العلبة.',
                );
            }
        }

        $result = $this->recognizer->identify($image, $catalog);
        [$product, $confidence, $unit] = $this->resolveMatch($result, $onlyProductIds);

        $ids = array_values(array_unique(array_filter([$product?->id, ...$result->alternativeIds])));
        $candidates = $this->load($ids, $restricted)
            ->reject(fn (Product $p) => $p->id === $product?->id)
            ->values();

        return new ProductMatch(
            method: ProductMatch::METHOD_IMAGE,
            product: $product,
            confidence: $confidence,
            candidates: $candidates,
            barcodeRead: $result->barcodeRead,
            reason: $result->reason,
            candidateConfidences: $result->alternativeConfidences,
            unit: $unit,
        );
    }

    /**
     * @param  list<int>|null  $onlyProductIds
     * @return array{0: ?Product, 1: float, 2: ?ProductUnit}
     */
    private function resolveMatch(RecognitionResult $result, ?array $onlyProductIds): array
    {
        // باركود مقروء من الصورة ومطابق تماماً لمنتج في القاعدة = أقوى دليل
        if ($result->barcodeRead !== null
            && ($byBarcode = $this->products->findByBarcode($result->barcodeRead)) !== null
            && ($onlyProductIds === null || in_array($byBarcode->product->id, $onlyProductIds, true))) {
            return [$byBarcode->product, max($result->confidence, 0.95), $byBarcode->unit];
        }

        if ($result->productId === null) {
            return [null, 0.0, null];
        }

        return [$this->load([$result->productId], $onlyProductIds !== null)->first(), $result->confidence, null];
    }

    /** يحمّل المنتجات بنفس ترتيب المعرفات */
    private function load(array $ids, bool $includeInactive): Collection
    {
        $products = $includeInactive
            ? $this->products->findManyByIds($ids)
            : $this->products->findActiveByIds($ids);

        return $products
            ->sortBy(fn (Product $p) => array_search($p->id, $ids, true))
            ->values();
    }
}
