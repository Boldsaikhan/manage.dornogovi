<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Support\AwardImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Уламжилсан огноо нь байгууллагатайгаа хос байх ёстой.
 *
 * Нэг хүнийг дээд байгууллагад ч, Ерөнхийлөгчийн Тамгын газарт ч
 * өөр өөр огноогоор уламжилсан байдаг тул хольж бичих аюултай.
 */
class AwardForwardingPairTest extends TestCase
{
    use RefreshDatabase;

    private function fill(array $entry): Award
    {
        $award = Award::where('category', 'state_high')->firstOrFail();

        app(AwardImporter::class)->fill([$entry], ['category' => 'state_high']);

        return $award->fresh();
    }

    private function makeAward(array $extra = []): void
    {
        Award::create(array_merge([
            'category' => 'state_high',
            'year' => 2021,
            'surname' => 'Дэлгэр',
            'given_name' => 'Нэртэй',
            'register_no' => 'АА00000001',
        ], $extra));
    }

    public function test_it_fills_the_whole_group_when_nothing_is_recorded(): void
    {
        $this->makeAward();

        $award = $this->fill([
            'register_no' => 'АА00000001',
            'supporting_org' => 'Ерөнхийлөгчийн Тамгын газар',
            'forwarded_on' => '2021-03-26',
            'forwarded_letter_no' => '01/95',
        ]);

        $this->assertSame('Ерөнхийлөгчийн Тамгын газар', $award->supporting_org);
        $this->assertSame('2021-03-26', $award->forwarded_on->toDateString());
        $this->assertSame('01/95', $award->forwarded_letter_no);
    }

    public function test_it_fills_the_date_when_the_organisation_agrees(): void
    {
        $this->makeAward(['supporting_org' => 'Дээд байгууллага']);

        $award = $this->fill([
            'register_no' => 'АА00000001',
            'supporting_org' => 'Дээд байгууллага',
            'forwarded_on' => '2021-03-11',
            'forwarded_letter_no' => '2/309',
        ]);

        $this->assertSame('2021-03-11', $award->forwarded_on->toDateString());
        $this->assertSame('2/309', $award->forwarded_letter_no);
    }

    public function test_it_leaves_the_date_alone_when_the_organisation_differs(): void
    {
        $this->makeAward(['supporting_org' => 'Дээд байгууллага']);

        $award = $this->fill([
            'register_no' => 'АА00000001',
            'supporting_org' => 'Ерөнхийлөгчийн Тамгын газар',
            'forwarded_on' => '2021-03-26',
            'forwarded_letter_no' => '01/95',
        ]);

        $this->assertNull($award->forwarded_on);
        $this->assertNull($award->forwarded_letter_no);
        $this->assertSame('Дээд байгууллага', $award->supporting_org);
    }

    /** «МУЕТГ» ба «Ерөнхийлөгчийн Тамгын газар» нь нэг байгууллага. */
    public function test_it_recognises_the_same_organisation_written_differently(): void
    {
        $this->makeAward(['supporting_org' => 'МУЕТГ']);

        $award = $this->fill([
            'register_no' => 'АА00000001',
            'supporting_org' => 'Ерөнхийлөгчийн Тамгын газар',
            'forwarded_on' => '2024-05-09',
            'forwarded_letter_no' => '01/653',
        ]);

        $this->assertSame('2024-05-09', $award->forwarded_on->toDateString());
        $this->assertSame('01/653', $award->forwarded_letter_no);

        // Бичигдсэн нэрийг нь дарж бичихгүй.
        $this->assertSame('МУЕТГ', $award->supporting_org);
    }

    /** Нэг хүний олон жилийн бүртгэлээс оноор нь зөвийг нь олно. */
    public function test_it_picks_the_record_of_the_matching_year(): void
    {
        foreach ([2019, 2021] as $year) {
            Award::create([
                'category' => 'state_high',
                'year' => $year,
                'surname' => 'Дэлгэр',
                'given_name' => 'Нэртэй',
                'register_no' => 'АА00000001',
            ]);
        }

        app(AwardImporter::class)->fill([[
            'year' => 2021,
            'register_no' => 'АА00000001',
            'supporting_org' => 'Дээд байгууллага',
            'forwarded_on' => '2021-03-11',
        ]], ['category' => 'state_high']);

        $this->assertNull(Award::where('year', 2019)->first()->forwarded_on);
        $this->assertSame('2021-03-11', Award::where('year', 2021)->first()->forwarded_on->toDateString());
    }

    /** Он нь мэдэгдэхгүй бол олон бүртгэлийн алийг нь ч хөндөхгүй. */
    public function test_it_leaves_every_record_alone_when_the_year_is_unknown(): void
    {
        foreach ([2019, 2021] as $year) {
            Award::create([
                'category' => 'state_high',
                'year' => $year,
                'surname' => 'Дэлгэр',
                'given_name' => 'Нэртэй',
                'register_no' => 'АА00000001',
            ]);
        }

        app(AwardImporter::class)->fill([[
            'register_no' => 'АА00000001',
            'supporting_org' => 'Дээд байгууллага',
            'forwarded_on' => '2021-03-11',
        ]], ['category' => 'state_high']);

        $this->assertSame(0, Award::whereNotNull('forwarded_on')->count());
    }

    /** Оны зааг давсан огноог хүлээж авна. */
    public function test_it_accepts_a_date_from_the_turn_of_the_year(): void
    {
        $this->makeAward();

        $award = $this->fill([
            'year' => 2021,
            'register_no' => 'АА00000001',
            'supporting_org' => 'Дээд байгууллага',
            'forwarded_on' => '2022-01-14',
        ]);

        $this->assertSame('2022-01-14', $award->forwarded_on->toDateString());
    }

    /** Хол зөрсөн огноо нь өөр удаагийн мэдүүлэгтэй холбоотой. */
    public function test_it_refuses_a_date_from_a_distant_year(): void
    {
        $this->makeAward();

        $award = $this->fill([
            'year' => 2017,
            'register_no' => 'АА00000001',
            'supporting_org' => 'Дээд байгууллага',
            'forwarded_on' => '2017-04-14',
        ]);

        $this->assertNull($award->forwarded_on);
    }

    /** Зөрүү нь бусад талбарыг нөхөхөд саад болохгүй. */
    public function test_a_clash_does_not_block_the_other_fields(): void
    {
        $this->makeAward(['supporting_org' => 'Дээд байгууллага']);

        $award = $this->fill([
            'register_no' => 'АА00000001',
            'supporting_org' => 'Ерөнхийлөгчийн Тамгын газар',
            'forwarded_on' => '2021-03-26',
            'profession' => 'малчин',
        ]);

        $this->assertNull($award->forwarded_on);
        $this->assertSame('малчин', $award->profession);
    }
}
