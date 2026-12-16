<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Өнгөний багц.
 *
 * Үндсэн өнгийг CSS хувьсагчаар өгдөг тул багц бүр бүх сүүдрийг
 * заавал тодорхойлсон байх ёстой — нэг нь дутвал тэр анги өнгөгүй
 * болж, хуудас эвдэрнэ.
 */
class AccentPaletteTest extends TestCase
{
    /** brand-navy-ийн бүх сүүдэр. */
    private const NAVY = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];

    /** brand-orange зөвхөн эдгээр сүүдэртэй. */
    private const ORANGE = [50, 100, 300, 500, 600, 700];

    private function css(): string
    {
        return file_get_contents(resource_path('css/app.css'));
    }

    public function test_tailwind_reads_the_brand_colours_from_variables(): void
    {
        $config = file_get_contents(base_path('tailwind.config.js'));

        foreach (self::NAVY as $shade) {
            $this->assertStringContainsString(
                "rgb(var(--c-navy-{$shade}) / <alpha-value>)",
                $config,
                "brand-navy-{$shade} хувьсагчаар уншигдахгүй байна.",
            );
        }

        foreach (self::ORANGE as $shade) {
            $this->assertStringContainsString(
                "rgb(var(--c-orange-{$shade}) / <alpha-value>)",
                $config,
                "brand-orange-{$shade} хувьсагчаар уншигдахгүй байна.",
            );
        }
    }

    public function test_every_palette_defines_every_shade(): void
    {
        $css = $this->css();

        foreach ($this->palettes() as $selector) {
            preg_match('/'.preg_quote($selector, '/').'\s*\{(.*?)\}/s', $css, $block);

            $this->assertNotEmpty($block, "{$selector} багц олдсонгүй.");

            foreach (self::NAVY as $shade) {
                $this->assertMatchesRegularExpression(
                    "/--c-navy-{$shade}:\s*\d+ \d+ \d+;/",
                    $block[1],
                    "{$selector} дотор --c-navy-{$shade} дутуу байна.",
                );
            }

            foreach (self::ORANGE as $shade) {
                $this->assertMatchesRegularExpression(
                    "/--c-orange-{$shade}:\s*\d+ \d+ \d+;/",
                    $block[1],
                    "{$selector} дотор --c-orange-{$shade} дутуу байна.",
                );
            }
        }
    }

    public function test_every_choice_in_the_menu_has_a_palette(): void
    {
        $js = file_get_contents(resource_path('js/utils/accent.js'));
        $css = $this->css();

        preg_match_all("/\{ id: '([a-z]+)'/", $js, $ids);

        $this->assertGreaterThanOrEqual(2, count($ids[1]), 'Сонгох өнгө хэт цөөн байна.');

        foreach ($ids[1] as $id) {
            $selector = $id === 'navy' ? ':root' : "[data-accent=\"{$id}\"]";

            $this->assertStringContainsString($selector, $css, "«{$id}» өнгөнд багц алга.");
        }
    }

    public function test_the_accent_is_applied_before_the_first_paint(): void
    {
        $blade = file_get_contents(resource_path('views/app.blade.php'));

        $this->assertStringContainsString("localStorage.getItem('manage-accent')", $blade);
        $this->assertStringContainsString('document.documentElement.dataset.accent', $blade);

        // Будсаны дараа тавьбал хуудас анивчина — <body>-оос өмнө байх ёстой.
        $this->assertLessThan(
            strpos($blade, '<body'),
            strpos($blade, 'dataset.accent'),
            'Өнгийг <body>-оос өмнө тавих ёстой.',
        );
    }

    /** @return list<string> */
    private function palettes(): array
    {
        preg_match_all('/\[data-accent="([a-z]+)"\]/', $this->css(), $found);

        return array_merge([':root'], array_map(
            static fn (string $id): string => "[data-accent=\"{$id}\"]",
            array_unique($found[1]),
        ));
    }
}
