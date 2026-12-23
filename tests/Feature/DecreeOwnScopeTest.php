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
 * «Хамааралтай» = өөрийн НЭР ДЭЭР бүртгэгдсэн захирамж, тушаал, бланк.
 * Бүртгэлийг хүний нөөцийн мэргэжилтэн оруулдаг тул «хэн оруулсан»
 * гэдгээр шүүвэл хэнд ч юу ч харагдахгүй болно.
 *
 * Бүгдийг үзүүлэхийг хүсвэл «Харах (бүгд)» гэж тохируулна.
 */
class DecreeOwnScopeTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $level): User
    {
        $user = User::factory()->create(['is_admin' => false, 'name' => 'Болд Болдсайхан']);

        $this->grantModule($user, 'decrees', $level);

        return $user->fresh();
    }

    private function decree(?string $personName): Decree
    {
        return Decree::create([
            'kind' => 'zahiramj_a',
            'document_number' => (string) random_int(1000, 9999),
            'title' => 'Туршилтын захирамж',
            'person_name' => $personName,
            'created_by' => User::factory()->create()->id,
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

    public function test_view_own_only_shows_rows_in_the_persons_name(): void
    {
        $staff = $this->staff('view_own');

        $this->decree('Б.Болдсайхан');
        $this->decree('Д.Баттуяа');
        $this->decree(null);

        $this->assertRowCount($staff, 1);
    }

    public function test_plain_view_shows_the_whole_register(): void
    {
        $this->decree('Д.Баттуяа');
        $this->decree(null);

        $this->assertRowCount($this->staff('view'), 2);
    }

    public function test_add_own_only_reaches_its_own_rows(): void
    {
        $staff = $this->staff('add_own');

        $mine = $this->decree('Б.Болдсайхан');
        $theirs = $this->decree('Д.Баттуяа');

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
