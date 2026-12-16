<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Шинэчлэлтийн дараа хуучин хуудас өөрөө сэргэнэ.
 *
 * Хуудас бүр өөрийн JS хэсэгтэй бөгөөд шинэчлэлт гармагц нэр нь
 * өөрчлөгддөг. Хуучин хэсгийг серверээс устгавал удаан нээлттэй
 * байсан цонх шинэ цэс рүү орохдоо 404 авч чимээгүй зогсдог —
 * хэрэглэгчид «дарахад юу ч болохгүй» гэж харагдана.
 */
class StaleBuildRecoveryTest extends TestCase
{
    private function app_js(): string
    {
        return (string) file_get_contents(resource_path('js/app.js'));
    }

    private function deployScript(): string
    {
        return (string) file_get_contents(base_path('deploy/auto-update.sh'));
    }

    public function test_a_missing_chunk_reloads_the_page(): void
    {
        $js = $this->app_js();

        $this->assertStringContainsString("window.addEventListener('vite:preloadError'", $js);
        $this->assertMatchesRegularExpression('/resolvePageComponent\([\s\S]{0,200}\)\.catch\(/', $js);
        $this->assertMatchesRegularExpression('/reloadForNewBuild[\s\S]{0,700}window\.location\.reload\(\)/', $js);
    }

    public function test_the_reload_cannot_loop(): void
    {
        $this->assertMatchesRegularExpression('/reloadForNewBuild[\s\S]{0,400}30_000/', $this->app_js());
    }

    /** Deploy нь хуучин хэсгүүдийг устгахгүй — нээлттэй хуудас ажилласаар байна. */
    public function test_the_deploy_keeps_the_previous_assets(): void
    {
        $deploy = $this->deployScript();

        $this->assertStringContainsString("--exclude 'public/build'", $deploy);
        $this->assertMatchesRegularExpression(
            '/rsync -a \\\\\s*\n\s*"\$\{SRC_DIR\}\/public\/build\/" "\$\{WEB_ROOT\}\/public\/build\/"/',
            $deploy,
        );
    }

    /** Хуучин хэсгүүд хязгааргүй хуримтлахгүй. */
    public function test_old_assets_are_pruned(): void
    {
        $this->assertMatchesRegularExpression(
            '/find "\$\{WEB_ROOT\}\/public\/build\/assets".*-mtime \+14 -delete/',
            $this->deployScript(),
        );
    }
}
