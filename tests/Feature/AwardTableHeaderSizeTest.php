<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Шагналын хүснэгтийн толгой бусад бүртгэлээс жижиг.
 *
 * Багана олонтой тул толгойн бичвэр том байхад мөр олон эгнээ болж,
 * хүснэгт дэлгэцэнд багтахгүй болдог.
 */
class AwardTableHeaderSizeTest extends TestCase
{
    private function css(): string
    {
        return file_get_contents(resource_path('css/app.css'));
    }

    public function test_the_awards_header_has_its_own_smaller_size(): void
    {
        $css = $this->css();

        $this->assertStringContainsString('.ui-awards-table-shell .ui-register thead th', $css);
        $this->assertMatchesRegularExpression(
            '/\.ui-awards-table-shell \.ui-register thead th \{[^}]*text-\[10px\]/s',
            $css,
        );
    }

    public function test_other_registers_keep_the_usual_size(): void
    {
        $css = $this->css();

        // Ерөнхий дүрэм хэвээрээ.
        $this->assertMatchesRegularExpression(
            '/\n    \.ui-register thead th \{[^}]*text-\[11px\]/s',
            $css,
        );
    }
}
