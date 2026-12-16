<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\SeasonalTheme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Шинэ жилийн төрх — асаалт, хуваарь, чимэглэлийн төлөв.
 */
class SeasonalThemeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_schedule_covers_december_fifteenth_to_january_fifteenth(): void
    {
        $this->assertTrue(SeasonalTheme::inSeason(Carbon::parse('2026-12-15')));
        $this->assertTrue(SeasonalTheme::inSeason(Carbon::parse('2026-12-31')));
        $this->assertTrue(SeasonalTheme::inSeason(Carbon::parse('2027-01-15')));

        $this->assertFalse(SeasonalTheme::inSeason(Carbon::parse('2026-12-14')));
        $this->assertFalse(SeasonalTheme::inSeason(Carbon::parse('2027-01-16')));
        $this->assertFalse(SeasonalTheme::inSeason(Carbon::parse('2026-07-01')));
    }

    public function test_auto_mode_follows_the_schedule(): void
    {
        SeasonalTheme::save(['mode' => 'auto', 'snow' => true, 'trim' => 'garland', 'greeting' => 'Сайхан шинэлээрэй']);

        $this->assertTrue(SeasonalTheme::state(Carbon::parse('2026-12-20'))['active']);
        $this->assertFalse(SeasonalTheme::state(Carbon::parse('2026-08-20'))['active']);
    }

    public function test_off_mode_hides_everything_even_in_season(): void
    {
        SeasonalTheme::save(['mode' => 'off', 'snow' => true, 'trim' => 'lights', 'hat' => true, 'greeting' => 'Мэнд']);

        $state = SeasonalTheme::state(Carbon::parse('2026-12-31'));

        $this->assertFalse($state['active']);
        $this->assertFalse($state['snow']);
        $this->assertFalse($state['hat']);
        $this->assertSame('none', $state['trim']);
        $this->assertSame('', $state['greeting'], 'Унтраалттай үед мэндчилгээ ч гарахгүй.');
    }

    public function test_on_mode_ignores_the_schedule(): void
    {
        SeasonalTheme::save(['mode' => 'on', 'snow' => false, 'trim' => 'branches', 'hat' => true, 'greeting' => 'Мэнд']);

        $state = SeasonalTheme::state(Carbon::parse('2026-07-04'));

        $this->assertTrue($state['active']);
        $this->assertFalse($state['snow'], 'Цасыг тусад нь унтраах боломжтой.');
        $this->assertSame('branches', $state['trim']);
        $this->assertTrue($state['hat']);
    }

    public function test_an_admin_can_save_the_settings(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->patch('/admin/seasonal-theme', [
                'mode' => 'on',
                'snow' => true,
                'trim' => 'stars',
                'hat' => false,
                'greeting' => 'Шинэ жилийн мэнд!',
            ])
            ->assertRedirect();

        $saved = SeasonalTheme::all();

        $this->assertSame('on', $saved['mode']);
        $this->assertTrue($saved['snow']);
        $this->assertSame('stars', $saved['trim']);
        $this->assertFalse($saved['hat']);
        $this->assertSame('Шинэ жилийн мэнд!', $saved['greeting']);
    }

    public function test_an_ordinary_user_cannot_change_it(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $this->actingAs($user)
            ->patch('/admin/seasonal-theme', ['mode' => 'on', 'trim' => 'lights'])
            ->assertForbidden();
    }

    public function test_an_unknown_mode_is_refused(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->patch('/admin/seasonal-theme', ['mode' => 'сайхан', 'trim' => 'lights'])
            ->assertSessionHasErrors('mode');
    }

    public function test_an_unknown_trim_is_refused(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->patch('/admin/seasonal-theme', ['mode' => 'on', 'trim' => 'гацуур'])
            ->assertSessionHasErrors('trim');
    }

    public function test_the_old_lights_setting_becomes_a_trim(): void
    {
        \App\Models\AppSetting::query()->create([
            'key' => 'theme.newyear',
            'value' => json_encode(['mode' => 'on', 'snow' => true, 'lights' => true], JSON_UNESCAPED_UNICODE),
        ]);

        $this->assertSame('lights', SeasonalTheme::all()['trim']);

        \App\Models\AppSetting::query()->where('key', 'theme.newyear')->update([
            'value' => json_encode(['mode' => 'on', 'lights' => false], JSON_UNESCAPED_UNICODE),
        ]);

        $this->assertSame('none', SeasonalTheme::all()['trim']);
    }

    public function test_every_trim_has_a_style(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        foreach (array_keys(SeasonalTheme::trims()) as $trim) {
            if ($trim === 'none') {
                continue;
            }

            $this->assertStringContainsString(
                ".ui-season__trim--{$trim}",
                $css,
                "«{$trim}» чимэглэлийн загвар дутуу байна."
            );
        }
    }

    public function test_each_user_can_change_it_in_their_own_browser(): void
    {
        $helper = file_get_contents(resource_path('js/utils/seasonal.js'));

        $this->assertStringContainsString("'manage-seasonal'", $helper);
        $this->assertStringContainsString('export const TRIMS', $helper);

        foreach (array_keys(SeasonalTheme::trims()) as $trim) {
            $this->assertStringContainsString("'{$trim}'", $helper, "«{$trim}» сонголт цэсэнд алга.");
        }

        $layout = file_get_contents(resource_path('js/Layouts/AuthenticatedLayout.vue'));
        $this->assertStringContainsString('season.trimPref.value', $layout);
        $this->assertStringContainsString('season.reset()', $layout);
    }

    public function test_every_trim_has_an_icon(): void
    {
        $icon = file_get_contents(resource_path('js/Components/SeasonTrimIcon.vue'));

        foreach (['none', 'lights', 'garland', 'branches'] as $trim) {
            $this->assertStringContainsString("name === '{$trim}'", $icon, "«{$trim}» зураг дутуу.");
        }

        // «stars» нь v-else салбар — бусад нь таарахгүй бол энэ гарна.
        $this->assertStringContainsString('v-else', $icon);
    }

    public function test_the_menu_choices_are_shown_as_icons(): void
    {
        $layout = file_get_contents(resource_path('js/Layouts/AuthenticatedLayout.vue'));

        $this->assertStringContainsString('<SeasonTrimIcon :name="item.value" />', $layout);
        $this->assertStringContainsString('ui-season-tile', $layout);
        $this->assertStringContainsString('ui-season-switch', $layout);

        // Нэр нь зөвхөн тайлбар — товч өөрөө зурагтай.
        $this->assertStringContainsString(':aria-label="item.label"', $layout);
        $this->assertStringContainsString(':aria-pressed="season.trim.value === item.value"', $layout);
    }

    public function test_the_decoration_never_blocks_the_page(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertMatchesRegularExpression(
            '/\.ui-season \{[^}]*pointer-events: none;/s',
            $css,
            'Чимэглэлийн давхарга хулганы үйлдлийг саатуулж болохгүй.'
        );

        $component = file_get_contents(resource_path('js/Components/SeasonalDecor.vue'));
        $this->assertStringContainsString('aria-hidden="true"', $component);
    }

    public function test_the_greeting_hangs_from_the_top_centre(): void
    {
        $component = file_get_contents(resource_path('js/Components/SeasonalDecor.vue'));

        $this->assertStringContainsString('ui-season__cords', $component, 'Дүүжлэх утас дутуу.');
        $this->assertStringContainsString('ui-season__board', $component, 'Самбар дутуу.');

        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertMatchesRegularExpression(
            '/\.ui-season__greeting \{[^}]*left: 50%;/s',
            $css,
            'Самбар голлож дүүжлэгдэх ёстой.'
        );

        // Толгой самбарын өндрөөс доош — хайлтын талбартай давхцахгүй.
        $this->assertMatchesRegularExpression(
            '/\.ui-season__greeting \{[^}]*top: 4\.5rem;/s',
            $css,
            'Самбар толгой самбарын доороос унжих ёстой.'
        );

        $this->assertMatchesRegularExpression(
            '/\.ui-season__greeting \{[^}]*transform-origin: top center;/s',
            $css,
            'Найгалт нь дүүжлэгдсэн цэгээсээ эргэнэ.'
        );
    }

    public function test_the_logo_wears_a_hat_only_while_the_theme_is_on(): void
    {
        $layout = file_get_contents(resource_path('js/Layouts/AuthenticatedLayout.vue'));

        $this->assertMatchesRegularExpression(
            '/<SantaHat v-if="season\.hat\.value" \/>/',
            $layout,
            'Малгай зөвхөн тухайн хэрэглэгч сонгосон үед гарна.'
        );

        $hat = file_get_contents(resource_path('js/Components/SantaHat.vue'));
        $this->assertStringContainsString('aria-hidden="true"', $hat);
        $this->assertStringContainsString('pointer-events-none', $hat);
    }
}
