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
        SeasonalTheme::save(['mode' => 'auto', 'snow' => true, 'lights' => true, 'greeting' => 'Сайхан шинэлээрэй']);

        $this->assertTrue(SeasonalTheme::state(Carbon::parse('2026-12-20'))['active']);
        $this->assertFalse(SeasonalTheme::state(Carbon::parse('2026-08-20'))['active']);
    }

    public function test_off_mode_hides_everything_even_in_season(): void
    {
        SeasonalTheme::save(['mode' => 'off', 'snow' => true, 'lights' => true, 'greeting' => 'Мэнд']);

        $state = SeasonalTheme::state(Carbon::parse('2026-12-31'));

        $this->assertFalse($state['active']);
        $this->assertFalse($state['snow']);
        $this->assertFalse($state['lights']);
        $this->assertSame('', $state['greeting'], 'Унтраалттай үед мэндчилгээ ч гарахгүй.');
    }

    public function test_on_mode_ignores_the_schedule(): void
    {
        SeasonalTheme::save(['mode' => 'on', 'snow' => false, 'lights' => true, 'greeting' => 'Мэнд']);

        $state = SeasonalTheme::state(Carbon::parse('2026-07-04'));

        $this->assertTrue($state['active']);
        $this->assertFalse($state['snow'], 'Цасыг тусад нь унтраах боломжтой.');
        $this->assertTrue($state['lights']);
    }

    public function test_an_admin_can_save_the_settings(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->patch('/admin/seasonal-theme', [
                'mode' => 'on',
                'snow' => true,
                'lights' => false,
                'greeting' => 'Шинэ жилийн мэнд!',
            ])
            ->assertRedirect();

        $saved = SeasonalTheme::all();

        $this->assertSame('on', $saved['mode']);
        $this->assertTrue($saved['snow']);
        $this->assertFalse($saved['lights']);
        $this->assertSame('Шинэ жилийн мэнд!', $saved['greeting']);
    }

    public function test_an_ordinary_user_cannot_change_it(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $this->actingAs($user)
            ->patch('/admin/seasonal-theme', ['mode' => 'on'])
            ->assertForbidden();
    }

    public function test_an_unknown_mode_is_refused(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->patch('/admin/seasonal-theme', ['mode' => 'сайхан'])
            ->assertSessionHasErrors('mode');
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

    public function test_the_logo_wears_a_hat_only_while_the_theme_is_on(): void
    {
        $layout = file_get_contents(resource_path('js/Layouts/AuthenticatedLayout.vue'));

        $this->assertMatchesRegularExpression(
            '/<SantaHat v-if="seasonal\.active" \/>/',
            $layout,
            'Малгай зөвхөн шинэ жилийн төрх асаалттай үед гарна.'
        );

        $hat = file_get_contents(resource_path('js/Components/SantaHat.vue'));
        $this->assertStringContainsString('aria-hidden="true"', $hat);
        $this->assertStringContainsString('pointer-events-none', $hat);
    }
}
