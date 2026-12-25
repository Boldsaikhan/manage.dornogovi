<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Тайлбар (tooltip) нь элементийн дэргэд, дэлгэцэнд багтаж гарна.
 */
class HoverTipTest extends TestCase
{
    public function test_the_layout_mounts_the_tooltip_layer(): void
    {
        $layout = file_get_contents(resource_path('js/Layouts/AuthenticatedLayout.vue'));

        $this->assertStringContainsString('HoverTip', $layout);
    }

    public function test_the_tooltip_flips_below_when_there_is_no_room(): void
    {
        $source = file_get_contents(resource_path('js/Components/HoverTip.vue'));

        // Хэмжээг нь хэмжиж байж байрлуулна.
        $this->assertStringContainsString('await nextTick();', $source);
        $this->assertStringContainsString('const height = box.offsetHeight;', $source);

        /*
         * Дээр нь зай хүрэхгүй бол доор нь. Толгойн мөрийн icon-ууд
         * дэлгэцийн дээд талд байдаг тул үргэлж дээр нь тавьбал
         * тайлбар нь огт харагдахгүй.
         */
        $this->assertStringContainsString('top = rect.bottom + GAP;', $source);
        $this->assertStringNotContainsString('bottom: `${window.innerHeight - rect.top', $source);

        // Хоёр ирмэгт нь багтаана.
        $this->assertStringContainsString(
            'left = Math.max(half + GAP, Math.min(left, window.innerWidth - half - GAP));',
            $source,
        );
        $this->assertStringContainsString(
            'top = Math.max(GAP, Math.min(top, window.innerHeight - height - GAP));',
            $source,
        );
    }

    public function test_the_native_tooltip_is_swapped_out(): void
    {
        $source = file_get_contents(resource_path('js/Components/HoverTip.vue'));

        // Хөтчийн өөрийн тайлбар давхар гарахгүй.
        $this->assertStringContainsString("removeAttribute('title')", $source);
        $this->assertStringContainsString("setAttribute('title'", $source);
    }
}
