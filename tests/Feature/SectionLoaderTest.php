<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Хуудас ачаалах үед агуулгын хэсэгт логотой давхарга гарна.
 */
class SectionLoaderTest extends TestCase
{
    private function layout(): string
    {
        return file_get_contents(resource_path('js/Layouts/AuthenticatedLayout.vue'));
    }

    public function test_the_loader_covers_the_content_area_only(): void
    {
        $layout = $this->layout();

        // main нь relative байж давхарга дотор нь багтана.
        $this->assertMatchesRegularExpression('/<main class="relative /', $layout);
        $this->assertStringContainsString('<SectionLoader v-if="sectionLoading" />', $layout);
    }

    public function test_only_page_visits_turn_it_on(): void
    {
        $layout = $this->layout();

        // Нүд засаад хадгалах (patch) үед дэлгэц бүрхэхгүй.
        $this->assertStringContainsString("String(visit.method).toLowerCase() !== 'get'", $layout);
        // Хэсэгчилсэн шинэчлэлд ч гарахгүй.
        $this->assertStringContainsString('Array.isArray(visit.only) && visit.only.length > 0', $layout);
    }

    public function test_it_is_cleared_when_the_visit_ends(): void
    {
        $layout = $this->layout();

        foreach (['finish', 'exception'] as $event) {
            $this->assertStringContainsString("router.on('{$event}', onVisitEnd)", $layout);
        }

        // Хувилбар зөрөхөд хуудсыг дахин ачаалахын өмнө давхаргыг арилгана.
        $this->assertStringContainsString("router.on('invalid', onVersionMismatch)", $layout);
        $this->assertMatchesRegularExpression('/onVersionMismatch = \(event\) => \{\s*onVisitEnd\(\);/', $layout);
    }

    public function test_the_loader_shows_the_logo_and_dims_the_background(): void
    {
        $component = file_get_contents(resource_path('js/Components/SectionLoader.vue'));
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString('StateEmblem', $component);
        $this->assertMatchesRegularExpression('/\.ui-section-loader \{[^}]*backdrop-filter/s', $css);
        $this->assertStringContainsString('ui-loader-spin', $css);
    }

    public function test_motion_can_be_turned_off(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertMatchesRegularExpression(
            '/prefers-reduced-motion: reduce\) \{\s*\.ui-section-loader__mark/s',
            $css,
        );
    }
}
