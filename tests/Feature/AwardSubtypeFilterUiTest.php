<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Төрлийг дээд талын товчоор биш, баганын сонголтоор шүүнэ.
 */
class AwardSubtypeFilterUiTest extends TestCase
{
    private function page(): string
    {
        return file_get_contents(resource_path('js/Pages/Modules/Awards.vue'));
    }

    public function test_the_pill_row_is_gone(): void
    {
        $page = $this->page();

        $this->assertStringNotContainsString('switchSubtype', $page);
    }

    public function test_the_type_column_filters_with_a_select(): void
    {
        $page = $this->page();

        $this->assertStringContainsString("v-else-if=\"col.input === 'subtype'\"", $page);
    }

    public function test_the_import_dialog_picks_the_type(): void
    {
        $page = $this->page();

        // Төрөл солиход файлыг дахин уншина.
        $this->assertStringContainsString('const importSubtype = ref(', $page);
        $this->assertStringContainsString('@change="runImportPreview"', $page);
        $this->assertStringContainsString('subtype: importSubtype.value || null', $page);
    }
}
