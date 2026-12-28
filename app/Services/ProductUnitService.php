<?php

namespace App\Services;

use App\DTOs\ProductUnitData;
use App\Enums\Currency;
use App\Enums\PriceTier;
use App\Exceptions\BusinessException;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Support\ErrorCode;
use App\Support\LinePrice;
use App\Support\MoneyRounding;
use App\Support\ProductPrices;

/** وحدات المنتج: حفظها، واختيار وحدة سطر البيع أو الشراء */
class ProductUnitService
{
    /**
     * القائمة المبعوتة هي كل وحدات المنتج: يلي مو فيها بتنشال، والموجودة (نفس unit_id) بتضل بنفس رقمها.
     *
     * @param  list<ProductUnitData>  $units  فاضية = منتج بلا وحدات
     * @param  Currency|null  $typedIn  عملة الأسعار المكتوبة. null = عملة المنتج
     */
    public function sync(Product $product, array $units, ?Currency $typedIn, float $rate): void
    {
        $existing = $product->units()->get()->toBase()->keyBy('unit_id'); // toBase: except() عند Eloquent بتقارن id مو المفتاح
        $this->assertBaseNotLocked($product, $existing->firstWhere('is_base', true), $units);

        $kept = array_map(fn (ProductUnitData $u) => $u->unitId, $units);
        foreach ($existing->except($kept) as $removed) {
            $removed->update(['barcode' => null]); // الباركود بيتحرر لغيرها
            $removed->delete();
        }

        // تبديل باركودين بين وحدتين: منفضّيهم أول حتى ما يتعارضوا
        foreach ($units as $data) {
            $unit = $existing->get($data->unitId);
            if ($unit !== null && array_key_exists('barcode', $data->sent) && $unit->barcode !== $data->sent['barcode']) {
                $unit->update(['barcode' => null]);
            }
        }

        foreach ($units as $data) {
            $unit = $existing->get($data->unitId) ?? new ProductUnit(['product_id' => $product->id, 'unit_id' => $data->unitId]);
            $unit->fill(['factor' => $data->factor, 'is_base' => $data->isBase, 'sort_order' => $data->sortOrder]);
            $unit->fill($data->isBase
                ? self::emptyBaseColumns()
                : $data->sent + $this->priceColumns($product, $unit, $data->prices, $typedIn ?? $product->price_currency, $rate));
            $unit->save();
        }

        $product->unsetRelation('units');
        $product->refreshSearchText();
    }

    /** أسعار جديدة لوحدة (مثلاً من فاتورة شراء) */
    public function updatePrices(Product $product, ProductUnit $unit, array $prices, Currency $typedIn, float $rate): void
    {
        $unit->update($this->priceColumns($product, $unit, $prices, $typedIn, $rate));
    }

    /** وحدة السطر: المبعوتة، وإلا الأساسية، وإلا null (منتج بلا وحدات) */
    public function forLine(Product $product, ?int $productUnitId): ?ProductUnit
    {
        if ($productUnitId === null) {
            return $product->baseUnit();
        }

        return $product->units->firstWhere('id', $productUnitId) ?? throw BusinessException::rule(
            ErrorCode::VALIDATION_FAILED, 'product_unit_id', "الوحدة المختارة ليست من وحدات المنتج «{$product->name}»."
        );
    }

    /** المخزون معدود بالوحدة الأساسية، فتبديلها بيغيّر معنى الرقم */
    private function assertBaseNotLocked(Product $product, ?ProductUnit $base, array $units): void
    {
        foreach ($units as $data) {
            if ($base !== null && $data->isBase && $data->unitId !== $base->unit_id && (int) $product->stock_quantity !== 0) {
                throw BusinessException::rule(
                    ErrorCode::BASE_UNIT_LOCKED, 'units',
                    "لا يمكن تغيير الوحدة الأساسية للمنتج «{$product->name}» لأن مخزونه ({$product->stock_quantity}) محسوب بها. صفّر المخزون أولاً ثم أدخله بالوحدة الجديدة."
                );
            }
        }
    }

    private function priceColumns(Product $product, ProductUnit $unit, array $prices, Currency $typedIn, float $rate): array
    {
        $priced = $product->inUnit($unit);

        // واجهة بترجّع نفس المبلغ يلي شافته بالعملة التانية: السعر المحفوظ بيضل بالضبط
        if ($typedIn !== $product->price_currency) {
            $prices = array_filter($prices, fn (?float $price, string $tier) => MoneyRounding::dec($price)->isEqualTo(
                MoneyRounding::dec(LinePrice::listPrice($priced, PriceTier::from($tier), $rate)?->in($typedIn))
            ) === false, ARRAY_FILTER_USE_BOTH);
        }

        return array_diff_key(ProductPrices::columns($priced, $product->price_currency, $typedIn, $prices, $rate), ['price_currency' => 0]);
    }

    /** سعر وباركود وخصم الوحدة الأساسية محفوظين على المنتج بس */
    private static function emptyBaseColumns(): array
    {
        return array_fill_keys([
            'first_price_usd', 'second_price_usd', 'first_price_syp', 'second_price_syp',
            'barcode', 'first_max_discount_percent', 'second_max_discount_percent',
        ], null);
    }
}
