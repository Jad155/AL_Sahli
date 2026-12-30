<?php

namespace App\Services;

use App\Enums\Currency;
use App\Enums\PriceTier;
use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Support\ProductPrices;
use App\Support\RecognitionTexts;
use App\Support\SearchNormalizer;
use App\Support\XlsxReader;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * استيراد منتجات الأمين من ملف Excel (ورقة products). مفتاح المطابقة: product_code.
 * - منتج جديد: بينضاف بكميته صفر وبلا تكلفة (مو موجودين بالملف، بينعبّوا من products/import?type=stock أو فاتورة شراء).
 * - المسعّر بالليرة بالملف بينحفظ بالليرة متل ما هو (price_currency = syp).
 * - منتج موجود: بيتحدّث اسمه وأسعاره بس. الفئة والباركود والوصف والصور والمخزون ما بينلمسوا (بيتعدّلوا من اللوحة).
 * - عمود recognition_texts اختياري (النصوص مفصولة بـ " | ")، والخانة الفاضية ما بتغيّر الموجود.
 * - بلا سعر أول أو تاني: بينضاف موقوف (is_active = false) حتى ما ينباع بصفر.
 * كله أو ولا شي: أي غلط بالملف بيوقف الاستيراد كامل.
 */
class ProductImportService
{
    private const SHEET = 'products';

    private const COLUMNS = [
        'product_code', 'name', 'barcode', 'main_category_key', 'subcategory', 'price_currency',
        'first_price_usd', 'second_price_usd', 'first_price_syp', 'second_price_syp', 'unit',
    ];

    public function __construct(
        private readonly ConnectionInterface $db,
    ) {}

    /**
     * @param  bool  $sypOnly  بس الأسطر المسعّرة بالليرة، والباقي ما بينلمس
     * @return array{rate: float, created: int, updated: int, unchanged: int, deleted: list<string>, inactive: list<string>, syp: int}
     */
    public function import(string $path, bool $dryRun = false, bool $sypOnly = false): array
    {
        $rows = $this->read($path);
        if ($sypOnly) {
            $rows = array_filter($rows, fn (array $row) => $row['price_currency'] === 'SYP');
        }
        // من القاعدة مباشرة مو من الكاش: الأمر ممكن يشتغل من جهاز تاني على قاعدة السيرفر
        $rate = (float) (ExchangeRate::query()->latest('id')->value('usd_to_syp') ?? config('pricing.default_usd_to_syp'));

        $this->db->beginTransaction();

        try {
            $result = $this->save($rows, $rate);
            $dryRun ? $this->db->rollBack() : $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();

            throw $e;
        }

        return $result;
    }

    private function save(array $rows, float $rate): array
    {
        $existing = Product::withTrashed()->whereIn('product_code', array_column($rows, 'product_code'))->get()->keyBy('product_code');
        $this->assertBarcodesFree($rows, $existing);
        $categories = $this->categories($rows);

        $result = ['rate' => $rate, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'deleted' => [], 'inactive' => [], 'syp' => 0];
        $new = [];

        foreach ($rows as $row) {
            $label = "{$row['product_code']} {$row['name']}";
            $prices = $this->prices($row);
            $priced = count($prices) === count(PriceTier::cases());
            $currency = Currency::from(strtolower($row['price_currency']));
            $result['syp'] += $row['price_currency'] === 'SYP' ? 1 : 0;
            $product = $existing->get($row['product_code']);
            $texts = RecognitionTexts::fromCell($row['recognition_texts'] ?? null);

            if ($product?->trashed()) {
                $result['deleted'][] = $label; // انحذف من اللوحة: ما منرجّعه

                continue;
            }

            if (! $priced) {
                $result['inactive'][] = $label;
            }

            if ($product !== null) {
                $wasUnpriced = $product->missingPrices() !== [];
                $product->fill(['name' => $row['name']] + ProductPrices::columns($product, $currency, $currency, $prices, $rate));
                if ($texts !== []) {
                    $product->recognition_texts = $texts;
                }
                if ($priced && $wasUnpriced) {
                    $product->is_active = true; // كان موقوف لأن سعره ناقص
                }
                $result[$product->isDirty() ? 'updated' : 'unchanged']++;
                $product->save();

                continue;
            }

            $new[] = [
                'product_code' => $row['product_code'],
                'name' => $row['name'],
                'barcode' => $row['barcode'],
                'category_id' => $categories[$row['main_category_key']][$row['subcategory'] ?? ''],
                'description' => $row['unit'] === null ? null : "الوحدة: {$row['unit']}",
                'recognition_texts' => $texts === [] ? null : json_encode($texts, JSON_UNESCAPED_UNICODE),
                'is_active' => $priced,
                // insert ما بيمر على Product::saving
                'search_text' => SearchNormalizer::forIndex($row['name'], $row['product_code'], $row['barcode'], null, ...$texts),
                'created_at' => now(),
                'updated_at' => now(),
            ] + ProductPrices::columns(null, $currency, $currency, $prices, $rate);
        }

        // دفعات: أسرع بكتير لما القاعدة على الإنترنت
        foreach (array_chunk($new, 200) as $chunk) {
            Product::query()->insert($chunk);
        }
        $result['created'] = count($new);

        return $result;
    }

