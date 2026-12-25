<?php

namespace Tests\Feature;

use App\Models\AnnualLeave;
use App\Models\Leave;
use App\Models\TravelAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TimeRegistryTest extends TestCase
{
    use RefreshDatabase;

    /** Бүх тест нэг хугацаанд ажиллана — өгөгдмөл нь энэ сар тул заана. */
    private const RANGE = '?from=2026-06-01&to=2026-08-31';

    private function seedAll(): void
    {
        $owner = User::factory()->create();

        AnnualLeave::create([
            'user_id' => $owner->id,
            'person_name' => 'Б.Болд',
            'position' => 'Мэргэжилтэн',
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-15',
        ]);

        TravelAssignment::create([
            'user_id' => $owner->id,
            'person_name' => 'Д.Дорж',
            'position' => 'Жолооч',
            'destination' => 'Улаанбаатар хотод',
            'purpose' => 'албан ажлаар',
            'start_date' => '2026-07-01',
            'end_date' => '2026-07-02',
            'status' => 'approved',
        ]);

        Leave::create([
            'user_id' => $owner->id,
            'person_name' => 'С.Сараа',
            'type' => 'tsalintai',
            'start_date' => '2026-08-01',
            'end_date' => '2026-08-01',
            'days' => 1,
            'status' => 'pending',
        ]);
    }

    private function props(User $user, string $query = self::RANGE): array
    {
        return $this->actingAs($user)
            ->get('/modules/time-registry'.$query)
            ->viewData('page')['props'];
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    public function test_the_menu_shows_up_in_the_sidebar(): void
    {
        $props = $this->props($this->admin());

        $labels = collect($props['moduleNav'])
            ->flatMap(fn (array $group) => collect($group['items'] ?? [])->pluck('label'))
            ->all();

        $this->assertContains('Цаг ашиглалт', $labels);
    }

    public function test_each_person_gets_one_row_however_many_records_they_have(): void
    {
        $owner = User::factory()->create();

        foreach ([['2026-06-01', '2026-06-02'], ['2026-06-10', '2026-06-11'], ['2026-07-05', '2026-07-05']] as [$start, $end]) {
            TravelAssignment::create([
                'user_id' => $owner->id,
                'person_name' => 'Д.Дорж',
                'destination' => 'Улаанбаатар хотод',
                'start_date' => $start,
                'end_date' => $end,
            ]);
        }

        $props = $this->props($this->admin());

        $this->assertCount(1, $props['people'], 'Нэг хүн нэг мөр болно.');
        $this->assertSame(3, $props['total'], 'Бүртгэлийн тоо хэвээрээ.');
        $this->assertCount(3, $props['people'][0]['records']);
        $this->assertSame(5, $props['people'][0]['totals']['assignment']);
    }

    public function test_the_same_name_written_differently_still_merges(): void
    {
        $owner = User::factory()->create();

        TravelAssignment::create([
            'user_id' => $owner->id, 'person_name' => 'Д.Дорж',
            'start_date' => '2026-06-01', 'end_date' => '2026-06-01',
        ]);
        Leave::create([
            'user_id' => $owner->id, 'person_name' => ' Д.Дорж ', 'type' => 'tsalintai',
            'start_date' => '2026-06-05', 'end_date' => '2026-06-05', 'days' => 1,
        ]);

        $this->assertCount(1, $this->props($this->admin())['people']);
    }

    public function test_every_day_of_a_record_is_marked_on_the_calendar(): void
    {
        $owner = User::factory()->create();

        TravelAssignment::create([
            'user_id' => $owner->id,
            'person_name' => 'Д.Дорж',
            'destination' => 'Улаанбаатар хотод',
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-03',
        ]);

        $days = $this->props($this->admin())['people'][0]['days'];

        $this->assertSame(['2026-06-01', '2026-06-02', '2026-06-03'], array_keys($days));
        $this->assertSame('Т', $days['2026-06-01']['code']);
        $this->assertSame('Томилолт', $days['2026-06-01']['label']);
    }

    public function test_the_calendar_covers_the_whole_range_with_weekday_letters(): void
    {
        $props = $this->props($this->admin(), '?from=2026-12-01&to=2026-12-07');

        $this->assertCount(7, $props['calendar']);
        $this->assertSame('2026-12-01', $props['calendar'][0]['date']);
        // 2026-12-01 бол Мягмар, 05–06 нь амралтын өдөр.
        $this->assertSame('Мя', $props['calendar'][0]['weekday']);
        $this->assertFalse($props['calendar'][0]['weekend']);
        $this->assertTrue($props['calendar'][4]['weekend']);
        $this->assertTrue($props['calendar'][5]['weekend']);
    }

    public function test_a_record_running_past_the_range_is_cut_at_its_edges(): void
    {
        $owner = User::factory()->create();

        AnnualLeave::create([
            'user_id' => $owner->id,
            'person_name' => 'Б.Болд',
            'start_date' => '2026-05-25',
            'end_date' => '2026-06-03',
        ]);

        $days = $this->props($this->admin(), '?from=2026-06-01&to=2026-06-30')['people'][0]['days'];

        $this->assertSame(['2026-06-01', '2026-06-02', '2026-06-03'], array_keys($days));
    }

    public function test_an_overlapping_day_shows_the_more_important_kind(): void
    {
        $owner = User::factory()->create();

        TravelAssignment::create([
            'user_id' => $owner->id, 'person_name' => 'Д.Дорж',
            'start_date' => '2026-06-01', 'end_date' => '2026-06-01',
        ]);
        AnnualLeave::create([
            'user_id' => $owner->id, 'person_name' => 'Д.Дорж',
            'start_date' => '2026-06-01', 'end_date' => '2026-06-01',
        ]);

        $person = $this->props($this->admin())['people'][0];

        $this->assertSame('annual_leave', $person['days']['2026-06-01']['kind']);
        // Хоёулангийнх нь хоног тоологдоно.
        $this->assertSame(1, $person['totals']['assignment']);
        $this->assertSame(1, $person['totals']['annual_leave']);
    }

    public function test_the_detail_of_each_record_is_ready_for_the_popup(): void
    {
        $this->seedAll();

        $people = collect($this->props($this->admin())['people'])->keyBy('person_name');

        $assignment = $people['Д.Дорж']['records'][0];
        $this->assertSame('Улаанбаатар хотод — албан ажлаар', $assignment['detail']);
        $this->assertSame('Зөвшөөрсөн', $assignment['status']);
        $this->assertSame(2, $assignment['days']);

        $this->assertSame('Цалинтай', $people['С.Сараа']['records'][0]['detail']);
    }

    public function test_people_are_listed_in_name_order(): void
    {
        $this->seedAll();

        $this->assertSame(
            ['Б.Болд', 'Д.Дорж', 'С.Сараа'],
            collect($this->props($this->admin())['people'])->pluck('person_name')->all(),
        );
    }

    public function test_the_unit_column_holds_the_department_not_the_position(): void
    {
        $department = \App\Models\Department::create(['name' => 'Санхүү, төрийн сангийн хэлтэс']);
        $owner = User::factory()->create(['position' => 'Нягтлан бодогч', 'department_id' => $department->id]);

        // Чөлөөний бүртгэлд албан тушаал байдаггүй — нэгжээ гараар бичдэг.
        Leave::create([
            'user_id' => $owner->id,
            'person_name' => 'С.Сараа',
            'unit_name' => 'Төрийн захиргааны удирдлагын хэлтэс',
            'org_name' => 'Аймгийн Засаг даргын Тамгын газар',
            'type' => 'tsalintai',
            'start_date' => '2026-06-01', 'end_date' => '2026-06-01', 'days' => 1,
        ]);

        $person = $this->props($this->admin())['people'][0];

        $this->assertSame('Төрийн захиргааны удирдлагын хэлтэс', $person['unit']);
        // Бүртгэгчийн албан тушаал өөр хүнд наалдах ёсгүй.
        $this->assertSame('', $person['position']);
        $this->assertArrayNotHasKey('org_name', $person);
    }

    /**
     * Өөрийнхөө чөлөөг бүртгэсэн бол албан тушаал нь картаас нөхөгдөнө.
     */
    public function test_the_position_is_filled_in_for_the_person_themselves(): void
    {
        $department = \App\Models\Department::create(['name' => 'Санхүү, төрийн сангийн хэлтэс']);
        $owner = User::factory()->create([
            'name' => 'Сарангэрэл Сараа',
            'position' => 'Нягтлан бодогч',
            'department_id' => $department->id,
        ]);

        Leave::create([
            'user_id' => $owner->id,
            'person_name' => 'С.Сараа',
            'type' => 'tsalintai',
            'start_date' => '2026-06-01', 'end_date' => '2026-06-01', 'days' => 1,
        ]);

        $person = $this->props($this->admin())['people'][0];

        $this->assertSame('Нягтлан бодогч', $person['position']);
        $this->assertSame('Санхүү, төрийн сангийн хэлтэс', $person['unit']);
    }

    /**
     * Бүртгэлд байхгүй бол утасны жагсаалтаас албан тушаалыг нь олно.
     */
    public function test_the_position_falls_back_to_the_phone_directory(): void
    {
        $owner = User::factory()->create(['name' => 'Бат Болд', 'position' => 'Нягтлан бодогч']);

        \App\Models\PhoneDirectoryEntry::create([
            'org_name' => 'Аймгийн Засаг даргын Тамгын газар',
            'person_name' => 'Сарангэрэл Сараа',
            'position' => 'Архивын эрхлэгч',
        ]);

        Leave::create([
            'user_id' => $owner->id,
            'person_name' => 'С.Сараа',
            'type' => 'tsalintai',
            'start_date' => '2026-06-01', 'end_date' => '2026-06-01', 'days' => 1,
        ]);

        $person = $this->props($this->admin())['people'][0];

        $this->assertSame('Архивын эрхлэгч', $person['position']);
    }

    public function test_the_unit_falls_back_to_the_department_of_the_record(): void
    {
        $department = \App\Models\Department::create(['name' => 'Хууль, эрх зүйн хэлтэс']);
        $owner = User::factory()->create();

        TravelAssignment::create([
            'user_id' => $owner->id,
            'department_id' => $department->id,
            'person_name' => 'Д.Дорж',
            'position' => 'Жолооч',
            'destination' => 'Сайншандад',
            'start_date' => '2026-06-01', 'end_date' => '2026-06-01',
        ]);

        $person = $this->props($this->admin())['people'][0];

        $this->assertSame('Хууль, эрх зүйн хэлтэс', $person['unit']);
        $this->assertSame('Жолооч', $person['position']);
    }

    public function test_a_register_the_user_cannot_view_stays_hidden(): void
    {
        $this->seedAll();

        $user = User::factory()->create(['is_admin' => false]);
        $this->grantModule($user, 'time_registry', 'view');
        $this->grantModule($user, 'assignments', 'view');

        $props = $this->props($user);

        $this->assertSame(['Д.Дорж'], collect($props['people'])->pluck('person_name')->all());
        $this->assertSame(['all', 'assignment'], collect($props['tabs'])->pluck('value')->all());
        $this->assertSame(['assignment'], $props['allowed']);
    }

    public function test_asking_for_a_hidden_register_by_hand_shows_nothing_extra(): void
    {
        $this->seedAll();

        $user = User::factory()->create(['is_admin' => false]);
        $this->grantModule($user, 'time_registry', 'view');
        $this->grantModule($user, 'assignments', 'view');

        $props = $this->props($user, self::RANGE.'&kind=leave');

        $this->assertSame('all', $props['filters']['kind']);
        $this->assertSame(['Д.Дорж'], collect($props['people'])->pluck('person_name')->all());
    }

    public function test_view_own_shows_only_the_users_own_records(): void
    {
        $this->seedAll();

        $user = User::factory()->create(['is_admin' => false, 'name' => 'Н.Наран']);

        TravelAssignment::create([
            'user_id' => $user->id, 'person_name' => 'Н.Наран',
            'destination' => 'Сайншандад', 'start_date' => '2026-07-01', 'end_date' => '2026-07-02',
        ]);

        $this->grantModule($user, 'time_registry', 'view_own');
        $this->grantModule($user, 'assignments', 'view');
        $this->grantModule($user, 'leaves', 'view');

        $this->assertSame(
            ['Н.Наран'],
            collect($this->props($user)['people'])->pluck('person_name')->all(),
        );
    }

    public function test_without_the_menu_permission_the_page_is_closed(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        $this->grantModule($user, 'assignments', 'manage');

        $this->actingAs($user)->get('/modules/time-registry')->assertForbidden();
    }

    public function test_one_kind_can_be_shown_alone(): void
    {
        $this->seedAll();

        $props = $this->props($this->admin(), self::RANGE.'&kind=leave');

        $this->assertSame(['С.Сараа'], collect($props['people'])->pluck('person_name')->all());
        // Таб дээрх тоо нь шүүлтээс үл хамаарч бүгдийг харуулна.
        $this->assertSame(3, collect($props['tabs'])->firstWhere('value', 'all')['count']);
    }

    public function test_the_search_looks_at_the_destination_too(): void
    {
        $this->seedAll();

        $props = $this->props($this->admin(), self::RANGE.'&q=Улаанбаатар');

        $this->assertSame(['Д.Дорж'], collect($props['people'])->pluck('person_name')->all());
    }

    public function test_without_a_range_it_shows_the_current_month(): void
    {
        $props = $this->props($this->admin(), '');

        $this->assertSame(now()->startOfMonth()->toDateString(), $props['filters']['from']);
        $this->assertSame(now()->endOfMonth()->toDateString(), $props['filters']['to']);
    }

    public function test_a_range_that_is_too_wide_is_trimmed(): void
    {
        $props = $this->props($this->admin(), '?from=2026-01-01&to=2026-12-31');

        $this->assertCount(92, $props['calendar']);
        $this->assertSame('2026-01-01', $props['filters']['from']);
        $this->assertSame('2026-04-02', $props['filters']['to']);
    }
}
