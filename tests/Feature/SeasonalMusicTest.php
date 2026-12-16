<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\SeasonalTheme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Шинэ жилийн дуу.
 *
 * Админ YouTube-ийн холбоос тавина. Систем түүнээс бичлэгийн дугаарыг
 * салгаж авна — бүтэн холбоосыг хэвээр нь хадгалвал жагсаалт, цагийн
 * тэмдэг зэрэг нь тоглуулагчийг эвддэг.
 */
class SeasonalMusicTest extends TestCase
{
    use RefreshDatabase;

    public static function linkProvider(): array
    {
        return [
            'бүтэн холбоос' => ['https://www.youtube.com/watch?v=clf-hOmQQ5U&list=RD8vdXR_igALU&index=2', 'clf-hOmQQ5U'],
            'богино холбоос' => ['https://youtu.be/clf-hOmQQ5U?t=30', 'clf-hOmQQ5U'],
            'embed' => ['https://www.youtube-nocookie.com/embed/clf-hOmQQ5U', 'clf-hOmQQ5U'],
            'зөвхөн дугаар' => ['clf-hOmQQ5U', 'clf-hOmQQ5U'],
            'хоосон' => ['', ''],
            'өөр сайт' => ['https://example.com/song.mp3', ''],
        ];
    }

    /** @dataProvider linkProvider */
    public function test_it_reads_the_video_from_a_link(string $given, string $expected): void
    {
        $this->assertSame($expected, SeasonalTheme::videoId($given));
    }

    public function test_an_admin_sets_the_song(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->patch(route('admin.seasonal-theme.update'), [
                'mode' => 'on',
                'snow' => true,
                'trim' => 'lights',
                'hat' => true,
                'greeting' => 'Сайн байна уу',
                'music' => 'https://www.youtube.com/watch?v=clf-hOmQQ5U&list=RD8vdXR_igALU',
            ])
            ->assertRedirect();

        $this->assertSame('clf-hOmQQ5U', SeasonalTheme::all()['music']);
    }

    public function test_an_unreadable_link_is_refused(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->patch(route('admin.seasonal-theme.update'), [
                'mode' => 'on',
                'trim' => 'lights',
                'music' => 'https://example.com/song.mp3',
            ])
            ->assertSessionHasErrors('music');
    }

    public function test_the_song_is_silent_outside_the_season(): void
    {
        SeasonalTheme::save([
            'mode' => 'off',
            'trim' => 'lights',
            'music' => 'clf-hOmQQ5U',
        ]);

        $this->assertSame('', SeasonalTheme::state()['music'], 'Унтраасан үед дуу гарч байна.');
    }

    public function test_the_player_starts_muted(): void
    {
        $component = file_get_contents(resource_path('js/Components/SeasonalMusic.vue'));

        // Хөтөч дуутай автомат тоглуулалтыг хориглодог — чимээгүй эхлэхгүй
        // бол огт эхлэхгүй.
        $this->assertStringContainsString("mute: '1'", $component);
        $this->assertStringContainsString("autoplay: '1'", $component);
        $this->assertStringContainsString("command('unMute')", $component);
    }

    public function test_the_player_is_allowed_by_the_security_rules(): void
    {
        $middleware = file_get_contents(app_path('Http/Middleware/SecurityHeaders.php'));

        $this->assertStringContainsString(
            'https://www.youtube-nocookie.com',
            $middleware,
            'Хатуу горимд шилжихэд дуу чимээгүй болно.',
        );
    }
}
