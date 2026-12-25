<?php

namespace Tests\Feature;

use App\Models\Archive;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * «Он цагийн хязгаар» — эхлэх, дуусах огноо. «Хуудасны тоо» — зөвхөн тоо.
 */
class ArchivePeriodRangeTest extends TestCase
{
    use RefreshDatabase;

    private function manager(): User
    {
        $user = User::factory()->create();
        $this->grantModule($user, 'archives', 'manage');

        return $user;
    }

    public function test_багана_нь_огнооны_хязгаараар_засагдана(): void
    {
        Archive::create(['scope' => 'bainga', 'title' => 'Хэрэг']);

        $this->actingAs($this->manager())
            ->get(route('archives.index', ['scope' => 'bainga']))
            ->assertOk()
            ->assertInertia(function (AssertableInertia $page) {
                $inline = $page->toArray()['props']['inlineFields'];

                $this->assertTrue($inline['period']['period_range']);
                $this->assertSame('number', $inline['page_count']['type']);
            });
    }

    public function test_хоёр_огноог_нэг_мөрөөр_хадгална(): void
    {
        $row = Archive::create(['scope' => 'bainga', 'title' => 'Хэрэг']);

        $this->actingAs($this->manager())
            ->post(route('modules.field', ['module' => 'archives', 'id' => $row->id]), [
                'field' => 'period',
                'value' => '2024.01.05 — 2024.12.28',
                'scope' => 'bainga',
            ])
            ->assertRedirect();

        $this->assertSame('2024.01.05 — 2024.12.28', $row->refresh()->period);
    }

    public function test_хуудасны_тоонд_үсэг_оруулахгүй(): void
    {
        $row = Archive::create(['scope' => 'bainga', 'title' => 'Хэрэг', 'page_count' => 12]);

        $this->actingAs($this->manager())
            ->post(route('modules.field', ['module' => 'archives', 'id' => $row->id]), [
                'field' => 'page_count',
                'value' => 'арван хоёр',
                'scope' => 'bainga',
            ])
            ->assertSessionHasErrors('value');

        $this->assertSame(12, $row->refresh()->page_count);
    }

    public function test_хуудасны_тоонд_бутархай_оруулахгүй(): void
    {
        $row = Archive::create(['scope' => 'bainga', 'title' => 'Хэрэг', 'page_count' => 12]);

        $this->actingAs($this->manager())
            ->post(route('modules.field', ['module' => 'archives', 'id' => $row->id]), [
                'field' => 'page_count',
                'value' => '12.5',
                'scope' => 'bainga',
            ])
            ->assertSessionHasErrors('value');

        $this->assertSame(12, $row->refresh()->page_count);
    }

    public function test_хуудасны_тоо_бүхэл_байвал_хадгалагдана(): void
    {
        $row = Archive::create(['scope' => 'bainga', 'title' => 'Хэрэг']);

        $this->actingAs($this->manager())
            ->post(route('modules.field', ['module' => 'archives', 'id' => $row->id]), [
                'field' => 'page_count',
                'value' => '240',
                'scope' => 'bainga',
            ])
            ->assertRedirect();

        $this->assertSame(240, $row->refresh()->page_count);
    }
}
