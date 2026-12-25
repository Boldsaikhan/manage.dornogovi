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
            'archive_due' => '2027-06-01',
        ]);

        $this->actingAs($user)
            ->get(route('archives.index', ['scope' => 'hhnj']))
            ->assertOk()
            ->assertInertia(function (AssertableInertia $page) {
                $props = $page->toArray()['props'];

                $column = collect($props['columns'])->firstWhere('key', 'archive_due');

                $this->assertNotNull($column);
                // Хуанлиар сонгодог багана.
                $this->assertTrue($column['date'] ?? false);
                $this->assertSame('date', $column['edit_type'] ?? null);
                $this->assertSame('2027-06-01', $props['rows'][0]['edit_values']['archive_due']);
                // Хүснэгтэд цаггүй, зөвхөн он сар өдөр харагдана.
                $this->assertSame('2027-06-01', $props['rows'][0]['archive_due']);
            });
    }

    public function test_огноо_биш_утгыг_хүлээж_авахгүй(): void
    {
        $user = User::factory()->create();
        $this->grantModule($user, 'archives', 'manage');

        $row = Archive::create(['scope' => 'hhnj', 'title' => 'Төсвийн төсөл']);

        $this->actingAs($user)
            ->from(route('archives.index'))
            ->post(route('modules.field', ['module' => 'archives', 'id' => $row->id]), [
                'field' => 'archive_due',
                'value' => 'хэзээ нэгэн цагт',
            ])
            ->assertSessionHasErrors('value');

        $this->assertNull($row->fresh()->archive_due);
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
                'value' => '2028-01-15',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('2028-01-15', $row->fresh()->archive_due?->format('Y-m-d'));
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
                'value' => '2028-01-15',
            ])
            ->assertForbidden();

        $this->assertNull($other->fresh()->archive_due);
    }
}
