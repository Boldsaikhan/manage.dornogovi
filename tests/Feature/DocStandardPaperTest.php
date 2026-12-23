<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DocumentStandardCatalog;
use App\Support\DocumentStandardPapers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Бичиг хэргийн стандартыг цаасан дээр зураглаж харуулна.
 */
class DocStandardPaperTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        DocumentStandardCatalog::sync();

        return User::factory()->create(['is_admin' => true]);
    }

    public function test_every_official_standard_has_a_paper(): void
    {
        $this->admin();

        $missing = \App\Models\DocumentStandard::query()
            ->where('is_official', true)
            ->pluck('slug')
            ->reject(fn (string $slug) => DocumentStandardPapers::forSlug($slug) !== null)
            ->all();

        $this->assertSame([], $missing, 'Зураглалгүй стандарт үлдсэн байна.');
    }

    public function test_the_index_hands_the_paper_to_the_page(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('doc-standards.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('standards', function ($rows) {
                    $rows = collect($rows);

                    return $rows->isNotEmpty()
                        && $rows->every(fn ($row) => array_key_exists('paper', $row));
                }));
    }

    public function test_the_sheets_carry_real_iso_sizes(): void
    {
        $paper = DocumentStandardPapers::forSlug('page-unit');

        $sizes = collect($paper['sheets'])
            ->map(fn (array $sheet) => $sheet['width_mm'].'x'.$sheet['height_mm'])
            ->all();

        $this->assertSame(['210x297', '148x210', '297x420'], $sizes);
    }

    /**
     * Журам миллиметр заагаагүй тул зураглал нь схем гэж тэмдэглэгдэнэ.
     */
    public function test_a_schematic_paper_says_so(): void
    {
        $letter = DocumentStandardPapers::forSlug('official-letter');

        $this->assertFalse($letter['exact']);
        $this->assertStringContainsString('заагаагүй', $letter['note']);

        // Эргэлтийн нэгжийг журам тоогоор заасан.
        $this->assertTrue(DocumentStandardPapers::forSlug('page-unit')['exact']);
    }

    public function test_every_zone_names_its_clause(): void
    {
        foreach (DocumentStandardPapers::all() as $slug => $definition) {
            $paper = DocumentStandardPapers::forSlug($slug);

            foreach ($paper['sheets'] as $sheet) {
                $this->assertNotSame([], $sheet['zones'], $slug.' — бүрдэлгүй хуудас.');

                foreach ($sheet['zones'] as $zone) {
                    $this->assertNotEmpty($zone['clause'] ?? '', $slug.' — заалт дутуу.');
                    $this->assertNotEmpty($zone['label'] ?? '', $slug.' — нэр дутуу.');
                }
            }
        }
    }
}
