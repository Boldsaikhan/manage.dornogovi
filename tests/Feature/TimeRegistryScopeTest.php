<?php

namespace Tests\Feature;

use App\Models\AnnualLeave;
use App\Models\Leave;
use App\Models\TravelAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Цаг бүртгэл нь өгөгдмөлөөрөө зөвхөн АЗДТГ-ын албан хаагчдыг харуулна.
 *
 * Агентлаг, сумын чөлөө, ээлжийн амралт нь тусдаа хүрээнд үлдэнэ.
 */
class TimeRegistryScopeTest extends TestCase
{
    use RefreshDatabase;

    private const RANGE = 'from=2026-06-01&to=2026-08-31';

    private function seedScopes(): User
    {
        $owner = User::factory()->create(['is_admin' => true]);

        foreach ([
            ['baiguullaga', 'Б.Болд'],
            ['agentlag', 'А.Агваан'],
            ['sum', 'С.Сүрэн'],
        ] as [$scope, $name]) {
            Leave::create([
                'user_id' => $owner->id,
                'person_name' => $name,
                'scope' => $scope,
                'type' => 'tsalintai',
                'start_date' => '2026-08-01',
                'end_date' => '2026-08-01',
                'days' => 1,
                'status' => 'pending',
            ]);

            AnnualLeave::create([
                'user_id' => $owner->id,
                'person_name' => $name,
                'scope' => $scope,
                'start_date' => '2026-06-01',
                'end_date' => '2026-06-05',
            ]);
        }

        TravelAssignment::create([
            'user_id' => $owner->id,
            'person_name' => 'Т.Төмөр',
            'destination' => 'Улаанбаатар хотод',
            'purpose' => 'албан ажлаар',
            'start_date' => '2026-07-01',
            'end_date' => '2026-07-02',
            'status' => 'approved',
        ]);

        return $owner;
    }

    /**
     * @return array<int, string>
     */
    private function names(User $user, string $query): array
    {
        $names = [];

        $this->actingAs($user)
            ->get(route('time-registry.index').'?'.$query)
            ->assertOk()
            ->assertInertia(function (AssertableInertia $page) use (&$names) {
                $names = collect($page->toArray()['props']['people'])->pluck('person_name')->sort()->values()->all();

                return true;
            });

        return $names;
    }

    public function test_the_page_shows_only_the_office_by_default(): void
    {
        $owner = $this->seedScopes();

        $this->assertSame(
            ['Б.Болд', 'Т.Төмөр'],
            $this->names($owner, self::RANGE),
        );
    }

    public function test_the_agency_scope_leaves_out_travel_assignments(): void
    {
        $owner = $this->seedScopes();

        $this->assertSame(
            ['А.Агваан'],
            $this->names($owner, self::RANGE.'&scope=agentlag'),
        );
    }

    public function test_everything_can_still_be_listed_together(): void
    {
        $owner = $this->seedScopes();

        $this->assertSame(
            ['А.Агваан', 'Б.Болд', 'С.Сүрэн', 'Т.Төмөр'],
            $this->names($owner, self::RANGE.'&scope=all'),
        );
    }

    public function test_an_unknown_scope_falls_back_to_the_office(): void
    {
        $owner = $this->seedScopes();

        $this->assertSame(
            ['Б.Болд', 'Т.Төмөр'],
            $this->names($owner, self::RANGE.'&scope=hudlaa'),
        );
    }

    public function test_the_download_follows_the_scope(): void
    {
        $owner = $this->seedScopes();

        $office = $this->actingAs($owner)
            ->get(route('time-registry.export').'?kind=all&'.self::RANGE)
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Б.Болд', $this->sheetText($office));
        $this->assertStringNotContainsString('А.Агваан', $this->sheetText($office));

        $agency = $this->actingAs($owner)
            ->get(route('time-registry.export').'?kind=all&scope=agentlag&'.self::RANGE)
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('А.Агваан', $this->sheetText($agency));
        $this->assertStringNotContainsString('Б.Болд', $this->sheetText($agency));
    }

    private function sheetText(string $xlsx): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'scope_').'.xlsx';
        file_put_contents($tmp, $xlsx);

        $zip = new \ZipArchive;
        $zip->open($tmp);
        $text = (string) $zip->getFromName('xl/sharedStrings.xml');
        $zip->close();
        @unlink($tmp);

        return $text;
    }
}
