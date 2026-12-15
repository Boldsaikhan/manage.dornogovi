<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Огнооны багануудыг жилээр нь сонгож хайна.
 */
class AwardDateYearFilterTest extends TestCase
{
    use RefreshDatabase;

    private function award(array $attributes = []): Award
    {
        return Award::create(array_merge([
            'category' => 'state_high',
            'year' => 2024,
            'surname' => 'Жишээ',
        ], $attributes));
    }

    private function columns(): array
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $response = $this->actingAs($admin)
            ->get(route('awards.index', ['tab' => 'state_high', 'year' => 'all']))
            ->assertOk();

        return collect($response->viewData('page')['props']['columns'])->keyBy('key')->all();
    }

    public function test_each_date_column_offers_the_years_in_the_data(): void
    {
        $this->award(['award_date' => '2024-12-12', 'forwarded_on' => '2020-02-18']);
        $this->award(['award_date' => '2019-05-01']);

        $columns = $this->columns();

        $this->assertSame(['2024', '2019'], $columns['award_date_display']['filter_options']);
        $this->assertSame(['2020'], $columns['forwarded_on_display']['filter_options']);
    }

    public function test_a_column_with_no_dates_has_no_list(): void
    {
        $this->award();

        $this->assertArrayNotHasKey('filter_options', $this->columns()['award_date_display']);
    }

    public function test_picking_a_year_filters_the_rows(): void
    {
        $this->award(['given_name' => 'Хуучин', 'award_date' => '2019-05-01']);
        $this->award(['given_name' => 'Шинэ', 'award_date' => '2024-12-12']);

        $admin = User::factory()->create(['is_admin' => true]);
        $response = $this->actingAs($admin)->get(route('awards.index', [
            'tab' => 'state_high',
            'year' => 'all',
            'f' => ['award_date_display' => '2024'],
        ]))->assertOk();

        $rows = $response->viewData('page')['props']['rows'];

        $this->assertCount(1, $rows);
        $this->assertSame('Шинэ', $rows[0]['given_name']);
    }
}
