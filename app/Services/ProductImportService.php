<?php

namespace App\Services;

use App\Enums\Currency;
use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\Product;
use App\Support\SearchNormalizer;
use App\Support\XlsxReader;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * استيراد منتجات الأمين من ملف Excel (ورقة products). مفتاح المطابقة: product_code.
 * - منتج جديد: بينضاف بكميته صفر وتكلفته صفر (مو موجودين بالملف، بينعبّوا من فاتورة شراء).
 * - منتج موجود: بيتحدّث اسمه وأسعاره بس. الفئة والباركود والوصف والصور والمخزون ما بينلمسوا (بيتعدّلوا من اللوحة).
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
        private readonly CurrencyConverter $converter,
        private readonly ConnectionInterface $db,
    ) {}

    /**
     * @return array{rate: float, created: int, updated: int, unchanged: int, deleted: list<string>, inactive: list<string>, syp: int}
     */
    public function import(string $path, bool $dryRun = false): array
    {
        $rows = $this->read($path);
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
            $prices = $this->prices($row, $rate);
            $priced = ! in_array(null, $prices, true);
            $result['syp'] += $row['price_currency'] === 'SYP' ? 1 : 0;
            $product = $existing->get($row['product_code']);

            if ($product?->trashed()) {
                $result['deleted'][] = $label; // انحذف من اللوحة: ما منرجّعه

                continue;
            }

            if (! $priced) {
                $result['inactive'][] = $label;
            }

            if ($product !== null) {
                $wasUnpriced = (float) $product->first_price_usd <= 0 || (float) $product->second_price_usd <= 0;
                $product->fill(['name' => $row['name']] + array_filter($prices, fn (?float $price) => $price !== null));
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
                'first_price_usd' => $prices['first_price_usd'] ?? 0,
                'second_price_usd' => $prices['second_price_usd'] ?? 0,
                'is_active' => $priced,
                // insert ما بيمر على Product::saving
                'search_text' => SearchNormalizer::forIndex($row['name'], $row['product_code'], $row['barcode'], null),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        // دفعات: أسرع بكتير لما القاعدة على الإنترنت
        foreach (array_chunk($new, 200) as $chunk) {
            Product::query()->insert($chunk);
        }
        $result['created'] = count($new);

        return $result;
    }

    /** @return array{first_price_usd: ?float, second_price_usd: ?float} */
    private function prices(array $row, float $rate): array
    {
        $currency = $row['price_currency'] === 'SYP' ? Currency::Syp : Currency::Usd;
        $price = function (string $tier) use ($row, $currency, $rate): ?float {
            $amount = (float) $row["{$tier}_price_{$currency->value}"];

            return $amount > 0 ? $this->converter->toUsd($amount, $currency, $rate) : null;
        };

        return ['first_price_usd' => $price('first'), 'second_price_usd' => $price('second')];
    }

    /** @return array<string, array<string, int>> [مفتاح الفئة الرئيسية][اسم الفرعية] => id، والفرعية الناقصة بتنضاف */
    private function categories(array $rows): array
    {
        $main = Category::query()->whereNull('parent_id')->whereNotNull('key')->pluck('id', 'key');
        $ids = [];

        foreach ($rows as $line => $row) {
            $key = $row['main_category_key'];
            $name = $row['subcategory'] ?? '';
            $parentId = $main[$key] ?? throw new RuntimeException("السطر {$line}: ما في فئة رئيسية مفتاحها «{$key}».");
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

        $taken = Product::withTrashed()->whereIn('barcode', $barcodes)->pluck('barcode');
        if ($taken->isNotEmpty()) {
            throw new RuntimeException('باركود مستخدم لمنتج تاني بالقاعدة: '.$taken->implode('، '));
        }
    }

    private function read(string $path): array
    {
        $rows = XlsxReader::rows($path, self::SHEET);
        if ($rows === []) {
            throw new RuntimeException('ورقة products فاضية.');
        }

        $missing = array_diff(self::COLUMNS, array_keys(reset($rows)));
        if ($missing !== []) {
            throw new RuntimeException('أعمدة ناقصة بالملف: '.implode('، ', $missing));
        }

        $errors = [];
        $seen = ['product_code' => [], 'barcode' => []];

        foreach ($rows as $line => $row) {
            foreach (['product_code' => 50, 'name' => 255] as $column => $max) {
                if ($row[$column] === null || mb_strlen($row[$column]) > $max) {
                    $errors[] = "السطر {$line}: {$column} فاضي أو أطول من {$max} حرف";
                }
            }

            foreach ($seen as $column => $values) {
                if ($row[$column] !== null && isset($values[$row[$column]])) {
                    $errors[] = "السطر {$line}: {$column} «{$row[$column]}» مكرر (السطر {$values[$row[$column]]})";
                }
                $seen[$column][$row[$column] ?? ''] = $line;
            }

            if (! in_array($row['price_currency'], ['USD', 'SYP'], true)) {
                $errors[] = "السطر {$line}: price_currency لازم يكون USD أو SYP";
            }

            foreach (['first_price_usd', 'second_price_usd', 'first_price_syp', 'second_price_syp'] as $column) {
                if ($row[$column] !== null && (! is_numeric($row[$column]) || $row[$column] < 0)) {
                    $errors[] = "السطر {$line}: {$column} «{$row[$column]}» مو رقم صحيح";
                }
            }
        }

        if ($errors !== []) {
            throw new RuntimeException("الملف فيه أخطاء وما انضاف شي:\n".implode("\n", array_slice($errors, 0, 30)));
        }

        return $rows;
    }
}
