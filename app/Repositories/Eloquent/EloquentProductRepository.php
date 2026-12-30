<?php

namespace App\Repositories\Eloquent;

use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Enums\CompletionReason;
use App\DTOs\ScannedProduct;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Support\ProductSearchQuery;
use App\Support\RecognitionTexts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class EloquentProductRepository implements ProductRepositoryInterface
{
    /** أعمدة خفيفة لنتائج البحث الفوري (بدون الوصف ونص البحث) */
    private const SUGGESTION_COLUMNS = [
        'id', 'category_id', 'name', 'product_code', 'manufacturer', 'barcode', 'recognition_texts', 'image_path',
        'cost_price_usd', 'first_price_usd', 'second_price_usd',
        'price_currency', 'first_price_syp', 'second_price_syp', 'first_max_discount_percent', 'second_max_discount_percent',
        'stock_quantity', 'min_stock_alert', 'is_active', 'created_at',
    ];

    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        $query = $this->filtered($filters)->with(['category.parent', 'images', 'units.unit']);

        return $query->orderBy('name')->orderBy('id')->paginate($perPage);
    }

    public function search(string $term, array $filters, int $limit): Collection
    {
        return $this->filtered(['search' => $term] + $filters)
            ->select(self::SUGGESTION_COLUMNS)
            ->with(['category.parent', 'units.unit'])
            ->orderBy('name')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    public function sharingRecognitionTexts(array $texts, int $exceptId): array
    {
        $shared = array_fill_keys(array_map(RecognitionTexts::key(...), $texts), []);

        // المقارنة هون مو بالـ SQL: مقارنة JSON بـ MySQL بتفرّق بين الحروف الكبيرة والصغيرة
        $products = Product::query()->toBase()->where('is_active', true)->whereNotNull('recognition_texts')
            ->where('id', '!=', $exceptId)->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'product_code', 'recognition_texts']);

        foreach ($products as $product) {
            foreach (json_decode($product->recognition_texts, true) ?? [] as $text) {
                if (isset($shared[$key = RecognitionTexts::key($text)])) {
                    $shared[$key][] = ['id' => (int) $product->id, 'name' => $product->name, 'product_code' => $product->product_code];
                }
            }
        }

        return $shared;
    }

    public function forExport(): iterable
    {
        return Product::query()->select(['id', 'product_code', 'name', 'manufacturer', 'barcode', 'recognition_texts'])
            ->orderBy('name')->orderBy('id')->get();
    }

    public function activeCount(): int
    {
        return Product::query()->where('is_active', true)->count();
    }

    public function catalogMatching(array $keywords, int $limit): array
    {
        $query = Product::query()->where('is_active', true);

        if (! ProductSearchQuery::applyAny($query, $keywords)) {
            return [];
        }

        return $this->toCatalog($query->limit($limit)->get(['id', 'name', 'barcode', 'description']));
    }

    /** الفلاتر المشتركة بين القائمة والبحث الفوري */
    private function filtered(array $filters): Builder
    {
        $query = Product::query();

        ProductSearchQuery::apply($query, $filters['search'] ?? null);

        return $query
            ->when($filters['category_ids'] ?? null, fn ($q, $ids) => $q->whereIn('category_id', $ids))
            ->when($filters['manufacturer'] ?? null, fn ($q, $v) => $q->where('manufacturer', 'like', "%{$v}%"))
            ->when($filters['low_stock'] ?? false, fn ($q) => $q->whereColumn('stock_quantity', '<=', 'min_stock_alert'))
            ->when(isset($filters['is_active']), fn ($q) => $q->where('is_active', $filters['is_active']))
            ->when($filters['active_only'] ?? false, fn ($q) => $q->where('is_active', true))
            ->when($filters['completion_reasons'] ?? [], fn ($q, $reasons) => $this->whereNeedsCompletion($q, $reasons));
    }

    public function needsCompletionCounts(array $filters, array $reasons): array
    {
        $count = fn (array $reasons) => $this->filtered(['completion_reasons' => $reasons] + $filters)->count();
        $counts = ['all' => $count($reasons)];

        foreach ($reasons as $reason) {
            $counts[$reason->value] = $count([$reason]);
        }

        return $counts;
    }

    /** @param  list<CompletionReason>  $reasons  يكفي سبب واحد */
    private function whereNeedsCompletion(Builder $query, array $reasons): void
    {
        $query->where(function (Builder $any) use ($reasons) {
            foreach ($reasons as $reason) {
                $any->orWhere(fn (Builder $q) => match ($reason) {
                    // نفس Product::missingPrices: السعر الناقص بعملة المنتج هو null أو صفر
                    CompletionReason::MissingPrices => $q->whereRaw(
                        "COALESCE(CASE WHEN price_currency = 'syp' THEN first_price_syp ELSE first_price_usd END, 0) <= 0
                        OR COALESCE(CASE WHEN price_currency = 'syp' THEN second_price_syp ELSE second_price_usd END, 0) <= 0"
                    )->orWhereHas('units', fn (Builder $u) => $u->where('is_base', false)->whereRaw(
                        // وحدة ناقصها سعر. (سعر الأساسية هو سعر المنتج)
                        "(COALESCE(CASE WHEN products.price_currency = 'syp' THEN product_units.first_price_syp ELSE product_units.first_price_usd END, 0) <= 0
                        OR COALESCE(CASE WHEN products.price_currency = 'syp' THEN product_units.second_price_syp ELSE product_units.second_price_usd END, 0) <= 0)"
                    )),
                    CompletionReason::CostMissing => $q->whereNull('cost_price_usd'),
                    CompletionReason::NoImages => $q->whereDoesntHave('images'),
                    CompletionReason::NoDescription => $q->whereRaw("TRIM(COALESCE(description, '')) = ''"),
                    CompletionReason::OutOfStock => $q->where('stock_quantity', '<=', 0),
                    // آخر كلمة هي "عام" (مو "طعام")
                    CompletionReason::GeneralSubcategory => $q->whereHas('category', fn ($c) => $c
                        ->whereNotNull('parent_id')
                        ->where(fn ($n) => $n->where('name', 'عام')->orWhere('name', 'like', '% عام'))),
                });
            }
        });
    }

    public function findByCode(string $code): ?Product
    {
        return Product::query()->where('product_code', $code)->first();
    }

    public function find(int $id): Product
    {
        return Product::query()->findOrFail($id);
    }

    public function findForUpdate(int $id): Product
    {
        return Product::withTrashed()->lockForUpdate()->findOrFail($id);
    }

    public function findByBarcode(string $barcode): ?ScannedProduct
    {
        $product = Product::query()->where('barcode', $barcode)->first();

        if ($product !== null) {
            return new ScannedProduct($product, $product->baseUnit());
        }

        $unit = ProductUnit::query()->where('barcode', $barcode)->whereHas('product')->with('product')->first();

        return $unit === null ? null : new ScannedProduct($unit->product, $unit);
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
        $product = Product::create($attributes);

        // رمز تلقائي إذا ما انبعت رمز
        if (blank($product->product_code)) {
            $product->update(['product_code' => sprintf('P-%05d', $product->id)]);
        }

        return $product;
    }

    public function update(Product $product, array $attributes): Product
    {
        $product->update($attributes);

        return $product->refresh();
    }

    public function setCategory(array $ids, int $categoryId): void
    {
        Product::query()->whereIn('id', $ids)->update(['category_id' => $categoryId]);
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
