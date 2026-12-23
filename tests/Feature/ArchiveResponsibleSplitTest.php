<?php

namespace Tests\Feature;

use App\Models\Archive;
use App\Models\PhoneDirectoryEntry;
use App\Models\User;
use App\Support\ResponsibleSplitter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ХХНЖ-ийн хариуцагчийн албан тушаал, нэр тусдаа багана болсон эсэх.
 */
class ArchiveResponsibleSplitTest extends TestCase
{
    use RefreshDatabase;

    private array $directory = ['Н.Түмэннаст', 'Б.Одгэрэл', 'Б.Дөлгөөн'];

    public function test_нэрийг_албан_тушаалаас_салгана(): void
    {
        $out = ResponsibleSplitter::split('Ерөнхий нягтлан бодогч Н.Түмэннаст', $this->directory);

        $this->assertSame('Ерөнхий нягтлан бодогч', $out['position']);
        $this->assertSame('Н.Түмэннаст', $out['name']);
    }

    public function test_нэргүй_бичлэгийг_хөндөхгүй(): void
    {
        $out = ResponsibleSplitter::split('Улсын /ахлах/ байцаагчид', $this->directory);

        $this->assertSame('Улсын /ахлах/ байцаагчид', $out['position']);
        $this->assertSame('', $out['name']);
    }

    public function test_хоёр_хүнийг_таслалаар_зааглана(): void
    {
        $out = ResponsibleSplitter::split('Нягтлан бодогч Н.Түмэннаст Нярав Б.Одгэрэл', $this->directory);

        $this->assertSame('Нягтлан бодогч Нярав', $out['position']);
        $this->assertSame('Н.Түмэннаст, Б.Одгэрэл', $out['name']);
    }

    public function test_тасарсан_нэрийг_жагсаалтаар_нөхнө(): void
    {
        $out = ResponsibleSplitter::split('Иргэдтэй харилцах мэргэжилтэн Б.Дөлг өөн', $this->directory);

        $this->assertSame('Иргэдтэй харилцах мэргэжилтэн', $out['position']);
        $this->assertSame('Б.Дөлгөөн', $out['name']);
    }

    public function test_тушаал_гүйцээж_оруулна(): void
    {
        $this->artisan('archives:split-responsible --write')->assertSuccessful();
    }

    public function test_нэр_сонгоход_албан_тушаал_нь_бичигдэнэ(): void
    {
        PhoneDirectoryEntry::create([
            'org_name' => 'Аймгийн Засаг даргын Тамгын газар',
            'person_name' => 'Н.Түмэннаст',
            'position' => 'Ерөнхий нягтлан бодогч',
        ]);

        $row = Archive::create(['scope' => 'hhnj', 'title' => 'Төсвийн төсөл']);

        $admin = User::factory()->create();
        $this->grantModule($admin, 'archives', 'manage');

        $this->actingAs($admin)
            ->from(route('archives.index'))
            ->post(route('modules.field', ['module' => 'archives', 'id' => $row->id]), [
                'field' => 'responsible_name',
                'value' => 'Н.Түмэннаст',
            ])
            ->assertRedirect();

        $row->refresh();

        $this->assertSame('Н.Түмэннаст', $row->responsible_name);
        $this->assertSame('Ерөнхий нягтлан бодогч', $row->responsible);
    }
}
