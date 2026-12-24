<?php

namespace Tests\Concerns;

use ZipArchive;

trait MakesXlsx
{
    private array $xlsxFiles = [];

    protected function tearDown(): void
    {
        array_map('unlink', $this->xlsxFiles);
        parent::tearDown();
    }

    /** ملف إكسل صغير: أول سطر أسماء الأعمدة. null = خلية فاضية متل ملف الأمين */
    protected function makeXlsx(array $rows): string
    {
        $data = '';
        foreach ($rows as $r => $row) {
            $cells = '';
            foreach ($row as $c => $value) {
                $ref = chr(65 + $c).($r + 1);
                $cells .= match (true) {
                    $value === null => "<c r=\"{$ref}\" t=\"inlineStr\"></c>", // هيك بيجي بملف الأمين
                    is_string($value) => "<c r=\"{$ref}\" t=\"inlineStr\"><is><t>{$value}</t></is></c>",
                    default => "<c r=\"{$ref}\"><v>{$value}</v></c>",
                };
            }
            $data .= '<row r="'.($r + 1)."\">{$cells}</row>";
        }

        $this->xlsxFiles[] = $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml', "<workbook xmlns=\"{$main}\" xmlns:r=\"{$rel}\"><sheets><sheet name=\"products\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>");
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', "<worksheet xmlns=\"{$main}\"><sheetData>{$data}</sheetData></worksheet>");
        $zip->close();

        return $path;
    }
}
