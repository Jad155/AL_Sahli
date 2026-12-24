<?php

namespace App\Support;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/** قراءة ورقة من ملف Excel (.xlsx) كأسطر [اسم العمود => القيمة]. السطر الأول أسماء الأعمدة. */
final class XlsxReader
{
    /**
     * @param  string|null  $sheet  null = أول ورقة
     * @return array<int, array<string, ?string>> المفتاح = رقم السطر بالإكسل
     */
    public static function rows(string $path, ?string $sheet = null): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('إضافة zip مو مفعّلة بـ PHP: افتح php.ini وشيل الفاصلة المنقوطة من قدام extension=zip');
        }

        $zip = new ZipArchive;
        if (! is_file($path) || $zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException("ما قدرت افتح الملف: {$path}");
        }

        try {
            $strings = $zip->locateName('xl/sharedStrings.xml') === false
                ? []
                : array_map(self::text(...), self::nodes(self::xml($zip, 'xl/sharedStrings.xml'), 'si'));

            return self::table(self::xml($zip, self::sheetPath($zip, $sheet)), $strings);
        } finally {
            $zip->close();
        }
    }

    private static function table(SimpleXMLElement $xml, array $strings): array
    {
        $header = null;
        $rows = [];
        $number = 0;

        foreach (self::nodes($xml, 'sheetData/m:row') as $row) {
            $number = (int) ($row['r'] ?? $number + 1);
            $cells = [];
            $column = -1;

            foreach (self::nodes($row, 'c') as $cell) {
                $column = isset($cell['r']) ? self::columnIndex((string) $cell['r']) : $column + 1;
                $cells[$column] = self::value($cell, $strings);
            }

            if ($header === null) {
                $header = array_filter($cells, fn (?string $name) => $name !== null);

                continue;
            }

            if (array_filter($cells, fn (?string $value) => $value !== null) !== []) {
                $rows[$number] = array_combine($header, array_map(fn (int $i) => $cells[$i] ?? null, array_keys($header)));
            }
        }

        return $rows;
    }

    private static function value(SimpleXMLElement $cell, array $strings): ?string
    {
        $raw = (string) (self::nodes($cell, 'v')[0] ?? '');
        $value = trim(match ((string) $cell['t']) {
            's' => $strings[(int) $raw] ?? '',
            'inlineStr' => implode('', array_map(self::text(...), self::nodes($cell, 'is'))), // ممكن تكون فاضية
            default => $raw,
        });

        return $value === '' ? null : $value;
    }

    private static function text(SimpleXMLElement $node): string
    {
        // النص المنسّق مقسوم لأكتر من <r><t>
        return implode('', array_map('strval', [...self::nodes($node, 't'), ...self::nodes($node, 'r/m:t')]));
    }

    private static function sheetPath(ZipArchive $zip, ?string $name): string
    {
        foreach (self::nodes(self::xml($zip, 'xl/workbook.xml'), 'sheets/m:sheet') as $sheet) {
            if ($name !== null && (string) $sheet['name'] !== $name) {
                continue;
            }

            $id = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];

            foreach (self::xml($zip, 'xl/_rels/workbook.xml.rels')->children() as $relation) {
                if ((string) $relation['Id'] === $id) {
                    $target = (string) $relation['Target'];

                    return str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/'.$target;
                }
            }
        }

        throw new RuntimeException("ما في ورقة اسمها «{$name}» بالملف.");
    }

    private static function xml(ZipArchive $zip, string $entry): SimpleXMLElement
    {
        $content = $zip->getFromName($entry);
        $xml = $content === false ? false : simplexml_load_string($content, SimpleXMLElement::class, LIBXML_NONET);

        return $xml ?: throw new RuntimeException("ملف Excel ناقص أو معطوب ({$entry}).");
    }

    /** @return list<SimpleXMLElement> */
    private static function nodes(SimpleXMLElement $node, string $path): array
    {
        $node->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        return $node->xpath('m:'.$path) ?: [];
    }

    /** AB12 => 27 */
    private static function columnIndex(string $reference): int
    {
        $index = 0;
        foreach (str_split(preg_replace('/\d+$/', '', $reference)) as $letter) {
            $index = $index * 26 + ord($letter) - 64;
        }

        return $index - 1;
    }
}
