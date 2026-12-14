<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Шагналын хүснэгтийн огноог гараар бичиж оруулна.
 *
 * Хөтчийн `<input type="date">` нь он, сар, өдрийг тус тусад нь
 * сонгуулдаг тул бүртгэл хөтлөхөд удаан байв.
 */
class AwardDateInputTest extends TestCase
{
    public function test_the_award_sheet_uses_the_typed_date_cell(): void
    {
        $page = file_get_contents(resource_path('js/Pages/Modules/Awards.vue'));

        $this->assertStringContainsString("import DateTextInput from '@/Components/DateTextInput.vue';", $page);
        $this->assertStringContainsString("col.input === 'date'", $page);
    }

    public function test_the_cell_is_a_text_field_not_a_date_picker(): void
    {
        $component = file_get_contents(resource_path('js/Components/DateTextInput.vue'));

        $this->assertStringContainsString('type="text"', $component);
        $this->assertStringContainsString('inputmode="numeric"', $component);
        $this->assertStringContainsString('placeholder="2026-10-28"', $component);
    }

    public function test_an_impossible_date_is_refused(): void
    {
        $component = file_get_contents(resource_path('js/Components/DateTextInput.vue'));

        // 2026-02-31 мэт огноог хөтөч чимээгүй шилжүүлдэг тул шалгана.
        $this->assertStringContainsString('getUTCFullYear()', $component);
        $this->assertStringContainsString('getUTCMonth()', $component);
        $this->assertStringContainsString('getUTCDate()', $component);
    }
}
