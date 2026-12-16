<?php

namespace Tests\Feature;

use App\Models\Decree;
use App\Models\User;
use App\Models\UserModulePermission;
use App\Support\QuickJump;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Толгой самбарын хайлт — эрхийн түвшинд хязгаарлагдах ёстой.
 */
class QuickJumpTest extends TestCase
{
    use RefreshDatabase;

    private function plainUser(): User
    {
        return User::factory()->create([
            'is_admin' => false,
            'is_specialist' => false,
            'is_department_head' => false,
        ]);
    }

    private function grant(User $user, string $module, string $level = 'view'): void
    {
        UserModulePermission::create([
            'user_id' => $user->id,
            'module_key' => $module,
            'level' => $level,
        ]);
    }

    private function makeDecree(string $title): Decree
    {
        return Decree::query()->create([
            'kind' => 'zasag_darga',
            'title' => $title,
            'number' => 'А/777',
            'signed_on' => '2026-02-02',
        ]);
    }

    public function test_a_short_query_returns_nothing(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->assertSame([], QuickJump::search($admin, 'а'));
        $this->assertSame([], QuickJump::search($admin, ''));
    }

    public function test_a_guest_gets_nothing(): void
    {
        $this->assertSame([], QuickJump::search(null, 'захирамж'));
    }

    public function test_it_finds_a_menu_by_name(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $labels = array_column(QuickJump::search($admin, 'Захирамж'), 'label');

        $this->assertContains('Захирамж, тушаал', $labels);
    }

    public function test_it_finds_a_record(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->makeDecree('Ойн сан хамгаалах тухай');

        $hits = collect(QuickJump::search($admin, 'Ойн сан'))
            ->where('type', 'row')
            ->values();

        $this->assertNotEmpty($hits, 'Бүртгэлийн мөр олдох ёстой.');
        $this->assertStringContainsString('Ойн сан', $hits[0]['label']);
        $this->assertStringContainsString('q=', $hits[0]['href'], 'Хайсан үг хаягаар дамжих ёстой.');
        $this->assertStringContainsString('row=', $hits[0]['href'], 'Мөрийн дугаар дамжих ёстой.');
    }

    public function test_a_user_without_access_sees_neither_the_menu_nor_its_rows(): void
    {
        $user = $this->plainUser();
        $this->makeDecree('Ойн сан хамгаалах тухай');

        $hits = QuickJump::search($user, 'Ойн сан');
        $this->assertSame([], $hits, 'Эрхгүй хүнд бүртгэл харагдах ёсгүй.');

        $menus = array_column(QuickJump::search($user, 'Захирамж'), 'label');
        $this->assertNotContains('Захирамж, тушаал', $menus, 'Эрхгүй цэс нэрээрээ ч гарах ёсгүй.');
    }

    public function test_access_to_one_module_does_not_open_another(): void
    {
        $user = $this->plainUser();
        $this->grant($user, 'decrees');
        $this->makeDecree('Ойн сан хамгаалах тухай');

        $modules = array_unique(array_column(QuickJump::search($user, 'Ойн сан'), 'module'));

        $this->assertSame(['decrees'], array_values($modules));
    }

    public function test_the_endpoint_answers_with_the_same_limits(): void
    {
        $user = $this->plainUser();
        $this->grant($user, 'decrees');
        $this->makeDecree('Ойн сан хамгаалах тухай');

        $payload = $this->actingAs($user)
            ->getJson('/ai/jump?q='.urlencode('Ойн сан'))
            ->assertOk()
            ->json();

        $this->assertSame('Ойн сан', $payload['query']);
        $this->assertNotEmpty($payload['hits']);

        foreach ($payload['hits'] as $hit) {
            $this->assertSame('decrees', $hit['module']);
        }
    }

    public function test_a_guest_cannot_reach_the_endpoint(): void
    {
        $this->getJson('/ai/jump?q=захирамж')->assertUnauthorized();
    }

    public function test_it_never_returns_more_than_the_limit(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        for ($i = 0; $i < 30; $i++) {
            $this->makeDecree("Ойн сан хамгаалах тухай {$i}");
        }

        $this->assertLessThanOrEqual(QuickJump::LIMIT, count(QuickJump::search($admin, 'Ойн сан')));
    }
}
