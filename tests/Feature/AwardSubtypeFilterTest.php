<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** «Төрөл» баганаас сонгож шүүхэд тухайн төрлийн мөрүүд гарч ирнэ. */
class AwardSubtypeFilterTest extends TestCase
{
    use RefreshDatabase;

    private function makeRows(): void
    {
        Award::create(['category' => 'governor_honor', 'subtype' => 'juukh', 'year' => 2026, 'surname' => 'Б', 'given_name' => 'Жуухтан']);
        Award::create(['category' => 'governor_honor', 'subtype' => 'orgomjol', 'year' => 2026, 'surname' => 'Д', 'given_name' => 'Өргөмжтөн']);
    }

    private function names(string $needle, string $year = 'all'): array
    {
        $response = $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get(route('awards.index', [
                'tab' => 'governor_honor',
                'year' => $year,
                'f' => ['subtype_label' => $needle],
            ]));

        $response->assertOk();

        return collect($response->viewData('page')['props']['rows'])->pluck('given_name')->all();
    }

    public function test_selecting_juukh_returns_only_juukh_rows(): void
    {
        $this->makeRows();

        $this->assertSame(['Жуухтан'], $this->names('Жуух'));
    }

    public function test_selecting_orgomjol_returns_only_orgomjol_rows(): void
    {
        $this->makeRows();

        $this->assertSame(['Өргөмжтөн'], $this->names('Өргөмжлөл'));
    }

    /** Нэг он сонгосон хаягаар орсон ч сервер нь шүүж өгнө. */
    public function test_the_filter_also_works_within_one_year(): void
    {
        $this->makeRows();

        $this->assertSame(['Жуухтан'], $this->names('Жуух', '2026'));
    }

    /** Шүүлт нь зөвхөн тухайн хуудасны мөрөөс биш, бүх оноос хайна. */
    public function test_the_filter_searches_every_page(): void
    {

        foreach (range(1, 120) as $i) {
            Award::create([
                'category' => 'governor_honor',
                'subtype' => 'orgomjol',
                'year' => 2025,
                'surname' => 'О',
                'given_name' => 'Өргөмж'.$i,
            ]);
        }

        Award::create(['category' => 'governor_honor', 'subtype' => 'juukh', 'year' => 2024, 'surname' => 'Ж', 'given_name' => 'Ганц']);

        $this->assertSame(['Ганц'], $this->names('Жуух'));
    }
}
