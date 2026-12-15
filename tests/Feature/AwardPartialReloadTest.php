<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Хайлт, хуудас солиход зөвхөн мөрүүдийг дахин татна.
 *
 * Багана, онууд, шагналын нэрс, табын тоо өөрчлөгдөхгүй тул сервер
 * тэднийг огт бодохгүй — хариу хөнгөн болно.
 */
class AwardPartialReloadTest extends TestCase
{
    use RefreshDatabase;

    private function award(string $given): Award
    {
        return Award::create([
            'category' => 'state_high',
            'year' => 2026,
            'surname' => 'Жишээ',
            'given_name' => $given,
        ]);
    }

    public function test_a_partial_visit_returns_only_what_it_asked_for(): void
    {
        $this->award('Нэг');
        $admin = User::factory()->create(['is_admin' => true]);

        $response = $this->actingAs($admin)->get(
            route('awards.index', ['tab' => 'state_high']),
            [
                'X-Inertia' => 'true',
                // Хувилбар зөрвөл сервер 409 буцааж, бүтнээр нь дахин ачаалуулдаг.
                'X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)
                    ->version(request()) ?? '',
                'X-Inertia-Partial-Component' => 'Modules/Awards',
                'X-Inertia-Partial-Data' => 'rows,totalMatched,page,perPage,filters',
            ],
        )->assertOk();

        $props = $response->json('props');

        $this->assertArrayHasKey('rows', $props);
        $this->assertArrayHasKey('totalMatched', $props);

        // Хүнд талбарууд огт ирэхгүй.
        foreach (['columns', 'years', 'tabs', 'awardTypes', 'supportingOrgs', 'awardTypeRows'] as $heavy) {
            $this->assertArrayNotHasKey($heavy, $props, $heavy);
        }
    }

    public function test_a_full_visit_still_carries_everything(): void
    {
        $this->award('Нэг');
        $admin = User::factory()->create(['is_admin' => true]);

        $props = $this->actingAs($admin)
            ->get(route('awards.index', ['tab' => 'state_high']))
            ->assertOk()
            ->viewData('page')['props'];

        foreach (['columns', 'years', 'tabs', 'awardTypes', 'supportingOrgs', 'rows'] as $key) {
            $this->assertArrayHasKey($key, $props, $key);
        }
    }

    public function test_the_page_asks_only_for_rows_when_filtering(): void
    {
        $page = file_get_contents(resource_path('js/Pages/Modules/Awards.vue'));

        $this->assertStringContainsString(
            "const ROW_PROPS = ['rows', 'totalMatched', 'page', 'perPage', 'filters'];",
            $page,
        );
        $this->assertSame(2, substr_count($page, 'only: ROW_PROPS,'));
    }
}
