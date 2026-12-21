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

    private function props(User $user, string $query = ''): array
    {
        return $this->actingAs($user)
            ->get('/modules/time-registry'.$query)
            ->viewData('page')['props'];
    }

    public function test_the_menu_shows_up_in_the_sidebar(): void
    {
        $props = $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get('/modules/time-registry')
            ->viewData('page')['props'];

        $labels = collect($props['moduleNav'])
            ->flatMap(fn (array $group) => collect($group['items'] ?? [])->pluck('label'))
            ->all();

        $this->assertContains('Цаг бүртгэл', $labels);
    }

    public function test_an_admin_sees_all_three_registers_in_one_table(): void
    {
        $this->seedAll();

        $props = $this->props(User::factory()->create(['is_admin' => true]));

        $this->assertSame(3, $props['total']);
        $this->assertSame(
            ['leave', 'assignment', 'annual_leave'],
            collect($props['rows'])->pluck('kind')->all(),
            'Хамгийн сүүлийн огноотой нь дээрээ байна.',
        );
        $this->assertSame(
            ['Чөлөө', 'Томилолт', 'Ээлжийн амралт'],
            collect($props['rows'])->pluck('kind_label')->all(),
        );
    }

    public function test_it_fills_the_shared_columns_from_each_register(): void
    {
        $this->seedAll();

        $rows = collect($this->props(User::factory()->create(['is_admin' => true]))['rows'])
            ->keyBy('kind');

        $this->assertSame('Улаанбаатар хотод — албан ажлаар', $rows['assignment']['detail']);
        $this->assertSame(2, $rows['assignment']['days']);
        $this->assertSame('Зөвшөөрсөн', $rows['assignment']['status']);

        $this->assertSame('Цалинтай', $rows['leave']['detail']);
        $this->assertSame(1, $rows['leave']['days']);
        $this->assertSame('Хүлээгдэж буй', $rows['leave']['status']);

        $this->assertSame(15, $rows['annual_leave']['days']);
        $this->assertSame('Б.Болд', $rows['annual_leave']['person_name']);
    }

    public function test_a_register_the_user_cannot_view_stays_hidden(): void
    {
        $this->seedAll();

        $user = User::factory()->create(['is_admin' => false]);
        $this->grantModule($user, 'time_registry', 'view');
        // Зөвхөн томилолтыг харах эрхтэй.
        $this->grantModule($user, 'assignments', 'view');

        $props = $this->props($user);

        $this->assertSame(['assignment'], collect($props['rows'])->pluck('kind')->unique()->all());
        $this->assertSame(['all', 'assignment'], collect($props['tabs'])->pluck('value')->all());
        $this->assertSame(['assignment'], $props['allowed']);
    }

    public function test_asking_for_a_hidden_register_by_hand_shows_nothing_extra(): void
    {
        $this->seedAll();

        $user = User::factory()->create(['is_admin' => false]);
        $this->grantModule($user, 'time_registry', 'view');
        $this->grantModule($user, 'assignments', 'view');

        $props = $this->props($user, '?kind=leave');

        $this->assertSame('all', $props['filters']['kind']);
        $this->assertSame(['assignment'], collect($props['rows'])->pluck('kind')->unique()->all());
    }

    public function test_view_own_shows_only_the_users_own_records(): void
    {
        $this->seedAll();

        $user = User::factory()->create(['is_admin' => false, 'name' => 'Н.Наран']);

        // Томилолт нь эзэмшигчээрээ, чөлөө нь нэрээрээ холбогдоно.
        TravelAssignment::create([
            'user_id' => $user->id,
            'person_name' => 'Н.Наран',
            'destination' => 'Сайншандад',
            'start_date' => '2026-09-01',
            'end_date' => '2026-09-02',
        ]);
        Leave::create([
            'user_id' => $user->id,
            'person_name' => 'Н.Наран',
            'type' => 'tsalintai',
            'start_date' => '2026-09-10',
            'end_date' => '2026-09-10',
            'days' => 1,
        ]);

        $this->grantModule($user, 'time_registry', 'view_own');
        $this->grantModule($user, 'assignments', 'view');
        $this->grantModule($user, 'leaves', 'view');

        $props = $this->props($user);

        $this->assertSame(
            ['Н.Наран', 'Н.Наран'],
            collect($props['rows'])->pluck('person_name')->all(),
            'Бусдын бүртгэл орж болохгүй.',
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

        $props = $this->props(User::factory()->create(['is_admin' => true]), '?kind=leave');

        $this->assertSame(['leave'], collect($props['rows'])->pluck('kind')->all());
        // Таб дээрх тоо нь шүүлтээс үл хамаарч бүгдийг харуулна.
        $this->assertSame(3, collect($props['tabs'])->firstWhere('value', 'all')['count']);
    }

    public function test_the_date_range_keeps_overlapping_records(): void
    {
        $this->seedAll();

        $props = $this->props(
            User::factory()->create(['is_admin' => true]),
            '?from=2026-06-10&to=2026-06-20',
        );

        $this->assertSame(['annual_leave'], collect($props['rows'])->pluck('kind')->all());
    }

    public function test_the_search_looks_at_the_destination_too(): void
    {
        $this->seedAll();

        $props = $this->props(User::factory()->create(['is_admin' => true]), '?q=Улаанбаатар');

        $this->assertSame(['assignment'], collect($props['rows'])->pluck('kind')->all());
    }
}
