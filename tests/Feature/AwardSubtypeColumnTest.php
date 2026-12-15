<?php

namespace Tests\Feature;

use App\Http\Controllers\AwardController;
use App\Models\Award;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\TestCase;

/**
 * «Төрөл» багана — мөр бүрд өргөмжлөл/жуухыг сонгоно.
 */
class AwardSubtypeColumnTest extends TestCase
{
    use RefreshDatabase;

    private function columns(string $tab): array
    {
        $method = new ReflectionMethod(AwardController::class, 'columnsFor');
        $method->setAccessible(true);

        return $method->invoke(app(AwardController::class), $tab);
    }

    private function award(array $attributes = []): Award
    {
        return Award::create(array_merge([
            'category' => 'governor_honor',
            'subtype' => 'orgomjol',
            'year' => 2026,
            'surname' => 'Жишээ',
            'given_name' => 'Нэгдүгээр',
        ], $attributes));
    }

    public function test_the_column_sits_between_the_number_and_the_surname(): void
    {
        $keys = array_column($this->columns('governor_honor'), 'key');

        $this->assertSame(['no', 'subtype_label', 'surname'], array_slice($keys, 0, 3));
    }

    public function test_the_state_high_tab_has_no_such_column(): void
    {
        $keys = array_column($this->columns('state_high'), 'key');

        $this->assertNotContains('subtype_label', $keys);
    }

    public function test_a_row_can_be_switched_to_the_other_type(): void
    {
        $award = $this->award();
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->patch(route('awards.update', $award), ['subtype' => 'juukh'])
            ->assertRedirect();

        $this->assertSame('juukh', $award->fresh()->subtype);
    }

    public function test_a_type_from_another_tab_is_refused(): void
    {
        $award = $this->award();
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->patch(route('awards.update', $award), ['subtype' => 'team'])
            ->assertSessionHasErrors('subtype');

        $this->assertSame('orgomjol', $award->fresh()->subtype);
    }

    public function test_the_column_can_be_searched_by_name(): void
    {
        $this->award(['given_name' => 'Нэгдүгээр', 'subtype' => 'orgomjol']);
        $this->award(['given_name' => 'Хоёрдугаар', 'subtype' => 'juukh']);

        $admin = User::factory()->create(['is_admin' => true]);
        $response = $this->actingAs($admin)->get(route('awards.index', [
            'tab' => 'governor_honor',
            'year' => 'all',
            'f' => ['subtype_label' => 'Жуух'],
        ]))->assertOk();

        $rows = $response->viewData('page')['props']['rows'];

        $this->assertCount(1, $rows);
        $this->assertSame('Хоёрдугаар', $rows[0]['given_name']);
    }
}
