<?php

namespace Tests\Feature;

use App\Models\Decree;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Захирамжийн «хамааралтай» эрх.
 *
 * Бүх түвшинд зөвхөн өөрийн оруулсан мөр — харах ч мөн адил.
 * Бүх захирамжийг үзүүлэхийг хүсвэл «Харах (бүгд)» гэж тохируулна.
 */
class DecreeOwnScopeTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $level): User
    {
        $user = User::factory()->create(['is_admin' => false]);

        $this->grantModule($user, 'decrees', $level);

        return $user->fresh();
    }

    private function decree(?int $createdBy): Decree
    {
        return Decree::create([
            'kind' => 'zahiramj_a',
            'document_number' => (string) random_int(1000, 9999),
            'title' => 'Туршилтын захирамж',
            'created_by' => $createdBy,
        ]);
    }

    private function assertRowCount(User $user, int $expected): void
    {
        $this->actingAs($user)
            ->get(route('decrees.index', ['tab' => 'zahiramj_a']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('rows', fn ($rows) => count($rows) === $expected));
    }

    public function test_view_own_only_shows_its_own_rows(): void
    {
        $staff = $this->staff('view_own');
        $other = User::factory()->create();

        $this->decree($staff->id);
        $this->decree($other->id);
        $this->decree(null);

        $this->assertRowCount($staff, 1);
    }

    public function test_plain_view_shows_the_whole_register(): void
    {
        $other = User::factory()->create();
        $this->decree($other->id);
        $this->decree(null);

        $this->assertRowCount($this->staff('view'), 2);
    }

    public function test_add_own_only_reaches_its_own_rows(): void
    {
        $staff = $this->staff('add_own');
        $other = User::factory()->create();

        $mine = $this->decree($staff->id);
        $theirs = $this->decree($other->id);

        $this->assertTrue(\App\Support\ModuleOwnScope::allows($staff, 'decrees', $mine));
        $this->assertFalse(\App\Support\ModuleOwnScope::allows($staff, 'decrees', $theirs));
    }

    public function test_a_closed_user_still_cannot_open_the_page(): void
    {
        $staff = User::factory()->create(['is_admin' => false]);

        $this->actingAs($staff)
            ->get(route('decrees.index'))
            ->assertForbidden();
    }
}
