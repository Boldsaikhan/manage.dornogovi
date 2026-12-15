<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Хуудас бүр гарч ирэхдээ хөдөлгөөнтэй.
 */
class PageEnterAnimationTest extends TestCase
{
    private function layout(): string
    {
        return file_get_contents(resource_path('js/Layouts/AuthenticatedLayout.vue'));
    }

    public function test_the_animation_replays_on_every_page_visit(): void
    {
        $layout = $this->layout();

        $this->assertStringContainsString('const replayPageEnter', $layout);
        $this->assertStringContainsString('ref="mainRef"', $layout);
        // Эхний ачаалалтад ч ажиллана.
        $this->assertMatchesRegularExpression('/onMounted\(\(\) => \{\s*replayPageEnter\(\);/s', $layout);
    }

    public function test_the_element_is_not_rebuilt(): void
    {
        $layout = $this->layout();

        // Дахин үүсгэвэл шүүлт, засварын төлөв алга болно.
        $this->assertStringContainsString("el.classList.remove('ui-page-enter')", $layout);
        $this->assertStringContainsString('void el.offsetWidth', $layout);
    }

    public function test_no_transform_is_left_behind(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        // `backwards` — дууссаны дараа transform үлдэхгүй, sticky толгой эвдрэхгүй.
        $this->assertMatchesRegularExpression(
            '/\.ui-page-enter \{\s*animation: ui-page-in [^;]*backwards;/s',
            $css,
        );
    }

    public function test_motion_can_be_turned_off(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertMatchesRegularExpression(
            '/prefers-reduced-motion: reduce\) \{\s*\.ui-page-enter \{\s*animation: none;/s',
            $css,
        );
    }
}
