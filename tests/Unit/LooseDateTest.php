<?php

namespace Tests\Unit;

use App\Support\LooseDate;
use PHPUnit\Framework\TestCase;

class LooseDateTest extends TestCase
{
    public function test_it_reads_a_clean_date(): void
    {
        $this->assertSame('2018-02-12', LooseDate::parse('2018.02.12 14-р зарлиг'));
        $this->assertSame('2021-01-14', LooseDate::parse('2021-01-14'));
    }

    /** «2021-0 4-30» — тооны дундуур зай орсон. */
    public function test_it_repairs_a_stray_space_inside_the_number(): void
    {
        $this->assertSame('2021-04-30', LooseDate::parse('2021-0 4-30-ны 01/589 тоотоор хүргүүлэв.'));
    }

    /** «2021.12-.01» — тусгаарлагч давхарласан. */
    public function test_it_repairs_a_doubled_separator(): void
    {
        $this->assertSame('2021-12-01', LooseDate::parse('2021.12-.01-ний 01/1494 тоотоор хүргүүлэв'));
    }

    /** «06.18 01/1007» — оныг нь хуудаснаас нь авна. */
    public function test_it_takes_the_year_from_the_caller_when_only_a_month_and_day_are_written(): void
    {
        $this->assertSame('2025-06-18', LooseDate::parse('06.18 01/1007', 2025));
        $this->assertSame('2026-04-22', LooseDate::parse('04.22 01/550', 2026));
    }

    /** Албан бичгийн дугаарыг он гэж андуурахгүй. */
    public function test_it_does_not_mistake_a_letter_number_for_a_year(): void
    {
        $this->assertNull(LooseDate::parse('01/761', 2025));
        $this->assertNull(LooseDate::parse('01/280', 2026));
    }

    /** Он нь өөр бичигдсэн бол хуудасны оныг хэрэглэхгүй. */
    public function test_it_keeps_a_year_that_the_text_itself_names(): void
    {
        $this->assertNull(LooseDate::parse('2020 он, 1/1543', 2020));
    }

    /** Огноогүй текстээс огноо зохиохгүй. */
    public function test_it_invents_nothing(): void
    {
        $this->assertNull(LooseDate::parse('Сайншанд сумын 2-р баг', 2021));
        $this->assertNull(LooseDate::parse('Дээд байгууллагын санал авахаар уламжилсан', 2021));
        $this->assertNull(LooseDate::parse('2024оны', 2024));
        $this->assertNull(LooseDate::parse(''));
    }

    /** Хуанлид байхгүй огноог хүлээж авахгүй. */
    public function test_it_rejects_an_impossible_date(): void
    {
        $this->assertNull(LooseDate::parse('2021-02-31'));
        $this->assertNull(LooseDate::parse('13.45', 2025));
    }
}
