<?php

namespace Tests\Feature;

use App\Http\Controllers\AwardController;
use App\Models\Award;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\TestCase;

/**
 * «Тодорхойлсон» бүлэг — аймгийн зөвлөлийн огноо, тогтоолын дугаар.
 */
class AwardCertifiedColumnTest extends TestCase
{
    use RefreshDatabase;

    private function columns(string $tab = 'state_high'): array
    {
        $method = new ReflectionMethod(AwardController::class, 'columnsFor');
        $method->setAccessible(true);

        return collect($method->invoke(app(AwardController::class), $tab))->keyBy('key')->all();
    }

    public function test_the_group_sits_before_the_last_award(): void
    {
        $keys = array_keys($this->columns());
        $certified = array_search('certified_on_display', $keys, true);
        $lastAward = array_search('last_award', $keys, true);

        $this->assertNotFalse($certified);
        $this->assertSame('Тодорхойлсон', $this->columns()['certified_on_display']['group']);
        $this->assertLessThan($lastAward, $certified);
    }

    public function test_the_governor_tab_does_not_get_it(): void
    {
        $this->assertArrayNotHasKey('certified_on_display', $this->columns('governor_honor'));
    }

    public function test_the_values_are_saved_and_shown(): void
    {
        $award = Award::create([
            'category' => 'state_high',
            'year' => 2017,
            'surname' => 'Жишээ',
        ]);

        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->patch(route('awards.update', $award), [
            'certified_on' => '2017-01-14',
            'certificate_number' => '7',
        ])->assertRedirect();

        $award->refresh();
        $this->assertSame('2017-01-14', $award->certified_on->toDateString());
        $this->assertSame('7', $award->certificate_number);

        $row = $this->actingAs($admin)
            ->get(route('awards.index', ['tab' => 'state_high', 'year' => 'all']))
            ->assertOk()
            ->viewData('page')['props']['rows'][0];

        $this->assertSame('2017.01.14', $row['certified_on_display']);
        $this->assertSame('7', $row['certificate_number']);
    }

    public function test_the_date_column_offers_its_years(): void
    {
        Award::create([
            'category' => 'state_high',
            'year' => 2017,
            'surname' => 'Жишээ',
            'certified_on' => '2017-01-14',
        ]);

        $admin = User::factory()->create(['is_admin' => true]);
        $columns = collect($this->actingAs($admin)
            ->get(route('awards.index', ['tab' => 'state_high']))
            ->assertOk()
            ->viewData('page')['props']['columns'])->keyBy('key');

        $this->assertSame(['2017'], $columns['certified_on_display']['filter_options']);
    }
}