    /** @return array<string, float> [first|second => السعر بعملة المنتج]، والناقص مو موجود */
    private function prices(array $row): array
    {
        $prices = [];
        foreach (PriceTier::values() as $tier) {
            $prices[$tier] = (float) $row["{$tier}_price_".strtolower($row['price_currency'])];
        }

        return array_filter($prices);
    }

    /** @return array<string, array<string, int>> [مفتاح الفئة الرئيسية][اسم الفرعية] => id، والفرعية الناقصة بتنضاف */
    private function categories(array $rows): array
    {
        $main = Category::query()->whereNull('parent_id')->whereNotNull('key')->pluck('id', 'key');
        $ids = [];

        foreach ($rows as $line => $row) {
            $key = $row['main_category_key'];
            $name = $row['subcategory'] ?? '';
            $parentId = $main[$key] ?? throw new RuntimeException("السطر {$line}: لا توجد فئة رئيسية مفتاحها «{$key}».");
            $ids[$key][$name] ??= $name === ''
                ? $parentId
                : Category::query()->firstOrCreate(['parent_id' => $parentId, 'name' => $name])->id;
        }

        return $ids;
    }

    private function assertBarcodesFree(array $rows, Collection $existing): void
    {
        $barcodes = [];
        foreach ($rows as $row) {
            if ($row['barcode'] !== null && ! $existing->has($row['product_code'])) {
                $barcodes[] = $row['barcode'];
            }
        }

        $taken = Product::withTrashed()->whereIn('barcode', $barcodes)->pluck('barcode')
            ->merge(ProductUnit::query()->whereIn('barcode', $barcodes)->pluck('barcode'));
        if ($taken->isNotEmpty()) {
            throw new RuntimeException('باركود مستخدم لمنتج آخر: '.$taken->implode('، '));
        }
    }

    private function read(string $path): array
    {
        $rows = XlsxReader::rows($path, self::SHEET);
        if ($rows === []) {
            throw new RuntimeException('ورقة products فارغة.');
        }

        $missing = array_diff(self::COLUMNS, array_keys(reset($rows)));
        if ($missing !== []) {
            throw new RuntimeException('أعمدة ناقصة في الملف: '.implode('، ', $missing));
        }

        $errors = [];
        $seen = ['product_code' => [], 'barcode' => []];

        foreach ($rows as $line => $row) {
            foreach (['product_code' => 50, 'name' => 255] as $column => $max) {
                if ($row[$column] === null || mb_strlen($row[$column]) > $max) {
                    $errors[] = "السطر {$line}: {$column} فارغ أو أطول من {$max} حرف";
                }
            }

            foreach ($seen as $column => $values) {
                if ($row[$column] !== null && isset($values[$row[$column]])) {
                    $errors[] = "السطر {$line}: {$column} «{$row[$column]}» مكرر (السطر {$values[$row[$column]]})";
                }
                $seen[$column][$row[$column] ?? ''] = $line;
            }

            if (! in_array($row['price_currency'], ['USD', 'SYP'], true)) {
                $errors[] = "السطر {$line}: price_currency يجب أن تكون USD أو SYP";
            }

            if (($error = RecognitionTexts::cellError(RecognitionTexts::fromCell($row['recognition_texts'] ?? null))) !== null) {
                $errors[] = "السطر {$line}: {$error}";
            }

            foreach (['first_price_usd', 'second_price_usd', 'first_price_syp', 'second_price_syp'] as $column) {
                if ($row[$column] !== null && (! is_numeric($row[$column]) || $row[$column] < 0)) {
                    $errors[] = "السطر {$line}: {$column} «{$row[$column]}» ليست رقماً صحيحاً";
                }
            }
        }

        if ($errors !== []) {
            throw new RuntimeException("في الملف أخطاء ولم يُضف أي منتج:\n".implode("\n", array_slice($errors, 0, 30)));
        }

        return $rows;
    }
}
