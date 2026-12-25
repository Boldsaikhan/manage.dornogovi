<?php

namespace Tests\Feature;

use App\Models\Archive;
use App\Models\PhoneDirectoryEntry;
use App\Models\User;
use App\Support\ArchiveCaseIndex;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Архивын «Хэлтэс» багана.
 *
 * Байнгын баримтын Word бүртгэлд хэлтсийн нэр нь бүлгийн гарчиг болж
 * бичигдсэн — он тус бүрд өөр, алдаатай. Тэднийг нэг нэрэнд цэгцэлж,
 * сервер дээр шүүдэг багана болгоно.
 */
class ArchiveUnitColumnTest extends TestCase
{
    use RefreshDatabase;

    private function manager(string $name = 'Б.Одгэрэл'): User
    {
        $user = User::factory()->create(['name' => $name]);
        $this->grantModule($user, 'archives', 'manage');

        return $user;
    }

    public function test_бүлгийн_гарчгийн_бүх_хувилбарыг_танина(): void
    {
        // Production дээр байгаа 27 хувилбарын төлөөлөл.
        $cases = [
            '1.Төрийн захиргаагы, удирдлагын хэлтэс' => '01',
            '1.Төрийн захиргааны удирдалгын хэлтэс' => '01',
            '2.Хууль эрх зүйн хэлтэс' => '02',
            '5.Бүс орон нутгийн хөрөнгө оруулалт бодлого төлөвлөлтийн хэлтэс' => '03',
            '5.Хөрөнгө оруулалт хөгжлийн бодлого төлөвлөлтийн хэлтэс' => '03',
            '6.Салбарын хяналт зохицуулалтын хэлтэс' => '04',
            '3.Санхүү төрийн сангийн хэлтэс' => '05',
            '6.Хяналт, шижилгээ-үнэлгээний хэлтэс' => '06',
            '7.Хяналт, шинжилгээ-үнэлгээний хэлтэс' => '06',
            '4.Ниймгийн бодлогын хэлтэс' => '07',
            '8.Санхүү аж ахуй' => '09',
        ];

        foreach ($cases as $section => $code) {
            $this->assertSame($code, ArchiveCaseIndex::unitFor($section), $section);
        }
    }

    public function test_индекс_болон_бүтэн_нэрийг_ч_танина(): void
    {
        $this->assertSame('04', ArchiveCaseIndex::unitFor('04/17'));
        $this->assertSame('04', ArchiveCaseIndex::unitFor('04'));

        foreach (ArchiveCaseIndex::UNITS as $code => $name) {
            $this->assertSame($code, ArchiveCaseIndex::unitFor($name), $name);
        }
    }

    public function test_танихгүй_бичвэрийг_тааварлахгүй(): void
    {
        $this->assertNull(ArchiveCaseIndex::unitFor(''));
        $this->assertNull(ArchiveCaseIndex::unitFor(null));
        $this->assertNull(ArchiveCaseIndex::unitFor('99'));
        $this->assertNull(ArchiveCaseIndex::unitFor('Явуулсан бичиг'));
    }

    public function test_нөхөх_тушаал_бүлгийн_гарчиг_ба_индексээс_авна(): void
    {
        $fromSection = Archive::create([
            'scope' => 'bainga',
            'section' => '6.Хяналт, шижилгээ-үнэлгээний хэлтэс',
            'title' => 'Тайлан',
        ]);

        $fromIndex = Archive::create([
            'scope' => 'hhnj',
            'index_code' => '02/07',
            'title' => 'Хуулийн төсөл',
        ]);

        $unknown = Archive::create([
            'scope' => 'tur',
            'title' => 'Явуулсан бичиг',
        ]);

        $this->artisan('archives:fill-unit --write')->assertExitCode(0);

        $this->assertSame('06', $fromSection->fresh()->unit);
        $this->assertSame('02', $fromIndex->fresh()->unit);
        // Эх өгөгдөлгүй мөрийг хоосон үлдээнэ — таавар хийхгүй.
        $this->assertNull($unknown->fresh()->unit);
    }

