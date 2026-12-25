<?php

namespace Tests\Feature;

use App\Models\Archive;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Архивын хүснэгтэд мөр нэмэх — гарчиггүйгээр мөр үүсэхгүй.
 */
class ArchiveBlankRowTest extends TestCase
{
    use RefreshDatabase;

    public function test_гарчиггүй_хоосон_мөр_үүсэхгүй(): void
    {
        $user = User::factory()->create();
        $this->grantModule($user, 'archives', 'manage');

        $this->actingAs($user)
            ->from(route('archives.index'))
            ->post(route('modules.store', 'archives'), ['blank' => true, 'scope' => 'tur'])
            ->assertSessionHasErrors('title');

        $this->assertSame(0, Archive::query()->count());
    }

    public function test_гарчигтай_бол_мөр_нэмэгдэнэ(): void
    {
        $user = User::factory()->create();
        $this->grantModule($user, 'archives', 'manage');

        $this->actingAs($user)
            ->from(route('archives.index'))
            ->post(route('modules.store', 'archives'), [
                'scope' => 'tur',
                'title' => 'Захирамжийн төсөл',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $row = Archive::query()->latest('id')->first();

        $this->assertNotNull($row);
        $this->assertSame('tur', $row->scope);
        $this->assertSame('Захирамжийн төсөл', $row->title);
    }

    public function test_хуудас_нь_хоосон_мөрийн_товчийг_санал_болгохгүй(): void
    {
        $user = User::factory()->create();
        $this->grantModule($user, 'archives', 'manage');

        $this->actingAs($user)
            ->get(route('archives.index', ['scope' => 'tur']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('canAddBlankRow', false));
    }

    public function test_мөр_бүр_өөрийн_засах_товчтой(): void
    {
        $page = file_get_contents(resource_path('js/Pages/Modules/ResourceIndex.vue'));

        // Засах нүд нь мөрөөсөө хамаарна — бүх хүснэгт нэг дор нээгдэхгүй.
        $this->assertStringContainsString('const rowEditing = (row) =>', $page);
        $this->assertStringContainsString('isInlineCell(row, col.key)', $page);
        $this->assertStringContainsString('@click="toggleRowEdit(row)"', $page);
        $this->assertStringNotContainsString('canEditInline', $page);
        // Бүх мөрийг нэг дор нээдэг горим байхгүй.
        $this->assertStringNotContainsString('editMode', $page);
    }
}
