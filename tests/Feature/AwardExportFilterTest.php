<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\User;
use App\Support\XlsxTableReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Татахдаа дэлгэцэнд харагдаж байгаа буюу хайлтаар шүүгдсэн
 * мөрүүдийг л авна.
 */
class AwardExportFilterTest extends TestCase
{
    use RefreshDatabase;

    private function award(array $attributes = []): Award
    {
        return Award::create(array_merge([
            'category' => 'governor_honor',
            'subtype' => 'orgomjol',
            'year' => 2015,
            'surname' => 'Жишээ',
            'given_name' => 'Нэгдүгээр',
        ], $attributes));
    }

    private function sheet(array $params): string
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $response = $this->actingAs($admin)
            ->get(route('awards.export', $params))
            ->assertOk();

        $path = storage_path('framework/testing/award-export.xlsx');

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }

        file_put_contents($path, $response->getContent());
        $flat = collect(app(XlsxTableReader::class)->rows($path))->flatten()->implode(' | ');
        @unlink($path);

        return $flat;
    }

    public function test_only_the_searched_rows_are_downloaded(): void
    {
        $this->award(['given_name' => 'Дулам']);
        $this->award(['given_name' => 'Болд']);

        $flat = $this->sheet([
            'tab' => 'governor_honor',
            'subtype' => 'orgomjol',
            'year' => 2015,
            'f' => ['given_name' => 'Дулам'],
        ]);

        $this->assertStringContainsString('Дулам', $flat);
        $this->assertStringNotContainsString('Болд', $flat);
    }

    public function test_without_a_search_everything_comes(): void
    {
        $this->award(['given_name' => 'Дулам']);
        $this->award(['given_name' => 'Болд']);

        $flat = $this->sheet([
            'tab' => 'governor_honor',
            'subtype' => 'orgomjol',
            'year' => 2015,
        ]);

        $this->assertStringContainsString('Дулам', $flat);
        $this->assertStringContainsString('Болд', $flat);
    }

    public function test_a_year_search_also_finds_rows_shown_by_fallback(): void
    {
        // Захирамжийн огноогүй — хүснэгтэд оноор нь харагддаг.
        $this->award(['given_name' => 'Дулам', 'award_date' => null]);
        $this->award(['given_name' => 'Болд', 'year' => 2016]);

        $flat = $this->sheet([
            'tab' => 'governor_honor',
            'subtype' => 'orgomjol',
            'year' => 'all',
            'f' => ['award_date_display' => '2015'],
        ]);

        $this->assertStringContainsString('Дулам', $flat);
        $this->assertStringNotContainsString('Болд', $flat);
    }
}
