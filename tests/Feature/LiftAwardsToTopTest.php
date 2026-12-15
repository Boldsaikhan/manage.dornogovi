<?php

namespace Tests\Feature;

use App\Console\Commands\LiftAwardsToTop;
use App\Models\Award;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Эхний мөрүүдийг «сүүлд бүртгэгдсэн» болгон дээш гаргах.
 */
class LiftAwardsToTopTest extends TestCase
{
    use RefreshDatabase;

    private function award(string $given): Award
    {
        return Award::create([
            'category' => 'governor_honor',
            'subtype' => 'orgomjol',
            'year' => 2026,
            'surname' => 'Жишээ',
            'given_name' => $given,
        ]);
    }

    /** @return list<string> Дээрээс доош — хүснэгтэд харагдах дараалал. */
    private function listed(): array
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $response = $this->actingAs($admin)->get(route('awards.index', [
            'tab' => 'governor_honor',
            'subtype' => 'orgomjol',
            'year' => 2026,
        ]))->assertOk();

        return array_column($response->viewData('page')['props']['rows'], 'given_name');
    }

    private function lift(int $count, array $options = []): void
    {
        Artisan::call(LiftAwardsToTop::class, array_merge([
            '--category' => 'governor_honor',
            '--subtype' => 'orgomjol',
            '--year' => 2026,
            '--count' => $count,
        ], $options));
    }

    public function test_the_newest_row_is_on_top_to_begin_with(): void
    {
        $this->award('Нэг');
        $this->award('Хоёр');
        $this->award('Гурав');

        $this->assertSame(['Гурав', 'Хоёр', 'Нэг'], $this->listed());
    }

    public function test_the_first_rows_move_to_the_top(): void
    {
        $this->award('Нэг');
        $this->award('Хоёр');
        $this->award('Гурав');

        // Д/д 1 бол «Нэг», 2 бол «Хоёр».
        $this->lift(2, ['--write' => true]);

        $this->assertSame(['Хоёр', 'Нэг', 'Гурав'], $this->listed());
    }

    public function test_the_data_itself_is_untouched(): void
    {
        $award = $this->award('Нэг');
        $this->award('Хоёр');

        $this->lift(1, ['--write' => true]);

        $award->refresh();
        $this->assertSame('Жишээ', $award->surname);
        $this->assertSame('Нэг', $award->given_name);
        $this->assertSame(2026, (int) $award->year);
    }

    public function test_without_write_the_order_stays(): void
    {
        $this->award('Нэг');
        $this->award('Хоёр');

        $this->lift(1);

        $this->assertSame(['Хоёр', 'Нэг'], $this->listed());
    }

    public function test_another_type_is_not_moved(): void
    {
        $this->award('Нэг');
        $juukh = Award::create([
            'category' => 'governor_honor',
            'subtype' => 'juukh',
            'year' => 2026,
            'surname' => 'Жишээ',
            'given_name' => 'Жуух',
        ]);

        $this->lift(1, ['--write' => true]);

        $this->assertNull($juukh->fresh()->sort_order);
    }
}
