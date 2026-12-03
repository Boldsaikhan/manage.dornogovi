<?php

namespace Tests\Feature;

use App\Support\XlsxTableReader;
use Tests\TestCase;
use ZipArchive;

/**
 * Нэгтгэсэн нүдний утга бүх мөрөнд хүрнэ.
 *
 * Шагналын бүртгэлд «Захирамжийн огноо, дугаар» багана олон арван
 * мөрийг хамарч нэгтгэгддэг тул энэ байхгүй бол зөвхөн эхний мөр нь
 * дугаартай орж ирдэг байв.
 */
class XlsxMergedCellTest extends TestCase
{
    private function sheet(string $path): void
    {
        $rows = [
            // A      B            C
            ['Д/д', 'Овог', 'Захирамжийн дугаар'],
            ['1', 'Буудай', 'А/137'],
            ['2', 'Цэрэн', ''],
            ['3', 'Далгэрсайхан', ''],
        ];

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';

        foreach ($rows as $index => $row) {
            $number = $index + 1;
            $xml .= '<row r="'.$number.'">';

            foreach ($row as $column => $value) {
                if ($value === '') {
                    continue;
                }

                $letter = chr(ord('A') + $column);
                $xml .= '<c r="'.$letter.$number.'" t="inlineStr"><is><t>'
                    .htmlspecialchars($value, ENT_XML1).'</t></is></c>';
            }

            $xml .= '</row>';
        }

        // C2:C4 — нэгтгэсэн муж.
        $xml .= '</sheetData><mergeCells count="1"><mergeCell ref="C2:C4"/></mergeCells></worksheet>';

        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('xl/worksheets/sheet1.xml', $xml);
        $zip->close();
    }

    public function test_a_sheet_can_be_chosen_by_name(): void
    {
        $path = storage_path('framework/testing/two-sheets.xlsx');

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }

        $page = fn (string $title) => '<?xml version="1.0" encoding="UTF-8"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="A1" t="inlineStr"><is><t>'.$title.'</t></is></c></row>'
            .'</sheetData></worksheet>';

        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml',
            '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheets>'
            .'<sheet name="Өргөмжлөл" sheetId="1"/><sheet name="Жуух бичиг" sheetId="2"/>'
            .'</sheets></workbook>');
        $zip->addFromString('xl/worksheets/sheet1.xml', $page('ӨРГӨМЖЛӨЛ'));
        $zip->addFromString('xl/worksheets/sheet2.xml', $page('ЖУУХ БИЧИГ'));
        $zip->close();

        $reader = app(XlsxTableReader::class);

        // Нэр өгөхгүй бол эхний хуудас.
        $this->assertSame('ӨРГӨМЖЛӨЛ', $reader->rows($path)[0][0]);
        // «Жуух» → «Жуух бичиг» хуудастай таарна.
        $this->assertSame('ЖУУХ БИЧИГ', $reader->rows($path, 'Жуух')[0][0]);
        // Байхгүй нэр өгвөл эхний хуудас руу буцна.
        $this->assertSame('ӨРГӨМЖЛӨЛ', $reader->rows($path, 'Тэргүүний')[0][0]);

        @unlink($path);
    }

    public function test_a_merged_value_reaches_every_row_it_covers(): void
    {
        $path = storage_path('framework/testing/merged-cells.xlsx');

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }

        $this->sheet($path);

        $rows = app(XlsxTableReader::class)->rows($path);

        @unlink($path);

        $this->assertSame(['1', 'Буудай', 'А/137'], $rows[1]);
        $this->assertSame(['2', 'Цэрэн', 'А/137'], $rows[2]);
        $this->assertSame(['3', 'Далгэрсайхан', 'А/137'], $rows[3]);
        $this->assertSame('Захирамжийн дугаар', $rows[0][2]);
    }
}
