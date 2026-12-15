<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Харанхуй загварт шагналын хүснэгтийн өнгө зохицсон байх.
 */
class AwardDarkThemeTest extends TestCase
{
    private function page(): string
    {
        return file_get_contents(resource_path('js/Pages/Modules/Awards.vue'));
    }

    public function test_no_light_only_colours_are_left(): void
    {
        $offenders = [];

        foreach (file(resource_path('js/Pages/Modules/Awards.vue')) as $number => $line) {
            if (preg_match('/(border-slate-200|bg-white|text-slate-[5-9]00)/', $line) !== 1) {
                continue;
            }

            if (str_contains($line, 'dark:')) {
                continue;
            }

            $offenders[] = ($number + 1).': '.trim($line);
        }

        $this->assertSame([], $offenders, implode("\n", array_merge(
            ['Харанхуй загварт тохируулаагүй өнгө:'],
            $offenders,
        )));
    }

    public function test_each_header_group_has_its_own_colour(): void
    {
        $page = $this->page();

        foreach (['issued', 'numbers', 'void', 'received'] as $group) {
            $this->assertStringContainsString("ui-register__head-group--{$group}", $page);
        }
    }

    public function test_every_group_colour_has_a_dark_variant(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        foreach (['issued', 'numbers', 'void', 'received'] as $group) {
            $this->assertMatchesRegularExpression(
                '/\.dark \.ui-register__head-group--'.$group.' \{/',
                $css,
                $group,
            );
        }
    }
}
