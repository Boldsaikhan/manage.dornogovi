<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Импортын «бөглөх» горим — шинэ хүн нэмэхгүй, байгаагийнх нь
 * хоосон талбарыг л нөхнө.
 */
class AwardImportFillModeTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    private function award(array $attributes = []): Award
    {
        return Award::create(array_merge([
            'category' => 'state_high',
            'year' => 2026,
            'surname' => 'Жишээ',
            'given_name' => 'Нэгдүгээр',
            'register_no' => 'АА90010111',
        ], $attributes));
    }

    private function send(array $entries, array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin())->post(route('awards.import.store'), array_merge([
            'tab' => 'state_high',
            'mode' => 'fill',
            'entries' => $entries,
        ], $extra));
    }

    public function test_a_matching_row_is_filled_in(): void
    {
        $award = $this->award();

        $this->send([
            ['register_no' => 'АА90010111', 'received_award' => 'АГО'],
        ])->assertRedirect();

        $this->assertSame('Алтан гадас одон', $award->fresh()->received_award);
    }

    public function test_the_name_is_matched_when_there_is_no_register(): void
    {
        $award = $this->award(['register_no' => null]);

        $this->send([
            ['surname' => 'Жишээ', 'given_name' => 'Нэгдүгээр', 'received_award' => 'ХХМ'],
        ])->assertRedirect();

        $this->assertSame('Хөдөлмөрийн хүндэт медаль', $award->fresh()->received_award);
    }

    public function test_a_genitive_surname_still_matches(): void
    {
        // Системд «Чулуун», файлд «Чулууны» — нэг хүн.
        $award = $this->award(['surname' => 'Чулуун', 'given_name' => 'Оюунбаатар', 'register_no' => null]);

        $this->send([
            ['surname' => 'Чулууны', 'given_name' => 'Оюунбаатар', 'received_award' => 'АГО'],
        ])->assertRedirect();

        $this->assertSame('Алтан гадас одон', $award->fresh()->received_award);
    }

    public function test_a_different_surname_is_not_matched(): void
    {
        // «Намсрай Чимгээ» ≠ «Хуудуу Чимгээ» — өөр хүн.
        $award = $this->award(['surname' => 'Хуудуу', 'given_name' => 'Чимгээ', 'register_no' => null]);

        $this->send([
            ['surname' => 'Намсрай', 'given_name' => 'Чимгээ', 'received_award' => 'АГО'],
        ])->assertRedirect();

        $this->assertNull($award->fresh()->received_award);
    }

    public function test_two_people_with_the_same_name_are_left_alone(): void
    {
        $first = $this->award(['surname' => 'Чулуун', 'given_name' => 'Болд', 'register_no' => null]);
        $second = $this->award(['surname' => 'Чулуун', 'given_name' => 'Болд', 'register_no' => null]);

        $this->send([
            ['surname' => 'Чулуун', 'given_name' => 'Болд', 'received_award' => 'АГО'],
        ])->assertRedirect();

        $this->assertNull($first->fresh()->received_award);
        $this->assertNull($second->fresh()->received_award);
    }

    public function test_a_record_holding_the_whole_name_in_one_cell_is_found(): void
    {
        // Хуучин бүртгэлд овог нэр нэг нүдэнд орсон байдаг.
        $award = $this->award([
            'surname' => 'Жадамбын Ганбаатар',
            'given_name' => null,
            'register_no' => null,
        ]);

        $this->send([
            ['surname' => 'Жадамбын', 'given_name' => 'Ганбаатар', 'received_award' => 'АГО'],
        ])->assertRedirect();

        $this->assertSame('Алтан гадас одон', $award->fresh()->received_award);
    }

    public function test_an_unknown_person_is_not_added(): void
    {
        $this->award();

        $this->send([
            ['register_no' => 'АА90019999', 'received_award' => 'АГО'],
        ])->assertRedirect();

        $this->assertSame(1, Award::query()->count());
    }

    public function test_a_field_that_already_has_a_value_is_kept(): void
    {
        $award = $this->award(['received_award' => 'Хөдөлмөрийн хүндэт медаль']);

        $this->send([
            ['register_no' => 'АА90010111', 'received_award' => 'АГО'],
        ])->assertRedirect();

        $this->assertSame('Хөдөлмөрийн хүндэт медаль', $award->fresh()->received_award);
    }

    public function test_create_mode_still_adds_rows(): void
    {
        $this->award();

        $this->send([
            ['surname' => 'Шинэ', 'given_name' => 'Хүн'],
        ], ['mode' => 'create'])->assertRedirect();

        $this->assertSame(2, Award::query()->count());
    }
}
