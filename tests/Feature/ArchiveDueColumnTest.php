<?php

namespace Tests\Feature;

use App\Models\Archive;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * ХХНЖ-ийн «Архивлах хугацаа» багана.
 */
class ArchiveDueColumnTest extends TestCase
{
    use RefreshDatabase;

    public function test_багана_хүснэгтэд_гарна(): void
    {
        $user = User::factory()->create();
        $this->grantModule($user, 'archives', 'manage');

        Archive::create([
            'scope' => 'hhnj',
            'title' => 'Төсвийн төсөл',
            'archive_due' => '2027 он',
        ]);

        $this->actingAs($user)
            ->get(route('archives.index', ['scope' => 'hhnj']))
            ->assertOk()
            ->assertInertia(function (AssertableInertia $page) {
                $props = $page->toArray()['props'];

                $this->assertContains('archive_due', collect($props['columns'])->pluck('key')->all());
                $this->assertSame('2027 он', $props['rows'][0]['archive_due']);
            });
    }

    public function test_нүднээс_шууд_засагдана(): void
    {
        $user = User::factory()->create();
        $this->grantModule($user, 'archives', 'manage');

        $row = Archive::create(['scope' => 'hhnj', 'title' => 'Төсвийн төсөл']);

        $this->actingAs($user)
            ->from(route('archives.index'))
            ->post(route('modules.field', ['module' => 'archives', 'id' => $row->id]), [
                'field' => 'archive_due',
                'value' => '2028.01.15',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('2028.01.15', $row->fresh()->archive_due);
    }

    public function test_хамааралтай_эрхээр_бусдынх_засагдахгүй(): void
    {
        $user = User::factory()->create(['name' => 'Н.Түмэннаст']);
        $this->grantModule($user, 'archives', 'manage_own');

        $other = Archive::create([
            'scope' => 'hhnj',
            'title' => 'Бусдын хэрэг',
            'responsible_name' => 'Б.Одгэрэл',
        ]);

        $this->actingAs($user)
            ->from(route('archives.index'))
            ->post(route('modules.field', ['module' => 'archives', 'id' => $other->id]), [
                'field' => 'archive_due',
                'value' => '2028 он',
            ])
            ->assertForbidden();

        $this->assertNull($other->fresh()->archive_due);
    }
}
