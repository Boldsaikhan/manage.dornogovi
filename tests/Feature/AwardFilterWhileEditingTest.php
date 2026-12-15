<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Төрлөөр шүүсэн байхад мөр засах боломжтой байх.
 *
 * Засаж буй мөрийн draft-д төрөл нь кодоороо (orgomjol) байдаг тул
 * шүүлт нь «Өргөмжлөл» гэсэн нэртэй таарахгүй, мөр засах гэмэгц
 * жагсаалтаас алга болдог байв.
 */
class AwardFilterWhileEditingTest extends TestCase
{
    private function page(): string
    {
        return file_get_contents(resource_path('js/Pages/Modules/Awards.vue'));
    }

    public function test_the_filter_reads_the_shown_text(): void
    {
        $page = $this->page();

        $this->assertStringContainsString('const filterText = (row, col) =>', $page);
        $this->assertStringContainsString('cellMatchesFilter(filterText(row, col), needle)', $page);
    }

    public function test_the_type_is_matched_by_its_label(): void
    {
        $page = $this->page();

        // Кодыг нэр рүү нь хөрвүүлж байж харьцуулна.
        $this->assertMatchesRegularExpression(
            '/if \(col\.input === .subtype.\) \{.*?subtypes\.find\(/s',
            $page,
        );
    }

    public function test_the_status_column_uses_its_own_reading(): void
    {
        $this->assertMatchesRegularExpression(
            '/filterText = \(row, col\) => \{\s*if \(col\.key === .received_status.\) \{\s*return receivedStatusFor\(row\);/s',
            $this->page(),
        );
    }
}
