<?php

namespace Tests\Feature;

use App\Models\Archive;
use App\Models\ArchiveCaseCatalog;
use App\Models\PhoneDirectoryEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * ХХНЖ-д хэргийн гарчгийг ҮЖ-ээс, индексийг нэгжээс сонгох.
 *
 * Сонгоход хадгалах хугацаа нь өөрөө бичигдэх ёстой, мөн хандах
 * эрхийн хязгаарлалт нь хэвээр үйлчилнэ.
 */
class ArchiveCaseCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function catalogEntry(array $values = []): ArchiveCaseCatalog
    {
        return ArchiveCaseCatalog::create($values + [
            'item_no' => '10',
            'sub' => 'а',
            'section' => '1.1.1.Захирамжлалын үйл ажиллагаа',
            'title' => 'Тогтоол, захирамж, тушаал — а) үндсэн үйл ажиллагааны асуудлаар гаргасан',
            'retention_paper' => 'Байнга',
            'retention_digital' => 'Байнга',
            'sort_order' => 1,
        ]);
    }

    private function manager(): User
    {
        $user = User::factory()->create(['name' => 'Б.Одгэрэл']);
        $this->grantModule($user, 'archives', 'manage');

        return $user;
    }

    public function test_жагсаалтаас_сонгоход_хадгалах_хугацаа_өөрөө_бичигдэнэ(): void
    {
        $entry = $this->catalogEntry();
        $row = Archive::create(['scope' => 'hhnj', 'title' => 'Хоосон']);

        $this->actingAs($this->manager())
            ->post(route('modules.field', ['module' => 'archives', 'id' => $row->id]), [
                'field' => 'title',
                'value' => 'ҮЖ#'.$entry->id,
                'scope' => 'hhnj',
            ])
            ->assertRedirect();

        $row->refresh();

        $this->assertSame($entry->title, $row->title);
        $this->assertSame('ҮЖ №10а Байнга', $row->retention);
        $this->assertSame('ҮЖ №10а Байнга', $row->retention_digital);
    }

    public function test_цаасаар_хадгалдаггүй_зүйлд_зөвхөн_цахим_хугацаа_бичигдэнэ(): void
    {
        $entry = $this->catalogEntry([
            'item_no' => '11',
            'sub' => '',
            'title' => 'Захирамжийн төсөл',
            'retention_paper' => '',
            'retention_digital' => '3 жил',
        ]);
        $row = Archive::create(['scope' => 'hhnj', 'title' => 'Хоосон', 'retention' => 'хуучин']);

        $this->actingAs($this->manager())
            ->post(route('modules.field', ['module' => 'archives', 'id' => $row->id]), [
                'field' => 'title',
                'value' => 'ҮЖ#'.$entry->id,
                'scope' => 'hhnj',
            ]);

        $row->refresh();

        $this->assertSame('', $row->retention);
        $this->assertSame('ҮЖ №11 3 жил', $row->retention_digital);
    }

    public function test_гараар_бичсэн_гарчиг_хугацааг_хөндөхгүй(): void
    {
        $this->catalogEntry();
        $row = Archive::create([
            'scope' => 'hhnj',
            'title' => 'Хоосон',
            'retention' => 'ҮЖ №92а байнга',
        ]);

        $this->actingAs($this->manager())
            ->post(route('modules.field', ['module' => 'archives', 'id' => $row->id]), [
                'field' => 'title',
                'value' => 'Засаг даргын захирамж “А”',
                'scope' => 'hhnj',
            ]);

        $row->refresh();

        $this->assertSame('Засаг даргын захирамж “А”', $row->title);
        $this->assertSame('ҮЖ №92а байнга', $row->retention);
    }

    public function test_нэгж_сонгоход_дараагийн_сул_индекс_тавигдана(): void
    {
        Archive::create(['scope' => 'hhnj', 'index_code' => '04/01', 'title' => 'А']);
        Archive::create(['scope' => 'hhnj', 'index_code' => '04/07', 'title' => 'Б']);
        // Өөр нэгжийнх нь тоололд орохгүй.
        Archive::create(['scope' => 'hhnj', 'index_code' => '05/19', 'title' => 'В']);

        $row = Archive::create(['scope' => 'hhnj', 'title' => 'Шинэ']);

        $this->actingAs($this->manager())
            ->post(route('modules.field', ['module' => 'archives', 'id' => $row->id]), [
                'field' => 'index_code',
                'value' => '04',
                'scope' => 'hhnj',
            ]);

        $this->assertSame('04/08', $row->refresh()->index_code);
    }

    public function test_бүтэн_индекс_бичвэл_хэвээрээ_үлдэнэ(): void
    {
        $row = Archive::create(['scope' => 'hhnj', 'title' => 'Шинэ']);

        $this->actingAs($this->manager())
            ->post(route('modules.field', ['module' => 'archives', 'id' => $row->id]), [
                'field' => 'index_code',
                'value' => '04/22',
                'scope' => 'hhnj',
            ]);

        $this->assertSame('04/22', $row->refresh()->index_code);
    }

    public function test_хайлт_гарчгаар_шүүнэ(): void
    {
        $this->catalogEntry();
        $this->catalogEntry(['item_no' => '20', 'sub' => '', 'title' => 'Ирсэн албан бичиг', 'sort_order' => 2]);

        $this->actingAs($this->manager())
            ->getJson(route('modules.case-catalog', ['module' => 'archives', 'q' => 'албан бичиг']))
            ->assertOk()
            ->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.title', 'Ирсэн албан бичиг')
            ->assertJsonPath('rows.0.code', 'ҮЖ №20');
    }

    public function test_эрхгүй_хэрэглэгч_лавлахыг_үзэж_чадахгүй(): void
    {
        $this->catalogEntry();

        $this->actingAs(User::factory()->create())
            ->getJson(route('modules.case-catalog', ['module' => 'archives']))
            ->assertForbidden();
    }

    public function test_лавлахгүй_модульд_хаяг_нь_ажиллахгүй(): void
    {
        $user = User::factory()->create();
        $this->grantModule($user, 'plans', 'manage');

        $this->actingAs($user)
            ->getJson(route('modules.case-catalog', ['module' => 'plans']))
            ->assertNotFound();
    }

    public function test_хамааралтай_эрхтэй_хүн_бусдын_мөрийг_сонголтоор_ч_засахгүй(): void
    {
        $entry = $this->catalogEntry();

        $user = User::factory()->create(['name' => 'Н.Түмэннаст']);
        PhoneDirectoryEntry::create([
            'org_name' => 'Аймгийн Засаг даргын Тамгын газар',
            'person_name' => 'Н.Түмэннаст',
            'position' => 'Ерөнхий нягтлан бодогч',
        ]);
        $this->grantModule($user, 'archives', 'manage_own');

        $mine = Archive::create(['scope' => 'hhnj', 'title' => 'Минийх', 'responsible_name' => 'Н.Түмэннаст']);
        $other = Archive::create(['scope' => 'hhnj', 'title' => 'Бусдынх', 'responsible_name' => 'Б.Одгэрэл']);

        $this->actingAs($user)
            ->post(route('modules.field', ['module' => 'archives', 'id' => $other->id]), [
                'field' => 'title',
                'value' => 'ҮЖ#'.$entry->id,
                'scope' => 'hhnj',
            ])
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('modules.field', ['module' => 'archives', 'id' => $mine->id]), [
                'field' => 'title',
                'value' => 'ҮЖ#'.$entry->id,
                'scope' => 'hhnj',
            ])
            ->assertRedirect();

        $this->assertSame('Бусдынх', $other->refresh()->title);
        $this->assertSame('ҮЖ №10а Байнга', $mine->refresh()->retention);
    }

    public function test_хуудас_нь_сонголтын_хаяг_нэгжийн_жагсаалтыг_дамжуулна(): void
    {
        $this->actingAs($this->manager())
            ->get(route('archives.index', ['scope' => 'hhnj']))
            ->assertOk()
            ->assertInertia(function (AssertableInertia $page) {
                $meta = $page->toArray()['props']['formMeta'];

                $this->assertArrayHasKey('case_catalog_url', $meta);

                // Нүд бүрийн тодорхойлолтод сонголт нь тэмдэглэгдсэн байна.
                $inline = $page->toArray()['props']['inlineFields'];
                $this->assertTrue($inline['title']['catalog']);
                $this->assertTrue($inline['index_code']['index_unit']);

                $this->assertCount(9, $meta['index_units']);
                $this->assertSame('01', $meta['index_units'][0]['value']);
            });
    }
}
