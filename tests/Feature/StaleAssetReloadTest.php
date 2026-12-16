<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Шинэчлэлт гарсны дараа хөтөчид үлдсэн хуучин хуудас өөрөө сэргэнэ.
 *
 * Эс тэгвээс хайлт хийх, хуудас солиход сервер 409 буцааж, хэрэглэгчид
 * «юу ч болохгүй байна» гэж харагддаг.
 */
class StaleAssetReloadTest extends TestCase
{
    private function layout(): string
    {
        return (string) file_get_contents(resource_path('js/Layouts/AuthenticatedLayout.vue'));
    }

    public function test_a_version_mismatch_reloads_the_page(): void
    {
        $layout = $this->layout();

        $this->assertStringContainsString("router.on('invalid', onVersionMismatch)", $layout);
        $this->assertMatchesRegularExpression('/onVersionMismatch[\s\S]{0,900}window\.location\.reload\(\)/', $layout);
    }

    public function test_the_reload_cannot_loop(): void
    {
        $layout = $this->layout();

        // Нэг минутад нэг л удаа оролдоно.
        $this->assertMatchesRegularExpression('/onVersionMismatch[\s\S]{0,600}60000/', $layout);
    }
}
