<?php

namespace Tests\Feature;

use App\Console\Commands\FillAwardOrderYear;
use App\Models\Award;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Захирамжийн огноо хоосон бол тухайн оныг нь бичнэ.
 */
class FillAwardOrderYearTest extends TestCase
{
    use RefreshDatabase;

    private function award(array $attributes = []): Award
    {
        return Award::create(array_merge([
            'category' => 'governor_honor',
            'subtype' => 'orgomjol',
            'year' => 2022,
            'surname' => 'Жишээ',
            'given_name' => 'Нэгдүгээр',
        ], $attributes));
    }

    private function fill(array $options = []): void
    {
        Artisan::call(FillAwardOrderYear::class, $options);
    }

    public function test_an_empty_cell_gets_the_year(): void
    {
        $award = $this->award();

        $this->fill(['--write' => true]);

        $this->assertSame('2022', $award->fresh()->order_ref);
    }

    public function test_an_empty_string_counts_as_empty(): void
    {
        $award = $this->award(['order_ref' => '']);

        $this->fill(['--write' => true]);

        $this->assertSame('2022', $award->fresh()->order_ref);
    }

    public function test_a_written_number_is_kept(): void
    {
        $award = $this->award(['order_ref' => 'А/137']);

        $this->fill(['--write' => true]);

        $this->assertSame('А/137', $award->fresh()->order_ref);
    }

    public function test_another_tab_is_not_touched(): void
    {
        $award = $this->award(['category' => 'state_high']);

        $this->fill(['--write' => true]);

        $this->assertNull($award->fresh()->order_ref);
    }

    public function test_without_write_nothing_changes(): void
    {
        $award = $this->award();

        $this->fill();

        $this->assertNull($award->fresh()->order_ref);
    }

    public function test_one_year_can_be_picked(): void
    {
        $other = $this->award(['year' => 2019]);
        $mine = $this->award(['year' => 2022]);

        $this->fill(['--write' => true, '--year' => 2022]);

        $this->assertNull($other->fresh()->order_ref);
        $this->assertSame('2022', $mine->fresh()->order_ref);
    }
}
