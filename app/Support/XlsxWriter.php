<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/** ملف إكسل (.xlsx) بورقة وحدة. كل الخانات نص: الرموز متل 00123 و 1/2 بتضل متل ما هي، و "=1+1" ما بتصير معادلة. */
final class XlsxWriter
{
    /**
     * @param  list<string>  $header
     * @param  iterable<list<?string>>  $rows
     * @return string محتوى الملف
     */
    public static function contents(string $sheet, array $header, iterable $rows): string
    {
        $data = self::row($header);
        foreach ($rows as $row) {
            $data .= self::row($row);
        }

        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $office = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $package = 'http://schemas.openxmlformats.org/package/2006';
        $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml';
        $declaration = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';

        $files = [
            '[Content_Types].xml' => "<Types xmlns=\"{$package}/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/>"
                ."<Override PartName=\"/xl/workbook.xml\" ContentType=\"{$type}.sheet.main+xml\"/><Override PartName=\"/xl/worksheets/sheet1.xml\" ContentType=\"{$type}.worksheet+xml\"/><Override PartName=\"/xl/styles.xml\" ContentType=\"{$type}.styles+xml\"/></Types>",
            '_rels/.rels' => "<Relationships xmlns=\"{$package}/relationships\"><Relationship Id=\"rId1\" Type=\"{$office}/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>",
            'xl/workbook.xml' => "<workbook xmlns=\"{$main}\" xmlns:r=\"{$office}\"><sheets><sheet name=\"".self::escape($sheet).'" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => "<Relationships xmlns=\"{$package}/relationships\"><Relationship Id=\"rId1\" Type=\"{$office}/worksheet\" Target=\"worksheets/sheet1.xml\"/><Relationship Id=\"rId2\" Type=\"{$office}/styles\" Target=\"styles.xml\"/></Relationships>",
            // التنسيق رقم 1 = نص (numFmtId 49)
            'xl/styles.xml' => "<styleSheet xmlns=\"{$main}\"><fonts count=\"1\"><font><sz val=\"11\"/><name val=\"Calibri\"/></font></fonts><fills count=\"2\"><fill><patternFill patternType=\"none\"/></fill><fill><patternFill patternType=\"gray125\"/></fill></fills><borders count=\"1\"><border/></borders>"
                .'<cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf/><xf numFmtId="49" applyNumberFormat="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
            // العمود كله نص حتى الخانات يلي بتنكتب بعدين
            'xl/worksheets/sheet1.xml' => "<worksheet xmlns=\"{$main}\"><cols><col min=\"1\" max=\"".count($header)."\" width=\"28\" style=\"1\" customWidth=\"1\"/></cols><sheetData>{$data}</sheetData></worksheet>",
        ];

        $path = tempnam(sys_get_temp_dir(), 'xlsx');

        try {
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Cannot create the xlsx file.');
            }
            foreach ($files as $name => $xml) {
                $zip->addFromString($name, $declaration.$xml);
            }
            $zip->close();

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    private static function row(array $values): string
    {
        $cells = array_map(fn (?string $value) => $value === null || $value === ''
            ? '<c s="1"/>'
            : '<c s="1" t="inlineStr"><is><t xml:space="preserve">'.self::escape($value).'</t></is></c>', $values);

        return '<row>'.implode('', $cells).'</row>';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8');
    }
}
