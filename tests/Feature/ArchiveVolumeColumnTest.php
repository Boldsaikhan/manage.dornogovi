<?php

namespace Tests\Feature;

use App\Models\Archive;
use App\Models\PhoneDirectoryEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Архивын «Боть» багана — зөвхөн тоон утга.
 */
class ArchiveVolumeColumnTest extends TestCase
{
    use RefreshDatabase;

    private function manager(): User
    {
        $user = User::factory()->create(['name' => 'Б.Одгэрэл']);
        $this->grantModule($user, 'archives', 'manage');

        return $user;
    }

    public function test_байнгын_ба_түр_хэсэгт_ботийн_багана_гарна(): void
    {
        foreach (['bainga', 'tur'] as $scope) {
            $this->actingAs($this->manager())
                ->get(route('archives.index', ['scope' => $scope]))
                ->assertInertia(function (AssertableInertia $page) use ($scope) {
                    $keys = collect($page->toArray()['props']['columns'])->pluck('key');
                    $this->assertTrue($keys->contains('volume'), $scope.' хэсэгт ботийн багана алга.');

                    // Нүдэнд зөвхөн тоо бичигдэнэ.
                    $this->assertSame('number', $page->toArray()['props']['inlineFields']['volume']['type']);
                });
        }
    }

    public function test_нүднээс_ботийг_бичнэ(): void
    {
        $row = Archive::create(['scope' => 'bainga', 'title' => 'Баримт']);

        $this->actingAs($this->manager())
            ->post(route('modules.field', ['module' => 'archives', 'id' => $row->id]), [
                'field' => 'volume',
                'value' => '3',
            ])
            ->assertRedirect();

        $this->assertSame(3, $row->fresh()->volume);
    }

    public function test_үсэг_оруулахыг_хүлээж_авахгүй(): void
    {
        $row = Archive::create(['scope' => 'bainga', 'title' => 'Баримт']);

        $this->actingAs($this->manager())
            ->post(route('modules.field', ['module' => 'archives', 'id' => $row->id]), [
                'field' => 'volume',
                'value' => 'хоёр дахь боть',
            ])
            ->assertSessionHasErrors('value');

        $this->assertNull($row->fresh()->volume);
    }

    public function test_бутархай_тоо_оруулахыг_хүлээж_авахгүй(): void
    {
        $row = Archive::create(['scope' => 'bainga', 'title' => 'Баримт']);

        $this->actingAs($this->manager())
            ->post(route('modules.field', ['module' => 'archives', 'id' => $row->id]), [
                'field' => 'volume',
                'value' => '2.5',
            ])
            ->assertSessionHasErrors('value');

        $this->assertNull($row->fresh()->volume);
    }

    public function test_шинэ_мөр_нэмэхэд_ч_зөвхөн_тоо(): void
    {
        $this->actingAs($this->manager())
            ->post(route('modules.store', ['module' => 'archives']), [
                'scope' => 'tur',
                'title' => 'Шинэ хэрэг',
                'volume' => 'нэг',
            ])
            ->assertSessionHasErrors('volume');

        $this->actingAs($this->manager())
            ->post(route('modules.store', ['module' => 'archives']), [
                'scope' => 'tur',
                'title' => 'Шинэ хэрэг',
                'volume' => '2',
            ])
            ->assertRedirect();

        $this->assertSame(2, Archive::where('title', 'Шинэ хэрэг')->first()->volume);
    }

    public function test_хамааралтай_эрхтэй_хүн_бусдын_ботийг_бичихгүй(): void
    {
        PhoneDirectoryEntry::create([
            'org_name' => 'Аймгийн Засаг даргын Тамгын газар',
            'person_name' => 'Д.Болор',
            'position' => 'Архивын ажилтан',
        ]);

        $user = User::factory()->create(['name' => 'Д.Болор']);
        $this->grantModule($user, 'archives', 'manage_own');

        $mine = Archive::create(['scope' => 'bainga', 'title' => 'Миний', 'responsible_name' => 'Д.Болор']);
        $other = Archive::create(['scope' => 'bainga', 'title' => 'Бусдын', 'responsible_name' => 'С.Ганаа']);

        $this->actingAs($user)
            ->post(route('modules.field', ['module' => 'archives', 'id' => $mine->id]), [
                'field' => 'volume',
                'value' => '1',
            ])
            ->assertRedirect();

        $this->actingAs($user)
            ->post(route('modules.field', ['module' => 'archives', 'id' => $other->id]), [
                'field' => 'volume',
                'value' => '1',
            ])
            ->assertForbidden();

        $this->assertSame(1, $mine->fresh()->volume);
        $this->assertNull($other->fresh()->volume);
    }
}
