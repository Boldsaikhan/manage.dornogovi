<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Холбосон системүүд ширээний програмд хавчуурга болж гарна.
 *
 * Хөтчөөр ороход хажуугийн цэсээрээ үлдэнэ — эс бөгөөс тэд хаанаас ч
 * нээгдэхгүй болно.
 */
class DesktopBookmarkBarTest extends TestCase
{
    private function read(string $path): string
    {
        return (string) file_get_contents(base_path($path));
    }

    public function test_хуудас_нь_жагсаалтаа_програмд_дамжуулна(): void
    {
        $layout = $this->read('resources/js/Layouts/AuthenticatedLayout.vue');

        $this->assertStringContainsString('window.manageDesktop.setBookmarks(list)', $layout);
        $this->assertStringContainsString('watch(linkedSystems, pushBookmarks', $layout);
    }

    public function test_хавчуурга_дэмждэг_програм_дээр_л_цэсийг_нууна(): void
    {
        $layout = $this->read('resources/js/Layouts/AuthenticatedLayout.vue');

        // Зөвхөн чадварыг нь шалгана — хуучин хувилбарт цэс нь үлдэнэ.
        $this->assertStringContainsString(
            "typeof window.manageDesktop?.setBookmarks === 'function'",
            $layout,
        );
        $this->assertStringContainsString(
            '! linkedSystems.value.length || inDesktopApp.value',
            $layout,
        );
    }

    public function test_програм_нь_зөвхөн_системийн_хуудсаас_хавчуурга_авна(): void
    {
        $main = $this->read('desktop-app/src/main.js');

        $this->assertStringContainsString("ipcMain.handle('md:bookmarks'", $main);
        // Гадны сайт хуурамч хавчуурга тавьж чадахгүй.
        $this->assertStringContainsString('isSiteUrl(event.sender.getURL())', $main);
        // Хаяг бүр http/https байх ёстой.
        $this->assertStringContainsString('isWebUrl(item.url)', $main);
    }

    public function test_хавчуурга_байвал_толгой_өндөрсөнө(): void
    {
        $main = $this->read('desktop-app/src/main.js');

        $this->assertStringContainsString('const BASE_BAR_HEIGHT = 74;', $main);
        $this->assertStringContainsString('const BOOKMARK_ROW_HEIGHT = 32;', $main);
        $this->assertStringContainsString(
            'barHeight = BASE_BAR_HEIGHT + (bookmarks.length ? BOOKMARK_ROW_HEIGHT : 0);',
            $main,
        );
        // Хуучин тогтмолыг хаа нэгтээ орхиогүй эсэх.
        $this->assertStringNotContainsString('TAB_BAR_HEIGHT', $main);
    }

    public function test_нэг_систем_нэг_табд_нээгдэнэ(): void
    {
        $main = $this->read('desktop-app/src/main.js');

        /*
         * Табын одоогийн хаягтай тулгаж болохгүй — нэвтрэлтийн явцад
         * хаяг нь өөрчлөгддөг тул ижил хавчуурга хоёр таб нээж,
         * Keycloak «Cookie олдсонгүй» гэж унадаг.
         */
        $this->assertStringContainsString(
            "tabs.find((tab) => ! tab.home && tab.openedWith === target)",
            $main,
        );
        $this->assertStringNotContainsString(
            'tabs.find((tab) => tab.view.webContents.getURL() === target)',
            $main,
        );

        // Нэвтрэлт явж байхад хоёр дахийг эхлүүлэхгүй.
        $this->assertStringContainsString('Эхлээд энэ нэвтрэлтээ дуусгана уу.', $main);

        // Нэвтрэлтэд гацсан табыг дахин эхлүүлнэ.
        $this->assertStringContainsString(
            "host === SITE_HOST || isSsoHost(host)",
            $main,
        );
    }

    public function test_хавчуурга_дарахад_табд_нээгдэнэ(): void
    {
        $this->assertStringContainsString("ipcMain.on('tabs:open'", $this->read('desktop-app/src/main.js'));
        $this->assertStringContainsString("tabs:open", $this->read('desktop-app/src/preload-tabs.js'));
        $this->assertStringContainsString('window.mdTabs.open(item.url)', $this->read('desktop-app/src/tabs.html'));
    }
}
