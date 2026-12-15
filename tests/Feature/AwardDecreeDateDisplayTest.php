<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Захирамжийн огноо мэдэгдэхгүй бол ядаж оныг нь харуулна.
 *
 * Өдөр, сарыг зохиохгүй — өгөгдлийн санд юу ч бичигдэхгүй.
 */
class AwardDecreeDateDisplayTest extends TestCase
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

    private function row(int $year, string $subtype = 'orgomjol'): array
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $response = $this->actingAs($admin)->get(route('awards.index', [
            'tab' => 'governor_honor',
            'subtype' => $subtype,
            'year' => $year,
        ]))->assertOk();

        return $response->viewData('page')['props']['rows'][0];
    }

    public function test_a_row_without_a_decree_date_shows_its_year(): void
    {
        $this->award();

        $row = $this->row(2015);

        $this->assertSame('2015', $row['award_date_display']);
        // Өгөгдлийн санд огноо бичигдээгүй хэвээр.
        $this->assertNull(Award::query()->sole()->award_date);
        $this->assertNull($row['award_date']);
    }

    public function test_a_real_decree_date_is_shown_as_it_is(): void
    {
        $this->award(['award_date' => '2015-04-17']);

        $this->assertSame('2015.04.17', $this->row(2015)['award_date_display']);
    }

    public function test_the_state_high_tab_keeps_an_empty_cell(): void
    {
        $this->award(['category' => 'state_high', 'subtype' => null, 'year' => 2015]);

        $admin = User::factory()->create(['is_admin' => true]);
        $response = $this->actingAs($admin)->get(route('awards.index', [
            'tab' => 'state_high',
            'year' => 2015,
        ]))->assertOk();

        $this->assertNull($response->viewData('page')['props']['rows'][0]['award_date_display']);
    }
}
