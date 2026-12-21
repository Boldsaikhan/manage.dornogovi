<?php

namespace Tests\Feature;

use App\Models\AnnualLeave;
use App\Models\Leave;
use App\Models\TravelAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class TimeRegistryExportTest extends TestCase
{
    use RefreshDatabase;

    private const RANGE = 'from=2026-06-01&to=2026-08-31';

    private function seedAll(): void
    {
        $owner = User::factory()->create();

        TravelAssignment::create([
            'user_id' => $owner->id, 'person_name' => 'Д.Дорж', 'position' => 'Жолооч',
            'destination' => 'Улаанбаатар хотод', 'purpose' => 'албан ажлаар',
            'start_date' => '2026-07-01', 'end_date' => '2026-07-02', 'status' => 'approved',
        ]);
        TravelAssignment::create([
            'user_id' => $owner->id, 'person_name' => 'Б.Болд', 'position' => 'Дарга',
            'destination' => 'Сайншандад',
            'start_date' => '2026-07-05', 'end_date' => '2026-07-05',
        ]);
        Leave::create([
            'user_id' => $owner->id, 'person_name' => 'С.Сараа', 'type' => 'tsalintai',
            'start_date' => '2026-08-01', 'end_date' => '2026-08-01', 'days' => 1,
        ]);
        AnnualLeave::create([
            'user_id' => $owner->id, 'person_name' => 'Б.Болд',
            'start_date' => '2026-06-01', 'end_date' => '2026-06-15',
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    /** Excel дотрох бүх бичвэрийг нэг мөр болгож буцаана. */
    private function sheetText(string $body): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx_').'.xlsx';
        file_put_contents($path, $body);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path) === true, 'Excel файл нээгдсэнгүй.');
        $text = ($zip->getFromName('xl/sharedStrings.xml') ?: '').($zip->getFromName('xl/worksheets/sheet1.xml') ?: '');
        $zip->close();
        @unlink($path);

        return $text;
    }

    public function test_it_downloads_one_kind_as_a_spreadsheet(): void
    {
        $this->seedAll();

        $response = $this->actingAs($this->admin())
            ->get('/modules/time-registry/export?kind=assignment&'.self::RANGE);

        $response->assertOk();
        $response->assertHeader(
            'Content-Type',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        );

        $text = $this->sheetText($response->getContent());

        $this->assertStringContainsString('Хэлтэс', $text);
        $this->assertStringNotContainsString('Байгууллага', $text);
        $this->assertStringContainsString('Хаана, ямар ажлаар', $text);
        $this->assertStringContainsString('Улаанбаатар хотод — албан ажлаар', $text);
        $this->assertStringContainsString('Д.Дорж', $text);
        $this->assertStringContainsString('Б.Болд', $text);
        // Өөр төрлийн бүртгэл орохгүй.
        $this->assertStringNotContainsString('С.Сараа', $text);
    }

    public function test_selected_rows_narrow_the_download(): void
    {
        $this->seedAll();

        $response = $this->actingAs($this->admin())
            ->get('/modules/time-registry/export?kind=assignment&'.self::RANGE.'&people='.urlencode('д.дорж'));

        $text = $this->sheetText($response->getContent());

        $this->assertStringContainsString('Д.Дорж', $text);
        $this->assertStringNotContainsString('Б.Болд', $text);
    }

    public function test_the_leave_sheet_names_its_own_column(): void
    {
        $this->seedAll();

        $text = $this->sheetText($this->actingAs($this->admin())
            ->get('/modules/time-registry/export?kind=leave&'.self::RANGE)
            ->getContent());

        $this->assertStringContainsString('Төрөл', $text);
        $this->assertStringContainsString('Цалинтай', $text);
    }

    public function test_the_annual_leave_sheet_has_no_extra_column(): void
    {
        $this->seedAll();

        $text = $this->sheetText($this->actingAs($this->admin())
            ->get('/modules/time-registry/export?kind=annual_leave&'.self::RANGE)
            ->getContent());

        $this->assertStringContainsString('Б.Болд', $text);
        $this->assertStringNotContainsString('Хаана, ямар ажлаар', $text);
    }

    public function test_a_kind_the_user_cannot_view_is_refused(): void
    {
        $this->seedAll();

        $user = User::factory()->create(['is_admin' => false]);
        $this->grantModule($user, 'time_registry', 'view');
        $this->grantModule($user, 'assignments', 'view');

        $this->actingAs($user)->get('/modules/time-registry/export?kind=assignment&'.self::RANGE)->assertOk();
        $this->actingAs($user)->get('/modules/time-registry/export?kind=leave&'.self::RANGE)->assertNotFound();
    }

    public function test_without_the_menu_permission_the_download_is_closed(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        $this->grantModule($user, 'assignments', 'manage');

        $this->actingAs($user)->get('/modules/time-registry/export?kind=assignment')->assertForbidden();
    }

    public function test_view_own_also_limits_the_download(): void
    {
        $this->seedAll();

        $user = User::factory()->create(['is_admin' => false, 'name' => 'Н.Наран']);
        TravelAssignment::create([
            'user_id' => $user->id, 'person_name' => 'Н.Наран', 'destination' => 'Замын-Үүдэд',
            'start_date' => '2026-07-10', 'end_date' => '2026-07-10',
        ]);

        $this->grantModule($user, 'time_registry', 'view_own');
        $this->grantModule($user, 'assignments', 'view');

        $text = $this->sheetText($this->actingAs($user)
            ->get('/modules/time-registry/export?kind=assignment&'.self::RANGE)
            ->getContent());

        $this->assertStringContainsString('Н.Наран', $text);
        $this->assertStringNotContainsString('Д.Дорж', $text);
    }
}