    public function test_нөхөх_тушаал_бичихгүйгээр_зөвхөн_тоолно(): void
    {
        $row = Archive::create([
            'scope' => 'bainga',
            'section' => '2.Хууль, эрх зүйн хэлтэс',
            'title' => 'Тайлан',
        ]);

        $this->artisan('archives:fill-unit')->assertExitCode(0);

        $this->assertNull($row->fresh()->unit);
    }

    public function test_байнгын_ба_түр_хэсэгт_хэлтсийн_багана_гарна(): void
    {
        foreach (['bainga', 'tur'] as $scope) {
            $this->actingAs($this->manager())
                ->get(route('archives.index', ['scope' => $scope]))
                ->assertInertia(function (AssertableInertia $page) use ($scope) {
                    $keys = collect($page->toArray()['props']['columns'])->pluck('key');
                    $this->assertTrue($keys->contains('unit'), $scope.' хэсэгт хэлтсийн багана алга.');

                    $options = $page->toArray()['props']['inlineFields']['unit']['options'];
                    $this->assertSame(ArchiveCaseIndex::UNITS, $options);
                    // Сервер дээр шүүгддэг багана гэдгийг хуудас мэдэж байх ёстой.
                    $this->assertArrayHasKey('unit', $page->toArray()['props']['serverFilters']);
                });
        }
    }

    public function test_хэлтсээр_шүүхэд_сервер_дээр_шүүгдэнэ(): void
    {
        Archive::create(['scope' => 'bainga', 'unit' => '02', 'title' => 'Хуулийн баримт']);
        Archive::create(['scope' => 'bainga', 'unit' => '06', 'title' => 'Хяналтын баримт']);
        Archive::create(['scope' => 'bainga', 'title' => 'Хэлтэсгүй баримт']);

        $this->actingAs($this->manager())
            ->get(route('archives.index', ['scope' => 'bainga', 'f_unit' => '02']))
            ->assertInertia(function (AssertableInertia $page) {
                $titles = collect($page->toArray()['props']['rows'])->pluck('title');
                $this->assertSame(['Хуулийн баримт'], $titles->all());
                $this->assertSame('02', $page->toArray()['props']['serverFilters']['unit']);
            });
    }

    public function test_бөглөөгүй_мөрийг_тусад_нь_шүүнэ(): void
    {
        Archive::create(['scope' => 'bainga', 'unit' => '02', 'title' => 'Хуулийн баримт']);
        Archive::create(['scope' => 'bainga', 'title' => 'Хэлтэсгүй баримт']);

        $this->actingAs($this->manager())
            ->get(route('archives.index', ['scope' => 'bainga', 'f_unit' => '—']))
            ->assertInertia(function (AssertableInertia $page) {
                $titles = collect($page->toArray()['props']['rows'])->pluck('title');
                $this->assertSame(['Хэлтэсгүй баримт'], $titles->all());
            });
    }

