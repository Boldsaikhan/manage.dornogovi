<?php

namespace Tests\Feature;

use App\Models\Archive;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Архивын хүснэгтэд «+» товчоор хоосон мөр нэмэх.
 */
class ArchiveBlankRowTest extends TestCase
{
    use RefreshDatabase;

    public function test_хоосон_мөр_нэмэгдэнэ(): void
    {
        $user = User::factory()->create();
        $this->grantModule($user, 'archives', 'manage');

        $this->actingAs($user)
            ->from(route('archives.index'))
            ->post(route('modules.store', 'archives'), ['blank' => true, 'scope' => 'tur'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $row = Archive::query()->latest('id')->first();

        $this->assertNotNull($row);
        $this->assertSame('tur', $row->scope);
    }

    public function test_нэмсэн_мөрийн_дугаар_буцаж_ирнэ(): void
    {
        $user = User::factory()->create();
        $this->grantModule($user, 'archives', 'manage');

        $this->actingAs($user)
            ->from(route('archives.index'))
            ->post(route('modules.store', 'archives'), ['blank' => true, 'scope' => 'hhnj'])
            ->assertRedirect()
            ->assertSessionHas('new_row', fn ($id) => $id === Archive::query()->latest('id')->first()->id);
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
