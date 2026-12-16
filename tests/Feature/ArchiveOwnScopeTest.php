<?php

namespace Tests\Feature;

use App\Models\Archive;
use App\Models\User;
use App\Support\ModuleAccess;
use App\Support\ModuleOwnScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArchiveOwnScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_archive_offers_the_three_scoped_levels(): void
    {
        $module = ModuleAccess::find('archives');

        $this->assertSame('created_by', $module['own_scope']);
        $this->assertSame(['view_own', 'edit_own', 'manage_own'], $module['own_levels']);
    }

    public function test_scoped_user_sees_only_their_own_archive_rows(): void
    {
        $mine = User::factory()->create(['is_admin' => false]);
        $this->grantModule($mine, 'archives', 'manage_own');
        $other = User::factory()->create();

        $a = Archive::create(['title' => 'Минийх', 'created_by' => $mine->id]);
        $b = Archive::create(['title' => 'Бусдынх', 'created_by' => $other->id]);

        $rows = ModuleOwnScope::apply(Archive::query(), $mine, 'archives')->pluck('title')->all();

        $this->assertSame(['Минийх'], $rows);
        $this->assertTrue(ModuleOwnScope::allows($mine, 'archives', $a));
        $this->assertFalse(ModuleOwnScope::allows($mine, 'archives', $b));
    }

    public function test_full_level_still_sees_every_row(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        $this->grantModule($user, 'archives', 'manage');

        Archive::create(['title' => 'Нэг', 'created_by' => $user->id]);
        Archive::create(['title' => 'Хоёр', 'created_by' => User::factory()->create()->id]);

        $this->assertCount(2, ModuleOwnScope::apply(Archive::query(), $user, 'archives')->get());
    }
}
