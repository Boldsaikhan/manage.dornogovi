<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Ширээний програмын толгойн мөр.
 *
 * Лого нь үргэлж нүүр хуудас руу аваачна, хаяг нь хулгана аваачихад л
 * гарна, хавчуургын мөр байхгүй — холбосон системүүд хажуугийн цэсэнд
 * байдаг тул давхардуулахгүй.
 */
class DesktopTabBarTest extends TestCase
{
    private function read(string $path): string
    {
        return (string) file_get_contents(base_path($path));
    }

    public function test_хаяг_нь_хулганаар_гарна(): void
    {
        $tabs = $this->read('desktop-app/src/tabs.html');
        $main = $this->read('desktop-app/src/main.js');

        // Байнга зай эзэлдэг хаягийн мөр байхгүй.
        $this->assertStringNotContainsString('row--address', $tabs);

        // Таб, лого дээр хулгана аваачихад гарна.
        $this->assertStringContainsString('const watchLink = (node, url) =>', $tabs);
        $this->assertStringContainsString('watchLink(node, tab.url)', $tabs);

        // Таб бүрийн хаягийг програм дамжуулна.
        $this->assertStringContainsString('url: tab.view.webContents.getURL(),', $main);
        $this->assertStringContainsString('const BASE_BAR_HEIGHT = 42;', $main);
    }

    public function test_хавчуургын_мөр_байхгүй(): void
    {
        foreach (['tabs.html', 'main.js', 'preload.js', 'preload-tabs.js'] as $file) {
            $source = $this->read('desktop-app/src/'.$file);

            $this->assertStringNotContainsString('bookmark', $source, $file.': хавчуургын код үлдсэн байна.');
            $this->assertStringNotContainsString('Холбосон системүүд', $source, $file.': хавчуургын мөр үлдсэн байна.');
        }

        $this->assertStringNotContainsString(
            'setBookmarks',
            $this->read('resources/js/Layouts/AuthenticatedLayout.vue'),
        );
    }

    public function test_холбосон_системүүд_цэсэнд_үлдэнэ(): void
    {
        $layout = $this->read('resources/js/Layouts/AuthenticatedLayout.vue');

        $this->assertStringContainsString("type: 'linked-systems'", $layout);
        $this->assertStringContainsString('if (! linkedSystems.value.length) {', $layout);
    }

    public function test_цонхны_товчнууд_толгойн_дотор_байна(): void
    {
        $main = $this->read('desktop-app/src/main.js');
        $tabs = $this->read('desktop-app/src/tabs.html');
        $preload = $this->read('desktop-app/src/preload-tabs.js');

        // Windows-ийн титмийн давхарга биш — өөрсдөө зурна.
        $this->assertStringContainsString('frame: false,', $main);
        $this->assertStringNotContainsString('titleBarOverlay: {', $main);

        foreach (['win:minimize', 'win:maximize', 'win:close'] as $channel) {
            $this->assertStringContainsString("ipcMain.on('".$channel."'", $main);
            $this->assertStringContainsString($channel, $preload);
        }

        // Томсгосон үед дүрс нь солигдоно.
        $this->assertStringContainsString("win.on('maximize', tellMaximized);", $main);
        $this->assertStringContainsString('body.maximized .winbtn--max .restore', $tabs);
    }

    public function test_шинэчлэлт_гарсныг_тэмдэг_нь_анхааруулна(): void
    {
        $tabs = $this->read('desktop-app/src/tabs.html');
        $main = $this->read('desktop-app/src/main.js');

        // Улбар шар болж, цэг нь анивчина.
        $this->assertStringContainsString('.version.fresh', $tabs);
        $this->assertStringContainsString('@keyframes blink', $tabs);
        $this->assertStringContainsString("update.classList.add('fresh')", $tabs);

        // Толгой дахин ачаалсан ч анхааруулга алдагдахгүй.
        $this->assertStringContainsString('let readyVersion', $main);
        $this->assertStringContainsString("send('tabs:update-ready', readyVersion)", $main);
    }

    public function test_лого_нь_нүүр_хуудас_руу_аваачна(): void
    {
        $this->assertStringContainsString('window.mdTabs.home()', $this->read('desktop-app/src/tabs.html'));
        $this->assertStringContainsString("ipcMain.on('tabs:home'", $this->read('desktop-app/src/main.js'));
        $this->assertFileExists(base_path('desktop-app/src/logo.png'));
    }
}
