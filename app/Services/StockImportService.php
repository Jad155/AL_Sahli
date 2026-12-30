<?php

namespace App\Services;

use App\DTOs\StockChangeData;
use App\Enums\Currency;
use App\Enums\StockMovementType;
use App\Enums\StockSource;
use App\Exceptions\BusinessException;
use App\Models\Product;
use App\Support\ErrorCode;
use App\Support\RecognitionTexts;
use App\Support\XlsxReader;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * استيراد كميات وتكلفة المنتجات من إكسل (أول ورقة): product_code, quantity, cost وعمود cost_currency اختياري (USD أو SYP).
 * - عمود recognition_texts اختياري (النصوص مفصولة بـ " | ")، وإذا موجود فيه يكون الملف بلا quantity و cost (ملف products/export).
 * - quantity = الكمية يلي بالمستودع هلق (مو زيادة). الفرق عن المخزون الحالي بينحفظ كحركة مخزون type = import.
 * - الخانة الفاضية بتترك القيمة متل ما هي، والتكلفة صفر متل الفاضية.
 * - المعاينة بتعرض التغييرات والأسطر الغلط. الحفظ كله أو ولا شي.
 */
class StockImportService
{
    private const COLUMNS = ['product_code', 'quantity', 'cost'];

    private const MAX_QUANTITY = 1_000_000;

    private const MAX_COST = 10_000_000;

    public function __construct(
        private readonly StockService $stock,
        private readonly CurrencyConverter $converter,
        private readonly ConnectionInterface $db,
    ) {}

    public function import(string $path, string $fileName, bool $dryRun, int $userId): array
    {
        $rows = $this->read($path);

        return $this->db->transaction(function () use ($rows, $fileName, $dryRun, $userId) {
            $products = Product::query()
                ->whereIn('product_code', array_filter(array_column($rows, 'product_code')))
                ->orderBy('id')
                ->when(! $dryRun, fn ($q) => $q->lockForUpdate())
                ->get()->keyBy('product_code');

            [$changes, $errors] = $this->compare($rows, $products);

            if (! $dryRun) {
                $this->assertNoErrors($errors);
                array_walk($changes, fn (array $change) => $this->save($change, $products, $fileName, $userId));
            }

            return [
                'dry_run' => $dryRun,
                'summary' => [
                    'rows' => count($rows),
                    'quantity_changed' => count(array_filter($changes, fn (array $c) => $c['quantity_before'] !== $c['quantity_after'])),
                    'cost_changed' => count(array_filter($changes, fn (array $c) => $c['cost_before'] !== $c['cost_after'])),
                    'recognition_texts_changed' => count(array_filter($changes, $this->textsChanged(...))),
                    'unchanged' => count($rows) - count($changes) - count($errors),
                    'errors_count' => count($errors),
                ],
                'changes' => $changes,
                'errors' => array_map(fn (array $error) => array_diff_key($error, ['column' => 0]), $errors),
            ];
        });
    }

    private function read(string $path): array
    {
        try {
            $rows = XlsxReader::rows($path);
        } catch (RuntimeException) {
            throw BusinessException::rule(ErrorCode::IMPORT_FILE_INVALID, 'file', 'تعذّرت قراءة الملف. احفظه من إكسل بصيغة .xlsx وحاول مجدداً.');
        }

        $columns = array_keys(reset($rows) ?: []);
        $missing = array_diff(in_array('recognition_texts', $columns, true) ? ['product_code'] : self::COLUMNS, $columns);
        if ($missing !== []) {
            throw BusinessException::rule(
                ErrorCode::IMPORT_FILE_INVALID, 'file', $rows === [] ? 'الملف فارغ.' : 'أعمدة ناقصة في الملف: '.implode('، ', $missing)
            );
        }

        return array_map(fn (array $row) => $row + ['quantity' => null, 'cost' => null], $rows);
    }

