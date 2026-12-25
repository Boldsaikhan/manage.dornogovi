<?php

namespace Tests\Feature;

use App\Http\Controllers\DesktopAppController;
use App\Support\DesktopRelease;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Суусан програм шинэчлэлтээ өөрөө олж, татаж, шалгаж чаддаг байх ёстой.
 *
 * Үүнд серверээс хувилбар, хэмжээ, sha256 гурвыг нь зөв өгөх хэрэгтэй —
 * sha256 байхгүй бол програм татсан файлаа баталгаажуулж чадахгүй.
 */
class DesktopAutoUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_хувилбарын_хариу_sha256_агуулна(): void
    {
        $this->getJson('/desktop/version')
            ->assertOk()
            ->assertJsonStructure([
                'version', 'force', 'notes', 'url', 'size', 'available', 'sha256', 'built_at',
            ]);
    }

    public function test_build_ийн_бичсэн_sha256_нь_суулгацтайгаа_таарна(): void
    {
        $manifest = DesktopAppController::bundledManifest();
        $installer = DesktopAppController::bundledPath();

        if ($manifest['sha256'] === '') {
            $this->markTestSkipped('version.json нь sha256-гүй хуучин хэлбэртэй байна.');
        }

        $this->assertFileExists($installer);
        $this->assertSame(
            hash_file('sha256', $installer),
            $manifest['sha256'],
            'version.json-ы sha256 нь суулгацтайгаа таарахгүй байна — шинэчлэлт татсан файлаа няцаана.',
        );
        $this->assertSame((int) filesize($installer), $manifest['size']);
    }

    public function test_админ_тэмдэглэл_бичээгүй_бол_build_ийнхийг_харуулна(): void
    {
        DesktopRelease::save(['version' => '', 'force' => false, 'notes' => '']);

        $bundled = DesktopAppController::bundledManifest();

        if (! DesktopAppController::servingBundled() || $bundled['notes'] === '') {
            $this->markTestSkipped('Кодтой хамт ирсэн суулгац тэмдэглэлгүй байна.');
        }

        $this->assertSame($bundled['notes'], DesktopRelease::manifest()['notes']);
    }

    public function test_гаргах_скрипт_нь_нэг_тушаалаар_ажиллана(): void
    {
        $package = json_decode((string) file_get_contents(base_path('desktop-app/package.json')), true);

        $this->assertArrayHasKey('release', $package['scripts'] ?? [], 'npm run release байх ёстой.');
        $this->assertFileExists(base_path('desktop-app/scripts/release.js'));
    }

    public function test_лого_нь_үргэлж_нүүр_хуудас_руу_аваачна(): void
    {
        $tabs = (string) file_get_contents(base_path('desktop-app/src/tabs.html'));
        $preload = (string) file_get_contents(base_path('desktop-app/src/preload-tabs.js'));
        $main = (string) file_get_contents(base_path('desktop-app/src/main.js'));

        // Лого нь табын мөрөнд байнга байна.
        $this->assertStringContainsString('id="brand"', $tabs);
        $this->assertStringContainsString('src="logo.png"', $tabs);
        $this->assertStringContainsString('window.mdTabs.home()', $tabs);

        $this->assertStringContainsString("tabs:home", $preload);
        $this->assertStringContainsString("ipcMain.on('tabs:home'", $main);
        $this->assertStringContainsString('loadURL(SITE_URL)', $main);

        // Лого нь суулгацтай хамт явна.
        $this->assertFileExists(base_path('desktop-app/src/logo.png'));
    }

    public function test_програм_ардаа_татаж_хаагдахад_суулгадаг_байх(): void
    {
        $updater = (string) file_get_contents(base_path('desktop-app/src/updater.js'));
        $main = (string) file_get_contents(base_path('desktop-app/src/main.js'));

        $this->assertStringContainsString('installPendingOnQuit', $updater);
        $this->assertStringContainsString("startDownload({ quiet: true })", $updater);
        $this->assertStringContainsString('sha256Of(target) !== pending.sha256', $updater);

        $this->assertStringContainsString("app.on('before-quit'", $main);
        $this->assertStringContainsString('installPendingOnQuit()', $main);
        $this->assertStringContainsString('20 * 60 * 1000', $main);
    }
}
