<?php

namespace Tests\Feature;

use App\Support\ArchiveRegisterReader;
use Tests\TestCase;
use ZipArchive;

class ArchiveRegisterReaderTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/arhiv-test-'.uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $f) {
            unlink($f);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    /**
     * Нүднүүдийн массиваас жинхэнэ docx файл үүсгэнэ.
     *
     * @param  list<list<string>>  $rows
     */
    private function docx(string $name, array $rows): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:tbl>';

        foreach ($rows as $cells) {
            $xml .= '<w:tr>';
            foreach ($cells as $cell) {
                $xml .= '<w:tc><w:p><w:r><w:t>'.htmlspecialchars($cell, ENT_XML1).'</w:t></w:r></w:p></w:tc>';
            }
            $xml .= '</w:tr>';
        }

        $xml .= '</w:tbl></w:body></w:document>';

        $path = $this->dir.'/'.$name;
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', $xml);
        $zip->close();

        return $path;
    }

    public function test_it_reads_the_permanent_register(): void
    {
        $path = $this->docx('БАЙНГА 2025.docx', [
            ['д/д', 'Хадгаламжийн нэгжийн гарчиг', 'Он цагийн хязгаар', 'Хуудасны тоо', 'Тэмдэглэл'],
            ['1', '2', '3', '4', '5'],
            ['1.Төрийн захиргааны удирдлагын хэлтэс'],
            ['1', 'Захирамж', '2018.01.02 2018.01.31', '195', 'тэмдэглэл'],
        ]);

        $entries = ArchiveRegisterReader::read($path, 'bainga');

        $this->assertCount(1, $entries);
        $this->assertSame('Захирамж', $entries[0]['title']);
        $this->assertSame(195, $entries[0]['page_count']);
        $this->assertSame(2018, $entries[0]['year']);
        $this->assertSame('1.Төрийн захиргааны удирдлагын хэлтэс', $entries[0]['section']);
    }

    public function test_it_reads_the_case_list_with_both_retention_columns(): void
    {
        $path = $this->docx('ХХНЖ 2025.docx', [
            ['Д/д', 'Хэргийн индекс', 'Хэргийн агуулга', 'Цаас', 'Цахимаар', 'Хариуцагч', 'Тайлбар'],
            ['1', '2', '3', '4', '5', '6', '7'],
            ['1', '01/01', 'Албан даалгавар', 'ҮЖ№10а Байнга', 'ҮЖ№10а Байнга', 'Нутгийн удирдлага', ''],
        ]);

        $entries = ArchiveRegisterReader::read($path, 'hhnj');

        $this->assertCount(1, $entries);
        $this->assertSame('01/01', $entries[0]['index_code']);
        $this->assertSame('ҮЖ№10а Байнга', $entries[0]['retention_digital']);
        $this->assertSame('Нутгийн удирдлага', $entries[0]['responsible']);
    }

    public function test_it_keeps_the_retention_column_of_the_temporary_register(): void
    {
        $path = $this->docx('ТҮР 2025.docx', [
            ['д/д', 'Гарчиг', 'Он цагийн хязгаар', 'Хуудасны тоо', 'Жагсаалтын зүйл', 'Тэмдэглэл'],
            ['1', 'Явуулсан бичиг', '2018.01.02 2018.01.10', '256', 'ҮЖ№12 15 жил', ''],
        ]);

        $entries = ArchiveRegisterReader::read($path, 'tur');

        $this->assertSame('ҮЖ№12 15 жил', $entries[0]['retention']);
        $this->assertSame(256, $entries[0]['page_count']);
    }

    public function test_repeated_header_rows_are_skipped(): void
    {
        $path = $this->docx('БАЙНГА.docx', [
            ['д/д', 'Гарчиг', 'Он', 'Хуудас', 'Тэмдэглэл'],
            ['1', 'Нэг', '2020', '10', ''],
            ['д/д', 'Гарчиг', 'Он', 'Хуудас', 'Тэмдэглэл'],
            ['1', '2', '3', '4', '5'],
            ['2', 'Хоёр', '2021', '12', ''],
            ['', '', '', '', ''],
        ]);

        $titles = array_column(ArchiveRegisterReader::read($path, 'bainga'), 'title');

        $this->assertSame(['Нэг', 'Хоёр'], $titles);
    }

    public function test_rows_without_a_number_are_told_apart(): void
    {
        // Дуу-дүрсний маягтад д/д байдаггүй — бүх нүд нь ижил хоёр мөр
        // хоёулаа үлдэх ёстой.
        $path = $this->docx('БАЙНГА ав.docx', [
            ['', 'ЗДТГ-ын мэдээнүүд', 'DTV', '2022.08.20', '1', '', '', '', '', '', '', ''],
            ['', 'ЗДТГ-ын мэдээнүүд', 'DTV', '2022.08.20', '1', '', '', '', '', '', '', ''],
        ]);

        $entries = ArchiveRegisterReader::read($path, 'bainga');

        $this->assertCount(2, $entries);
        $this->assertSame(['1', '2'], array_column($entries, 'row_no'));
    }

    public function test_the_folder_scan_picks_the_section_from_the_file_name(): void
    {
        $this->docx('БАЙНГА 2025.docx', [['1', 'Нэг', '2020', '10', '']]);
        $this->docx('ТҮР 2025.docx', [['1', 'Хоёр', '2020', '10', 'ҮЖ№12', '']]);
        $this->docx('ХХНЖ 2025.docx', [['1', '01/01', 'Гурав', 'Байнга', 'Байнга', 'Хариуцагч', '']]);
        // Таних боломжгүй нэртэй файлыг алгасна.
        $this->docx('Бусад.docx', [['1', 'Дөрөв', '2020', '10', '']]);

        $entries = ArchiveRegisterReader::readDirectory($this->dir);

        $scopes = array_count_values(array_column($entries, 'scope'));
        ksort($scopes);
        $this->assertSame(['bainga' => 1, 'hhnj' => 1, 'tur' => 1], $scopes);
        $this->assertNotContains('Дөрөв', array_column($entries, 'title'));
    }
}
