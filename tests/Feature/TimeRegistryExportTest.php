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

    /**
     * Excel-ийн мөрүүдийг эгнээ бүрээр нь уншина (гарчгийн мөрийг алгасна).
     *
     * @return list<list<string>>
     */
    private function sheetRows(string $body): array
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx_').'.xlsx';
        file_put_contents($path, $body);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path) === true, 'Excel файл нээгдсэнгүй.');
        $shared = (string) $zip->getFromName('xl/sharedStrings.xml');
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($path);

        preg_match_all('#<si><t[^>]*>(.*?)</t></si>#s', $shared, $m);
        $strings = array_map(fn (string $t) => html_entity_decode($t, ENT_XML1 | ENT_QUOTES, 'UTF-8'), $m[1]);

        preg_match_all('#<row r="\d+">(.*?)</row>#s', $sheet, $rowMatches);

        $rows = [];

        foreach ($rowMatches[1] as $rowXml) {
            preg_match_all('#<v>(\d+)</v>#', $rowXml, $cells);
            $rows[] = array_map(fn (string $i) => $strings[(int) $i] ?? '', $cells[1]);
        }

        // Эхний мөр нь нэг нүдтэй гарчиг — хүснэгт хоёр дахь мөрнөөс эхэлнэ.
        array_shift($rows);

        return $rows;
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

    public function test_the_leave_sheet_is_one_row_per_person_with_a_column_per_ground(): void
    {
        $owner = User::factory()->create();

        // Нэг хүн нэг заалтаар хоёр удаа, өөр заалтаар нэг удаа.
        foreach ([['5.4.4', '2026-06-01', 2], ['5.4.4', '2026-06-10', 1], ['5.4.5', '2026-06-20', 3]] as [$rule, $start, $days]) {
            Leave::create([
                'user_id' => $owner->id, 'person_name' => 'С.Сараа', 'type' => 'tsalintai',
                'rule_code' => $rule, 'start_date' => $start, 'end_date' => $start, 'days' => $days,
            ]);
        }

        $text = $this->sheetText($this->actingAs($this->admin())
            ->get('/modules/time-registry/export?kind=leave&'.self::RANGE)
            ->getContent());

        // Толгойд журмын заалт бүр нэг багана.
        $this->assertStringContainsString('5.4.4', $text);
        $this->assertStringContainsString('5.4.5', $text);
        $this->assertStringContainsString('Үндэслэл заагаагүй', $text);
        $this->assertStringContainsString('Нийт удаа', $text);
        $this->assertStringContainsString('Нийт хоног', $text);

        // Огноо, үндэслэлийн чөлөөт бичвэр нэгтгэсэн хүснэгтэд гарахгүй.
        $this->assertStringNotContainsString('2026-06-10', $text);
    }

    public function test_the_leave_sheet_counts_how_many_times_each_ground_was_used(): void
    {
        $owner = User::factory()->create();

        foreach ([['5.4.4', 2], ['5.4.4', 1], ['5.4.5', 3]] as $index => [$rule, $days]) {
            Leave::create([
                'user_id' => $owner->id, 'person_name' => 'С.Сараа', 'type' => 'tsalintai',
                'rule_code' => $rule,
                'start_date' => '2026-06-0'.($index + 1), 'end_date' => '2026-06-0'.($index + 1),
                'days' => $days,
            ]);
        }

        $rows = $this->sheetRows($this->actingAs($this->admin())
            ->get('/modules/time-registry/export?kind=leave&'.self::RANGE)
            ->getContent());

        $headings = $rows[0];
        $person = $rows[1];

        $at = fn (string $needle) => collect($headings)->search(
            fn (string $cell) => str_contains($cell, $needle),
        );

        $this->assertSame('2 / 3', $person[$at('5.4.4')], '5.4.4-өөр хоёр удаа, гурван хоног.');
        $this->assertSame('1 / 3', $person[$at('5.4.5')], '5.4.5-аар нэг удаа, гурван хоног.');
        $this->assertSame('', $person[$at('Үндэслэл заагаагүй')]);
        $this->assertSame('3', $person[$at('Нийт удаа')]);
        $this->assertSame('6', $person[$at('Нийт хоног')]);

        // Хамгийн доод мөр нь нийлбэр.
        $total = $rows[count($rows) - 1];
        $this->assertSame('Нийт', $total[3]);
        $this->assertSame('3', $total[$at('Нийт удаа')]);
    }

    /**
     * Нийт хоног нь үндэслэл тус бүрээр задарна.
     */
    public function test_the_leave_sheet_breaks_the_days_down_by_ground(): void
    {
        $owner = User::factory()->create();

        foreach ([['5.4.4', 2], ['5.4.4', 1], ['5.4.5', 3]] as $index => [$rule, $days]) {
            Leave::create([
                'user_id' => $owner->id, 'person_name' => 'С.Сараа', 'type' => 'tsalintai',
                'rule_code' => $rule,
                'start_date' => '2026-06-0'.($index + 1), 'end_date' => '2026-06-0'.($index + 1),
                'days' => $days,
            ]);
        }

        $rows = $this->sheetRows($this->actingAs($this->admin())
            ->get('/modules/time-registry/export?kind=leave&'.self::RANGE)
            ->getContent());

        $headings = $rows[0];
        $person = $rows[1];
        $total = $rows[count($rows) - 1];

        $at = fn (string $needle) => collect($headings)->search(
            fn (string $cell) => str_contains($cell, $needle),
        );

        // Заалт бүр «удаа / хоног» гэсэн нэг нүдэнд.
        $this->assertStringContainsString('(удаа / хоног)', $headings[$at('5.4.4 — ')]);
        $this->assertSame('2 / 3', $person[$at('5.4.4 — ')], '5.4.4-өөр хоёр удаа, гурван хоног.');
        $this->assertSame('1 / 3', $person[$at('5.4.5 — ')]);

        // Задаргааны хоногуудын нийлбэр нь нийт хоногтой таарна.
        $this->assertSame('6', $person[$at('Нийт хоног')]);
        $this->assertSame('2 / 3', $total[$at('5.4.4 — ')]);
        $this->assertSame('6', $total[$at('Нийт хоног')]);
    }

    /**
     * Чөлөөний хүснэгт хэлтсийн дарааллаар эрэмбэлэгдэнэ.
     */
    public function test_the_leave_sheet_is_ordered_by_unit(): void
    {
        $owner = User::factory()->create();

        foreach ([
            ['Я.Янжмаа', 'Санхүү, төрийн сангийн хэлтэс'],
            ['А.Алтан', 'Хууль, эрх зүйн хэлтэс'],
            ['Б.Болор', 'Санхүү, төрийн сангийн хэлтэс'],
            ['Э.Энхээ', ''],
        ] as $index => [$name, $unit]) {
            Leave::create([
                'user_id' => $owner->id, 'person_name' => $name, 'unit_name' => $unit,
                'type' => 'tsalintai', 'rule_code' => '5.4.4',
                'start_date' => '2026-06-0'.($index + 1), 'end_date' => '2026-06-0'.($index + 1),
                'days' => 1,
            ]);
        }

        $rows = $this->sheetRows($this->actingAs($this->admin())
            ->get('/modules/time-registry/export?kind=leave&'.self::RANGE)
            ->getContent());

        $names = [];

        foreach (array_slice($rows, 1) as $row) {
            if (($row[3] ?? '') === 'Нийт' || ($row[3] ?? '') === '') {
                continue;
            }

            $names[] = $row[3];
        }

        // Хэлтсээрээ, дотроо нэрийн дарааллаар. Хэлтэсгүй нь сүүлд.
        $this->assertSame(['Б.Болор', 'Я.Янжмаа', 'А.Алтан', 'Э.Энхээ'], $names);
    }

    public function test_a_leave_without_a_ground_lands_in_its_own_column(): void
    {
        $owner = User::factory()->create();

        Leave::create([
            'user_id' => $owner->id, 'person_name' => 'С.Сараа', 'type' => 'tsalintai',
            'start_date' => '2026-06-01', 'end_date' => '2026-06-01', 'days' => 1,
        ]);

        $rows = $this->sheetRows($this->actingAs($this->admin())
            ->get('/modules/time-registry/export?kind=leave&'.self::RANGE)
            ->getContent());

        $column = collect($rows[0])->search('Үндэслэл заагаагүй');

        $this->assertSame('1', $rows[1][$column]);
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

    public function test_the_combined_sheet_is_one_summary_row_per_person(): void
    {
        $this->seedAll();

        $rows = $this->sheetRows($this->actingAs($this->admin())
            ->get('/modules/time-registry/export?kind=all&'.self::RANGE)
            ->getContent());

        $this->assertSame([
            'Д/д', 'Хэлтэс', 'Албан тушаал', 'Нэр',
            'Ээлжийн амралт — удаа', 'Ээлжийн амралт — хоног',
            'Томилолт — удаа', 'Томилолт — хоног',
            'Чөлөө — удаа', 'Чөлөө — хоног',
            'Нийт удаа', 'Нийт хоног',
        ], $rows[0]);

        // Нийт дүн хамгийн дээр, дараа нь нэрээр эрэмбэлсэн албан хаагчид.
        $this->assertSame('НИЙТ', $rows[1][3]);
        $this->assertSame(['Б.Болд', 'Д.Дорж', 'С.Сараа'], array_column(array_slice($rows, 2), 3));
        $this->assertCount(5, $rows, 'Толгой + нийт + гурван хүн.');
    }

    public function test_the_combined_sheet_counts_times_and_days(): void
    {
        $owner = User::factory()->create();

        foreach ([['2026-06-01', '2026-06-02'], ['2026-06-10', '2026-06-10']] as [$start, $end]) {
            TravelAssignment::create([
                'user_id' => $owner->id, 'person_name' => 'Д.Дорж',
                'destination' => 'Сайншандад', 'start_date' => $start, 'end_date' => $end,
            ]);
        }

        Leave::create([
            'user_id' => $owner->id, 'person_name' => 'Д.Дорж', 'type' => 'tsalintai',
            'start_date' => '2026-06-20', 'end_date' => '2026-06-24', 'days' => 5,
        ]);

        $rows = $this->sheetRows($this->actingAs($this->admin())
            ->get('/modules/time-registry/export?kind=all&'.self::RANGE)
            ->getContent());

        $at = fn (string $needle) => collect($rows[0])->search($needle);
        $person = $rows[2];

        $this->assertSame('2', $person[$at('Томилолт — удаа')]);
        $this->assertSame('3', $person[$at('Томилолт — хоног')], '2 хоног + 1 хоног.');
        $this->assertSame('1', $person[$at('Чөлөө — удаа')]);
        $this->assertSame('5', $person[$at('Чөлөө — хоног')]);
        $this->assertSame('', $person[$at('Ээлжийн амралт — удаа')], 'Байхгүйг хоосон орхино.');
        $this->assertSame('3', $person[$at('Нийт удаа')]);
        $this->assertSame('8', $person[$at('Нийт хоног')]);

        // Нэг хүн тул нийт дүн нь мөрийнхтэй ижил.
        $this->assertSame('3', $rows[1][$at('Нийт удаа')]);
        $this->assertSame('8', $rows[1][$at('Нийт хоног')]);
    }

    public function test_a_whole_year_can_be_downloaded(): void
    {
        $owner = User::factory()->create();

        foreach (['2026-02-10', '2026-11-20'] as $start) {
            TravelAssignment::create([
                'user_id' => $owner->id, 'person_name' => 'Д.Дорж',
                'destination' => 'Сайншандад', 'start_date' => $start, 'end_date' => $start,
            ]);
        }

        $rows = $this->sheetRows($this->actingAs($this->admin())
            ->get('/modules/time-registry/export?kind=all&from=2026-01-01&to=2026-12-31')
            ->getContent());

        $at = collect($rows[0])->search('Томилолт — удаа');

        // Хуудасны 92 хоногийн хязгаар татахад үйлчлэхгүй.
        $this->assertSame('2', $rows[2][$at]);
    }

    public function test_the_combined_sheet_only_holds_what_the_user_may_see(): void
    {
        $this->seedAll();

        $user = User::factory()->create(['is_admin' => false]);
        $this->grantModule($user, 'time_registry', 'view');
        $this->grantModule($user, 'assignments', 'view');

        $rows = $this->sheetRows($this->actingAs($user)
            ->get('/modules/time-registry/export?kind=all&'.self::RANGE)
            ->getContent());

        // Зөвхөн томилолтын багана дүүрнэ — нийт дүнгийн мөрөөр шалгана.
        $at = fn (string $needle) => collect($rows[0])->search($needle);

        $this->assertSame('НИЙТ', $rows[1][3]);
        $this->assertSame('2', $rows[1][$at('Томилолт — удаа')], 'Хоёр томилолт.');
        $this->assertSame('', $rows[1][$at('Чөлөө — удаа')]);
        $this->assertSame('', $rows[1][$at('Ээлжийн амралт — удаа')]);
        $this->assertSame(['Б.Болд', 'Д.Дорж'], array_column(array_slice($rows, 2), 3));
    }

    public function test_the_combined_sheet_is_closed_without_any_register(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        $this->grantModule($user, 'time_registry', 'view');

        $this->actingAs($user)
            ->get('/modules/time-registry/export?kind=all&'.self::RANGE)
            ->assertNotFound();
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
