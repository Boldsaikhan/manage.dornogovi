<?php

namespace Tests\Feature;

use App\Console\Commands\FillReceivedAwards;
use App\Models\Award;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;
use ZipArchive;

/**
 * Шагнал гардуулах жагсаалтаас «Авсан шагнал»-ыг бөглөх.
 *
 * Жагсаалтад байгаа ч системд бүртгэлгүй хүнийг нэмэхгүй.
 */
class FillReceivedAwardsTest extends TestCase
{
    use RefreshDatabase;

    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = storage_path('framework/testing/award-lists');

        if (! is_dir($this->dir)) {
            mkdir($this->dir, 0777, true);
        }

        $cell = static fn (string $text) => '<w:tc><w:p><w:r><w:t>'.$text.'</w:t></w:r></w:p></w:tc>';
        $row = static fn (array $cells) => '<w:tr>'.implode('', array_map($cell, $cells)).'</w:tr>';

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:tbl>'
            .$row(['№', 'Овог, нэр', 'Регистрийн дугаар', 'Авах шагнал'])
            .$row(['', 'АЙРАГ СУМ', '', ''])
            .$row(['1', 'Жишээ Нэгдүгээр', 'АА90010111', 'АГО'])
            .$row(['2', 'Жишээ Хоёрдугаар', 'АА90010122', 'ХХМ'])
            .$row(['3', 'Бүртгэлгүй Хүн', 'АА90010199', 'АГО'])
            .'</w:tbl></w:body></w:document>';

        $zip = new ZipArchive;
        $zip->open($this->dir.'/list.docx', ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', $xml);
        $zip->close();
    }

    protected function tearDown(): void
    {
        @unlink($this->dir.'/list.docx');
        @rmdir($this->dir);

        parent::tearDown();
    }

    private function award(array $attributes = []): Award
    {
        return Award::create(array_merge([
            'category' => 'state_high',
            'year' => 2026,
            'surname' => 'Жишээ',
            'given_name' => 'Нэгдүгээр',
            'register_no' => 'АА90010111',
        ], $attributes));
    }

    private function fill(array $options = []): void
    {
        Artisan::call(FillReceivedAwards::class, ['--dir' => $this->dir] + $options);
    }

    public function test_a_registered_person_gets_the_award_filled_in(): void
    {
        $award = $this->award();

        $this->fill(['--write' => true]);

        $this->assertSame('Алтан гадас одон', $award->fresh()->received_award);
    }

    public function test_nobody_new_is_added(): void
    {
        $this->award();

        $this->fill(['--write' => true]);

        // Жагсаалтад гурван хүн байсан ч бүртгэлтэй нь ганц.
        $this->assertSame(1, Award::query()->count());
    }

    public function test_without_write_nothing_changes(): void
    {
        $award = $this->award();

        $this->fill();

        $this->assertNull($award->fresh()->received_award);
    }

    public function test_an_award_already_filled_in_is_left_alone(): void
    {
        $award = $this->award(['received_award' => 'Хөдөлмөрийн хүндэт медаль']);

        $this->fill(['--write' => true]);

        $this->assertSame('Хөдөлмөрийн хүндэт медаль', $award->fresh()->received_award);
    }

    public function test_force_overwrites_what_is_there(): void
    {
        $award = $this->award(['received_award' => 'Хөдөлмөрийн хүндэт медаль']);

        $this->fill(['--write' => true, '--force' => true]);

        $this->assertSame('Алтан гадас одон', $award->fresh()->received_award);
    }

    public function test_a_person_from_another_tab_is_not_touched(): void
    {
        $award = $this->award(['category' => 'governor_honor']);

        $this->fill(['--write' => true]);

        $this->assertNull($award->fresh()->received_award);
    }
}
