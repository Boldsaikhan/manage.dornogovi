<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * `<script setup>` дотор const-ыг зарлагдахаас нь өмнө ашиглаж болохгүй.
 *
 * Жишээ нь `watch(x, handler)` гэж бичээд `const handler` нь доогуур
 * байвал Vue setup нь ReferenceError өгч, хуудас БҮХЭЛДЭЭ цагаан болдог.
 * Серверийн тест үүнийг барьдаггүй тул энд статикаар шалгана.
 */
class VueSetupOrderTest extends TestCase
{
    /** Шалгах файлууд — бүх хуудсыг тойрдог гол бүрэлдэхүүнүүд. */
    private const FILES = [
        'resources/js/Layouts/AuthenticatedLayout.vue',
        'resources/js/Layouts/GuestLayout.vue',
        'resources/js/Components/AppInstallMenu.vue',
        'resources/js/Components/AiPanel.vue',
    ];

    public function test_watch_нь_доор_зарласан_функц_рүү_заахгүй(): void
    {
        foreach (self::FILES as $file) {
            $path = base_path($file);

            if (! is_file($path)) {
                continue;
            }

            $source = (string) file_get_contents($path);

            // Дээд түвшний `const нэр =` бүрийн байрлал.
            preg_match_all('/^const (\w+)\s*=/m', $source, $declared, PREG_OFFSET_CAPTURE);

            $at = [];

            foreach ($declared[1] as $index => $name) {
                $at[$name[0]] = $declared[0][$index][1];
            }

            // `watch(юу нэгэн, нэр` хэлбэрийн дуудлагууд.
            preg_match_all('/\bwatch\(\s*[^,()]+,\s*(\w+)\s*[,)]/', $source, $uses, PREG_OFFSET_CAPTURE);

            foreach ($uses[1] as $use) {
                [$name, $offset] = $use;

                if (! isset($at[$name])) {
                    continue;
                }

                $this->assertLessThan(
                    $offset,
                    $at[$name],
                    sprintf(
                        '%s: watch нь «%s»-г зарлагдахаас нь өмнө дуудаж байна — хуудас цагаан болно.',
                        $file,
                        $name,
                    ),
                );
            }
        }
    }
}
