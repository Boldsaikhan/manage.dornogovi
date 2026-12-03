<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Наалдсан хүснэгтийн толгой нь толгойн самбараас доогуур байх.
 *
 * Эс бөгөөс мэдэгдэл, хэрэглэгчийн цэс зэрэг нь хүснэгтийн толгойн ард
 * нуугдана.
 */
class StickyHeaderLayerTest extends TestCase
{
    /** Толгойн самбарын давхарга. */
    private const HEADER_LAYER = 20;

    public function test_the_app_header_still_sits_at_twenty(): void
    {
        $layout = file_get_contents(resource_path('js/Layouts/AuthenticatedLayout.vue'));

        $this->assertStringContainsString('<header class="sticky top-0 z-20', $layout);
    }

    public function test_no_sticky_table_layer_reaches_the_header(): void
    {
        $offenders = [];

        foreach ($this->vueFiles() as $file) {
            foreach (file($file) as $number => $line) {
                // Хуудас өөрийн толгойн самбартай бол (нэвтрэхийн өмнөх
                // хуудас) энэ дүрэм хамаарахгүй.
                if (str_contains($line, '<header')) {
                    continue;
                }

                // «sticky … z-20» — толгойн самбартай тэнцэх буюу түүнээс дээш.
                preg_match_all('/sticky[^"\']*\sz-(\d+)/', $line, $matches, PREG_SET_ORDER);

                foreach ($matches as $match) {
                    if ((int) $match[1] >= self::HEADER_LAYER) {
                        $offenders[] = basename($file).':'.($number + 1).' — '.$match[0];
                    }
                }
            }
        }

        $this->assertSame([], $offenders, implode("\n", array_merge(
            ['Наалдсан элемент толгойн самбарыг (z-20) дарж байна:'],
            $offenders,
        )));
    }

    public function test_the_sticky_head_script_stays_below_the_header(): void
    {
        foreach ([
            'js/Pages/Modules/Decrees.vue',
            'js/Pages/Modules/ResourceIndex.vue',
            'js/Pages/Modules/AnnualLeaves.vue',
            'js/composables/useStickyTableHead.js',
        ] as $path) {
            $source = file_get_contents(resource_path($path));
            $layers = $this->stickyHeadLayers($source);

            $this->assertNotEmpty($layers, "{$path}: наалдсан толгойн давхарга олдсонгүй.");

            foreach ($layers as $layer) {
                $this->assertLessThan(
                    self::HEADER_LAYER,
                    $layer,
                    "{$path}: наалдсан толгой z-{$layer} нь толгойн самбарыг дарна.",
                );
            }
        }
    }

    /**
     * Наалдсан толгойн суурь давхаргууд.
     *
     * Хуудаснууд `String(14 - index)` гэж шууд бичдэг бол хуваалцсан
     * composable нь `baseZ` хувьсагчаар өгдөг — хоёуланг нь уншина.
     *
     * @return list<int>
     */
    private function stickyHeadLayers(string $source): array
    {
        $layers = [];

        // String(14 - index)
        preg_match_all('/String\(\s*(\d+)\s*-\s*index\s*\)/', $source, $direct, PREG_SET_ORDER);

        foreach ($direct as $match) {
            $layers[] = (int) $match[1];
        }

        // const baseZ = ... ? 19 : 16;
        preg_match_all('/baseZ\s*=\s*([^;]+);/', $source, $vars, PREG_SET_ORDER);

        foreach ($vars as $match) {
            preg_match_all('/\d+/', $match[1], $numbers);

            foreach ($numbers[0] as $number) {
                $layers[] = (int) $number;
            }
        }

        return $layers;
    }

    /**
     * Олон мөрт толгойтой бүртгэл наалдах байрлалаа JS-ээр тооцох ёстой.
     *
     * CSS дээрх тогтмол `top` нь зөвхөн эхний хоёр мөрд таарах тул
     * хайлтын мөр гүйлгэхэд толгой эвдэрдэг.
     */
    public function test_registers_with_a_filter_row_sync_their_sticky_head(): void
    {
        foreach ([
            'js/Pages/Modules/Leaves.vue',
            'js/Pages/Modules/AnnualLeaves.vue',
            'js/Pages/Modules/Decrees.vue',
        ] as $path) {
            $source = file_get_contents(resource_path($path));

            $this->assertTrue(
                str_contains($source, 'useStickyTableHead')
                    || str_contains($source, 'syncStickyHead'),
                $path.' — наалдсан толгойн тооцоо алга.'
            );
        }
    }

    /** @return list<string> */
    private function vueFiles(): array
    {
        $files = [];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(resource_path('js/Pages'))
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'vue') {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}
