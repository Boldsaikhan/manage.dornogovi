<?php

namespace Tests\Feature;

use Tests\TestCase;

class TimeRegistryStickyHeadTest extends TestCase
{
    public function test_the_page_uses_the_shared_sticky_header_helper(): void
    {
        $page = file_get_contents(resource_path('js/Pages/Modules/TimeRegistry.vue'));

        $this->assertStringContainsString("useStickyTableHead", $page);
        // Хүснэгтийн үндсэн элементэд ref заавал залгагдсан байх ёстой.
        $this->assertStringContainsString('<div ref="registerEl" class="ui-register">', $page);
        $this->assertStringContainsString('useStickyTableHead(() => registerEl.value)', $page);
    }

    public function test_the_header_is_re_measured_when_the_calendar_changes(): void
    {
        $page = file_get_contents(resource_path('js/Pages/Modules/TimeRegistry.vue'));

        $this->assertMatchesRegularExpression(
            '/watch\(\(\) => \[props\.calendar\.length, props\.people\.length\], \(\) => scheduleStickySync\(\)\);/u',
            $page,
        );
    }
    /**
     * Огноо тохируулахад татах цэс хаагдах ёсгүй.
     *
     * Dropdown нь агуулга дотроо дарахад хаагддаг тул хугацааны
     * хэсгийн товшилтыг цааш нь дамжуулахгүй байх ёстой.
     */
    public function test_the_period_picker_does_not_close_the_download_menu(): void
    {
        $page = file_get_contents(resource_path('js/Pages/Modules/TimeRegistry.vue'));

        $this->assertMatchesRegularExpression(
            '/class="space-y-1\.5 border-b border-slate-200 px-4 pb-3 pt-2 dark:border-slate-700"\s*\n\s*@click\.stop/u',
            $page,
        );
    }
}
