<?php

namespace Tests\Feature;

use App\Http\Controllers\AwardController;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Дэлгэцэнд багтаах табуудын багананы өргөн багананы тоотой таарах.
 *
 * Таарахгүй бол сүүлийн багана өргөнгүй үлдэж, хэвтээ гүйлгэх
 * зурвасгүйгээр таслагддаг байв.
 */
class AwardColumnWidthTest extends TestCase
{
    private function columnCount(string $tab): int
    {
        $method = new ReflectionMethod(AwardController::class, 'columnsFor');
        $method->setAccessible(true);

        return count($method->invoke(app(AwardController::class), $tab));
    }

    /** @return array<string, list<string>> */
    private function widths(): array
    {
        $page = file_get_contents(resource_path('js/Pages/Modules/Awards.vue'));

        preg_match(
            "/\? (\[[^\]]+\])\s*\n\s*: (\[[^\]]+\]);/",
            $page,
            $m,
        );

        $parse = static fn (string $raw) => array_map(
            static fn (string $v) => trim($v, " '"),
            explode(',', trim($raw, '[]')),
        );

        return ['other' => $parse($m[1] ?? '[]'), 'governor' => $parse($m[2] ?? '[]')];
    }

    public function test_each_tab_has_one_width_per_column(): void
    {
        $widths = $this->widths();

        $this->assertCount($this->columnCount('other'), $widths['other']);
        $this->assertCount($this->columnCount('governor_honor'), $widths['governor']);
        $this->assertCount($this->columnCount('governor_leading'), $widths['governor']);
    }

    public function test_the_widths_add_up_to_a_full_row(): void
    {
        foreach ($this->widths() as $tab => $list) {
            $sum = array_sum(array_map(static fn ($v) => (int) rtrim($v, '%'), $list));

            $this->assertGreaterThanOrEqual(95, $sum, $tab);
            $this->assertLessThanOrEqual(100, $sum, $tab);
        }
    }
}
