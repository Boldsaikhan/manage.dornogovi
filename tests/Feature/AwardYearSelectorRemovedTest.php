<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Дээд талын оны сонголт хасагдсан — бүх он нэг дор, оноор нь
 * багананы хайлтаар шүүнэ.
 */
class AwardYearSelectorRemovedTest extends TestCase
{
    use RefreshDatabase;

    private function award(int $year, string $given): Award
    {
        return Award::create([
            'category' => 'state_high',
            'year' => $year,
            'surname' => 'Жишээ',
            'given_name' => $given,
        ]);
    }

    public function test_the_toolbar_has_no_year_picker(): void
    {
        $page = file_get_contents(resource_path('js/Pages/Modules/Awards.vue'));

        $this->assertStringNotContainsString('switchYear', $page);
        $this->assertStringNotContainsString('aria-label="Он сонгох"', $page);
    }

    public function test_every_year_shows_without_asking(): void
    {
        $this->award(2019, 'Хуучин');
        $this->award(2026, 'Шинэ');

        $admin = User::factory()->create(['is_admin' => true]);
        $response = $this->actingAs($admin)
            ->get(route('awards.index', ['tab' => 'state_high']))
            ->assertOk();

        $props = $response->viewData('page')['props'];

        $this->assertTrue($props['yearAll']);
        $this->assertSame(['Шинэ', 'Хуучин'], array_column($props['rows'], 'given_name'));
    }

    public function test_a_year_in_the_address_still_works(): void
    {
        $this->award(2019, 'Хуучин');
        $this->award(2026, 'Шинэ');

        $admin = User::factory()->create(['is_admin' => true]);
        $props = $this->actingAs($admin)
            ->get(route('awards.index', ['tab' => 'state_high', 'year' => 2019]))
            ->assertOk()
            ->viewData('page')['props'];

        $this->assertFalse($props['yearAll']);
        $this->assertSame(['Хуучин'], array_column($props['rows'], 'given_name'));
    }
}
