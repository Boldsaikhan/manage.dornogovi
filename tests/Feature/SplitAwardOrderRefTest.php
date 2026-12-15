<?php

namespace Tests\Feature;

use App\Console\Commands\SplitAwardOrderRef;
use App\Models\Award;
use App\Support\DecreeReference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Захирамжийн огноог тусдаа багана руу салгах.
 */
class SplitAwardOrderRefTest extends TestCase
{
    use RefreshDatabase;

    private function award(string $orderRef): Award
    {
        return Award::create([
            'category' => 'governor_honor',
            'subtype' => 'orgomjol',
            'year' => 2022,
            'surname' => 'Жишээ',
            'given_name' => 'Нэгдүгээр',
            'order_ref' => $orderRef,
        ]);
    }

    private function split(array $options = []): void
    {
        Artisan::call(SplitAwardOrderRef::class, $options);
    }

    public function test_an_iso_date_moves_to_its_own_column(): void
    {
        $award = $this->award("2020-12-23\nА/878");

        $this->split(['--write' => true]);

        $award->refresh();
        $this->assertSame('2020-12-23', $award->award_date->toDateString());
        $this->assertSame('А/878', $award->order_ref);
    }

    public function test_a_sentence_is_reduced_to_date_and_number(): void
    {
        $award = $this->award('Аймгийн Засаг даргын 2022 оны 01-р сарын 26 -ны өдрийн А/74 дугаар захирамжаар олгов.');

        $this->split(['--write' => true]);

        $award->refresh();
        $this->assertSame('2022-01-26', $award->award_date->toDateString());
        $this->assertSame('А/74', $award->order_ref);
    }

    public function test_a_number_without_a_date_is_left_alone(): void
    {
        $award = $this->award('А/560');

        $this->split(['--write' => true]);

        $award->refresh();
        $this->assertNull($award->award_date);
        $this->assertSame('А/560', $award->order_ref);
    }

    public function test_a_bare_year_is_not_turned_into_a_date(): void
    {
        $award = $this->award('2022');

        $this->split(['--write' => true]);

        $award->refresh();
        $this->assertNull($award->award_date);
        $this->assertSame('2022', $award->order_ref);
    }

    public function test_an_impossible_date_is_refused(): void
    {
        // 2009 хавтгай жил биш — 02-29 байхгүй.
        $this->assertNull(DecreeReference::parse('2009-02-29 №76')['date']);
    }

    public function test_an_ambiguous_slash_date_is_left_alone(): void
    {
        // 5/10/2012 — 5 дугаар сар уу, 10 дугаар сар уу, мэдэгдэхгүй.
        $this->assertNull(DecreeReference::parse('5/10/2012 №293')['date']);
    }

    public function test_without_write_nothing_changes(): void
    {
        $award = $this->award("2020-12-23\nА/878");

        $this->split();

        $this->assertNull($award->fresh()->award_date);
    }
}