    /** @return array{list<array>, list<array>} [التغييرات، الأخطاء (خطأ واحد لكل سطر)] */
    private function compare(array $rows, Collection $products): array
    {
        $changes = $errors = $seen = [];
        $rate = $this->converter->rate();

        foreach ($rows as $line => $row) {
            $code = $row['product_code'];
            $product = $products->get($code);
            $currency = strtolower($row['cost_currency'] ?? Currency::Usd->value);
            $quantity = $row['quantity'];
            $cost = $row['cost'];
            $texts = RecognitionTexts::fromCell($row['recognition_texts'] ?? null);

            $error = match (true) {
                $code === null => ['product_code', 'رمز المنتج فارغ.'],
                isset($seen[$code]) => ['product_code', "الرمز مكرر (السطر {$seen[$code]})."],
                $product === null => ['product_code', 'لا يوجد منتج بهذا الرمز.'],
                $quantity !== null && ! $this->isQuantity($quantity) => ['quantity', "الكمية «{$quantity}» يجب أن تكون عدداً صحيحاً لا يقل عن صفر."],
                $cost !== null && ! (is_numeric($cost) && $cost >= 0 && $cost <= self::MAX_COST) => ['cost', "التكلفة «{$cost}» يجب أن تكون رقماً لا يقل عن صفر."],
                Currency::tryFrom($currency) === null => ['cost_currency', 'عملة التكلفة يجب أن تكون USD أو SYP.'],
                ($textError = RecognitionTexts::cellError($texts)) !== null => ['recognition_texts', $textError],
                default => null,
            };
            $seen[$code ?? ''] ??= $line;

            if ($error !== null) {
                $errors[] = ['row' => $line, 'product_code' => $code, 'column' => $error[0], 'message' => $error[1]];

                continue;
            }

            $costBefore = $product->cost_price_usd === null ? null : (float) $product->cost_price_usd;
            $costUsd = $this->converter->toUsd((float) $cost, Currency::from($currency), $rate);
            $change = [
                'row' => $line,
                'product_id' => $product->id,
                'product_code' => $code,
                'name' => $product->name,
                'quantity_before' => (int) $product->stock_quantity,
                'quantity_after' => (int) ($quantity ?? $product->stock_quantity),
                'cost_before' => $costBefore,
                'cost_after' => $costUsd > 0 ? $costUsd : $costBefore,
            ];

            if (array_key_exists('recognition_texts', $row)) {
                $change['recognition_texts_before'] = $product->recognition_texts ?? [];
                $change['recognition_texts_after'] = $texts ?: $change['recognition_texts_before'];
            }

            if ($change['quantity_before'] !== $change['quantity_after'] || $change['cost_before'] !== $change['cost_after'] || $this->textsChanged($change)) {
                $changes[] = $change;
            }
        }

        return [$changes, $errors];
    }

    private function textsChanged(array $change): bool
    {
        return ($change['recognition_texts_before'] ?? []) !== ($change['recognition_texts_after'] ?? []);
    }

    private function isQuantity(string $value): bool
    {
        return is_numeric($value) && $value >= 0 && $value <= self::MAX_QUANTITY && floor((float) $value) === (float) $value;
    }

    private function save(array $change, Collection $products, string $fileName, int $userId): void
    {
        if ($change['cost_before'] !== $change['cost_after']) {
            $products[$change['product_code']]->update(['cost_price_usd' => $change['cost_after']]);
        }

        if ($this->textsChanged($change)) {
            $products[$change['product_code']]->update(['recognition_texts' => $change['recognition_texts_after']]);
        }

        if ($change['quantity_before'] !== $change['quantity_after']) {
            $this->stock->apply(new StockChangeData(
                productId: $change['product_id'],
                quantity: $change['quantity_after'] - $change['quantity_before'],
                type: StockMovementType::Import,
                source: StockSource::Manual,
                userId: $userId,
                note: mb_substr("استيراد ملف {$fileName}", 0, 255),
            ));
        }
    }

    private function assertNoErrors(array $errors): void
    {
        if ($errors === []) {
            return;
        }

        $fields = [];
        foreach ($errors as $error) {
            $fields["rows.{$error['row']}.{$error['column']}"] = [$error['message']];
        }

        throw new BusinessException('عدد الأسطر غير الصحيحة في الملف: '.count($errors).'. لم يُحفظ أي تغيير، صحّح الأخطاء ثم حاول مجدداً.', ErrorCode::IMPORT_HAS_ERRORS, 422, $fields);
    }
}
