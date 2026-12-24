<?php

namespace Tests\Feature;

use App\Models\Archive;
use App\Models\PhoneDirectoryEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Архивын «хамааралтай» эрх — хариуцагчийн нэрээр нь холбоно.
 */
class ArchiveOwnScopeTest extends TestCase
{
    use RefreshDatabase;

    private function viewer(): User
    {
        $user = User::factory()->create(['name' => 'Н.Түмэннаст']);

        PhoneDirectoryEntry::create([
            'org_name' => 'Аймгийн Засаг даргын Тамгын газар',
            'person_name' => 'Н.Түмэннаст',
            'position' => 'Ерөнхий нягтлан бодогч',
        ]);

        $this->grantModule($user, 'archives', 'view_own');

        return $user;
    }

    /** @return list<string> */
    private function titles(User $user): array
    {
        $titles = [];

        $this->actingAs($user)
            ->get(route('archives.index', ['scope' => 'hhnj']))
            ->assertOk()
            ->assertInertia(function (AssertableInertia $page) use (&$titles) {
                $titles = collect($page->toArray()['props']['rows'])->pluck('title')->all();
            });

        return $titles;
    }

    public function test_хариуцах_хадгаламжийн_нэгж_харагдана(): void
    {
        Archive::create(['scope' => 'hhnj', 'title' => 'Өөрийн хэрэг', 'responsible_name' => 'Н.Түмэннаст']);
        Archive::create(['scope' => 'hhnj', 'title' => 'Бусдын хэрэг', 'responsible_name' => 'Б.Одгэрэл']);

        $this->assertSame(['Өөрийн хэрэг'], $this->titles($this->viewer()));
    }

    public function test_хоёр_хүний_нэр_бичигдсэн_мөр_хоёуланд_нь_харагдана(): void
    {
        Archive::create([
            'scope' => 'hhnj',
            'title' => 'Хамтын хэрэг',
            'responsible_name' => 'Н.Түмэннаст, Б.Одгэрэл',
        ]);

        $this->assertSame(['Хамтын хэрэг'], $this->titles($this->viewer()));
    }

    public function test_өөрийн_нэмсэн_мөр_ч_харагдана(): void
    {
        $user = $this->viewer();

        Archive::create(['scope' => 'hhnj', 'title' => 'Өөрөө нэмсэн', 'created_by' => $user->id]);
        Archive::create(['scope' => 'hhnj', 'title' => 'Хариуцагчгүй']);

        $this->assertSame(['Өөрөө нэмсэн'], $this->titles($user));
    }

    public function test_бүгд_эрхтэй_хүнд_бүгд_харагдана(): void
    {
        Archive::create(['scope' => 'hhnj', 'title' => 'Нэг', 'responsible_name' => 'Б.Одгэрэл']);
        Archive::create(['scope' => 'hhnj', 'title' => 'Хоёр', 'responsible_name' => 'Н.Түмэннаст']);

        $user = User::factory()->create(['name' => 'Н.Түмэннаст']);
        $this->grantModule($user, 'archives', 'view');

        $this->assertSame(['Хоёр', 'Нэг'], $this->titles($user));
    }
}