    public function test_хүснэгтэд_хэлтсийн_нэр_харагдана(): void
    {
        Archive::create(['scope' => 'bainga', 'unit' => '06', 'title' => 'Хяналтын баримт']);

        $this->actingAs($this->manager())
            ->get(route('archives.index', ['scope' => 'bainga']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('rows.0.unit', 'Хяналт-шинжилгээ, үнэлгээний хэлтэс'));
    }

    public function test_нүднээс_хэлтсийг_сонгож_засна(): void
    {
        $row = Archive::create(['scope' => 'bainga', 'title' => 'Баримт']);

        $this->actingAs($this->manager())
            ->post(route('modules.field', ['module' => 'archives', 'id' => $row->id]), [
                'field' => 'unit',
                'value' => '03',
            ])
            ->assertRedirect();

        $this->assertSame('03', $row->fresh()->unit);
    }

    public function test_жагсаалтад_байхгүй_хэлтсийг_хүлээж_авахгүй(): void
    {
        $row = Archive::create(['scope' => 'bainga', 'title' => 'Баримт']);

        $this->actingAs($this->manager())
            ->post(route('modules.field', ['module' => 'archives', 'id' => $row->id]), [
                'field' => 'unit',
                'value' => '77',
            ])
            ->assertSessionHasErrors('value');

        $this->assertNull($row->fresh()->unit);
    }

    public function test_татахад_ч_шүүсэн_хэлтсийнх_нь_татагдана(): void
    {
        Archive::create(['scope' => 'bainga', 'unit' => '02', 'title' => 'Хуулийн баримт']);
        Archive::create(['scope' => 'bainga', 'unit' => '06', 'title' => 'Хяналтын баримт']);

        $response = $this->actingAs($this->manager())->get(route('modules.export', [
            'module' => 'archives',
            'scope' => 'bainga',
            'format' => 'xlsx',
            'f_unit' => '02',
        ]));

        $response->assertOk();

        $text = $this->sheetText($response->streamedContent());

        $this->assertStringContainsString('Хуулийн баримт', $text);
        $this->assertStringNotContainsString('Хяналтын баримт', $text);
    }

    public function test_хамааралтай_эрхтэй_хүн_бусдын_хэлтсийг_заснгүй(): void
    {
        PhoneDirectoryEntry::create([
            'org_name' => 'Аймгийн Засаг даргын Тамгын газар',
            'person_name' => 'Д.Болор',
            'position' => 'Архивын ажилтан',
        ]);

        $user = User::factory()->create(['name' => 'Д.Болор']);
        $this->grantModule($user, 'archives', 'manage_own');

        $mine = Archive::create([
            'scope' => 'bainga',
            'title' => 'Миний баримт',
            'responsible_name' => 'Д.Болор',
        ]);

        $other = Archive::create([
            'scope' => 'bainga',
            'title' => 'Бусдын баримт',
            'responsible_name' => 'С.Ганаа',
        ]);

        $this->actingAs($user)
            ->post(route('modules.field', ['module' => 'archives', 'id' => $mine->id]), [
                'field' => 'unit',
                'value' => '01',
            ])
            ->assertRedirect();

        $this->actingAs($user)
            ->post(route('modules.field', ['module' => 'archives', 'id' => $other->id]), [
                'field' => 'unit',
                'value' => '01',
            ])
            ->assertForbidden();

        $this->assertSame('01', $mine->fresh()->unit);
        $this->assertNull($other->fresh()->unit);
    }

    public function test_хамааралтай_эрхтэй_хүнд_зөвхөн_өөрийн_мөр_шүүгдэнэ(): void
    {
        PhoneDirectoryEntry::create([
            'org_name' => 'Аймгийн Засаг даргын Тамгын газар',
            'person_name' => 'Д.Болор',
            'position' => 'Архивын ажилтан',
        ]);

        $user = User::factory()->create(['name' => 'Д.Болор']);
        $this->grantModule($user, 'archives', 'view_own');

        Archive::create(['scope' => 'bainga', 'unit' => '02', 'title' => 'Миний баримт', 'responsible_name' => 'Д.Болор']);
        Archive::create(['scope' => 'bainga', 'unit' => '02', 'title' => 'Бусдын баримт', 'responsible_name' => 'С.Ганаа']);

        $this->actingAs($user)
            ->get(route('archives.index', ['scope' => 'bainga', 'f_unit' => '02']))
            ->assertInertia(function (AssertableInertia $page) {
                $titles = collect($page->toArray()['props']['rows'])->pluck('title');
                $this->assertSame(['Миний баримт'], $titles->all());
            });
    }

    /** Excel файлын бичвэрийг уншина. */
    private function sheetText(string $binary): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx_').'.xlsx';
        file_put_contents($path, $binary);

        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path) === true, 'Excel файл нээгдсэнгүй.');
        $text = (string) $zip->getFromName('xl/sharedStrings.xml');
        $zip->close();
        @unlink($path);

        return $text;
    }
}
