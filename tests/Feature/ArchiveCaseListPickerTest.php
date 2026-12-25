<?php

namespace Tests\Feature;

use App\Models\Archive;
use App\Models\PhoneDirectoryEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Байнгын, түр хадгалах нэгжийн гарчгийг ХХНЖ-ээс сонгох.
 */
class ArchiveCaseListPickerTest extends TestCase
{
    use RefreshDatabase;

    private function manager(): User
    {
        $user = User::factory()->create(['name' => 'Б.Одгэрэл']);
        $this->grantModule($user, 'archives', 'manage');

        return $user;
    }

    private function cases(): void
    {
        Archive::create([
            'scope' => 'hhnj',
            'index_code' => '01/02',
            'title' => 'Засаг даргын захирамж “А”',
            'retention' => 'ҮЖ №10а байнга',
            'retention_digital' => 'ҮЖ №10а байнга',
            'responsible' => 'Нутгийн удирдлагын мэргэжилтэн',
        ]);

        Archive::create([
            'scope' => 'hhnj',
            'index_code' => '01/10',
            'title' => 'Захирамжийн төсөл',
            'retention' => 'ҮЖ №11 3 жил',
            'retention_digital' => 'ҮЖ №11 3 жил',
        ]);
    }

    public function test_түр_хадгалахад_хугацаатай_хэргүүд_гарна(): void
    {
        $this->cases();

        $this->actingAs($this->manager())
            ->getJson(route('modules.case-list', ['module' => 'archives', 'scope' => 'tur']))
            ->assertOk()
            ->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.title', 'Захирамжийн төсөл')
            ->assertJsonPath('rows.0.code', '01/10');
    }

    public function test_байнгын_хэсэгт_байнга_хадгалах_хэргүүд_гарна(): void
    {
        $this->cases();

        $this->actingAs($this->manager())
            ->getJson(route('modules.case-list', ['module' => 'archives', 'scope' => 'bainga']))
            ->assertOk()
            ->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.title', 'Засаг даргын захирамж “А”');
    }

    public function test_бүгдийг_харуулах_сонголтоор_хоёулаа_гарна(): void
    {
        $this->cases();

        $this->actingAs($this->manager())
            ->getJson(route('modules.case-list', ['module' => 'archives', 'scope' => 'tur', 'all' => 1]))
            ->assertOk()
            ->assertJsonCount(2, 'rows');
    }

    public function test_сонгоход_гарчиг_хадгалах_хугацаа_хамт_орно(): void
    {
        $this->cases();
        $case = Archive::query()->where('index_code', '01/10')->firstOrFail();
        $row = Archive::create(['scope' => 'tur', 'title' => 'Хоосон']);

        $this->actingAs($this->manager())
            ->post(route('modules.field', ['module' => 'archives', 'id' => $row->id]), [
                'field' => 'title',
                'value' => 'ХХНЖ#'.$case->id,
                'scope' => 'tur',
            ])
            ->assertRedirect();

        $row->refresh();

        $this->assertSame('Захирамжийн төсөл', $row->title);
        $this->assertSame('ҮЖ №11 3 жил', $row->retention);
    }

    public function test_гараар_бичсэн_гарчиг_хэвээрээ_үлдэнэ(): void
    {
        $row = Archive::create(['scope' => 'tur', 'title' => 'Хоосон', 'retention' => 'өөрийн бичсэн']);

        $this->actingAs($this->manager())
            ->post(route('modules.field', ['module' => 'archives', 'id' => $row->id]), [
                'field' => 'title',
                'value' => 'Гараар бичсэн хэрэг',
                'scope' => 'tur',
            ]);

        $row->refresh();

        $this->assertSame('Гараар бичсэн хэрэг', $row->title);
        $this->assertSame('өөрийн бичсэн', $row->retention);
    }

    public function test_хамааралтай_эрхтэй_хүнд_зөвхөн_өөрийн_хэрэг_гарна(): void
    {
        $user = User::factory()->create(['name' => 'Н.Түмэннаст']);
        PhoneDirectoryEntry::create([
            'org_name' => 'Аймгийн Засаг даргын Тамгын газар',
            'person_name' => 'Н.Түмэннаст',
            'position' => 'Ерөнхий нягтлан бодогч',
        ]);
        $this->grantModule($user, 'archives', 'manage_own');

        Archive::create([
            'scope' => 'hhnj', 'index_code' => '09/01', 'title' => 'Миний хэрэг',
            'retention' => '5 жил', 'responsible_name' => 'Н.Түмэннаст',
        ]);
        Archive::create([
            'scope' => 'hhnj', 'index_code' => '09/02', 'title' => 'Бусдын хэрэг',
            'retention' => '5 жил', 'responsible_name' => 'Б.Одгэрэл',
        ]);

        $this->actingAs($user)
            ->getJson(route('modules.case-list', ['module' => 'archives', 'scope' => 'tur']))
            ->assertOk()
            ->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.title', 'Миний хэрэг');
    }

    public function test_эрхгүй_хэрэглэгч_жагсаалтыг_үзэж_чадахгүй(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson(route('modules.case-list', ['module' => 'archives']))
            ->assertForbidden();
    }

    public function test_хуудас_нь_сонголтын_хаягийг_дамжуулна(): void
    {
        $this->actingAs($this->manager())
            ->get(route('archives.index', ['scope' => 'tur']))
            ->assertOk()
            ->assertInertia(function (AssertableInertia $page) {
                $props = $page->toArray()['props'];

                $this->assertStringContainsString('scope=tur', $props['formMeta']['case_list_url']);
                $this->assertTrue($props['inlineFields']['title']['case_list']);
            });
    }
}
