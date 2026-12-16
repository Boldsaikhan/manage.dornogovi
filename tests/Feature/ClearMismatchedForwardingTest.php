<?php

namespace Tests\Feature;

use App\Models\Award;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClearMismatchedForwardingTest extends TestCase
{
    use RefreshDatabase;

    private function makeAward(int $year, ?string $forwarded): Award
    {
        return Award::create([
            'category' => 'state_high',
            'year' => $year,
            'surname' => 'Дэлгэр',
            'given_name' => 'Нэртэй'.$year.$forwarded,
            'supporting_org' => 'Дээд байгууллага',
            'forwarded_on' => $forwarded,
            'forwarded_letter_no' => '1/52',
        ]);
    }

    public function test_it_clears_a_date_from_a_distant_year(): void
    {
        $award = $this->makeAward(2025, '2017-01-30');

        $this->artisan('awards:clear-mismatched-forwarding --write')->assertSuccessful();

        $award->refresh();
        $this->assertNull($award->forwarded_on);
        $this->assertNull($award->forwarded_letter_no);

        // Байгууллагыг нь хөндөхгүй — гараар бичсэн байж болно.
        $this->assertSame('Дээд байгууллага', $award->supporting_org);
    }

    public function test_it_keeps_a_date_from_the_same_or_next_year(): void
    {
        $same = $this->makeAward(2021, '2021-03-11');
        $next = $this->makeAward(2021, '2022-01-14');

        $this->artisan('awards:clear-mismatched-forwarding --write')->assertSuccessful();

        $this->assertNotNull($same->refresh()->forwarded_on);
        $this->assertNotNull($next->refresh()->forwarded_on);
    }

    public function test_it_changes_nothing_without_write(): void
    {
        $award = $this->makeAward(2025, '2017-01-30');

        $this->artisan('awards:clear-mismatched-forwarding')->assertSuccessful();

        $this->assertNotNull($award->refresh()->forwarded_on);
    }
}
