<?php

namespace Tests\Feature;

use App\Support\TabularFileReader;
use Tests\TestCase;
use ZipArchive;

/**
 * Нэг Word файлд хоёр бүртгэл байвал гарчгаар нь ялгана.
 *
 * 2021 оны шагналын файлд «Жуух бичиг», «Өргөмжлөл» хоёр хүснэгт зэрэг
 * байдаг — төрлөө сонгоход тохирохыг нь л авах ёстой.
 */
class DocxSectionPickTest extends TestCase
{
    private string $path = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = storage_path('framework/testing/two-registers.docx');

        if (! is_dir(dirname($this->path))) {
            mkdir(dirname($this->path), 0777, true);
        }

        $cell = static fn (string $text) => '<w:tc><w:p><w:r><w:t>'.$text.'</w:t></w:r></w:p></w:tc>';
        $row = static fn (array $cells) => '<w:tr>'.implode('', array_map($cell, $cells)).'</w:tr>';

        $table = static fn (string $who) => '<w:tbl>'
            .$row(['Д/д', 'Овог нэр', 'Регистр'])
            .$row(['1', $who, 'АА90010111'])
            .'</w:tbl>';

        $para = static fn (string $text) => '<w:p><w:r><w:t>'.$text.'</w:t></w:r></w:p>';

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            // Журмын бичвэрт хоёр нэр хоёулаа дурдагдана — гарчиг нь хамгийн сүүлийнх.
            .$para('Жуух бичиг, Өргөмжлөлөөр шагнах журам')
            .$para('“Жуух Бичиг” /2021 он/')
            .$table('Жуухын хүн')
            .$para('“ӨРГӨМЖЛӨЛ”-ӨӨР шагнагдсан хүмүүсийн бүртгэл /2021 он/')
            .$table('Өргөмжлөлийн хүн')
            .'</w:body></w:document>';

        $zip = new ZipArchive;
        $zip->open($this->path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', $xml);
        $zip->close();
    }

    protected function tearDown(): void
    {
        @unlink($this->path);

        parent::tearDown();
    }

    private function rows(?string $wanted): array
    {
        return app(TabularFileReader::class)->rows($this->path, 'docx', $wanted);
    }

    public function test_each_register_is_picked_by_its_heading(): void
    {
        $this->assertSame('Жуухын хүн', $this->rows('Жуух')[1][1]);
        $this->assertSame('Өргөмжлөлийн хүн', $this->rows('Өргөмжлөл')[1][1]);
    }

    public function test_each_pick_returns_only_its_own_table(): void
    {
        // Толгой + нэг мөр.
        $this->assertCount(2, $this->rows('Жуух'));
        $this->assertCount(2, $this->rows('Өргөмжлөл'));
    }

    public function test_without_a_hint_every_table_comes_through(): void
    {
        $this->assertCount(4, $this->rows(null));
    }
}
