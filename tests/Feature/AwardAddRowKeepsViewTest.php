<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Шинэ мөр нэмэхэд хэрэглэгчийн үзэж байсан мэдээлэл алга болохгүй.
 */
class AwardAddRowKeepsViewTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    private function seedRows(): void
    {
        Award::query()->create([
            'category' => 'governor_honor', 'subtype' => 'juukh',
            'year' => 2026, 'surname' => 'Нэг', 'given_name' => 'Жуухтан',
        ]);
        Award::query()->create([
            'category' => 'governor_honor', 'subtype' => 'orgomjol',
            'year' => 2026, 'surname' => 'Хоёр', 'given_name' => 'Өргөмжлөлтөн',
        ]);
    }

    public function test_the_subtype_query_value_no_longer_hides_rows(): void
    {
        $this->seedRows();

        $rows = $this->actingAs($this->admin())
            ->get('/modules/awards?tab=governor_honor&year=2026&subtype=orgomjol')
            ->viewData('page')['props']['rows'];

        $this->assertCount(2, $rows, 'Хаягийн subtype утга жагсаалтыг хумихаа болих ёстой.');
    }

    public function test_adding_a_row_returns_to_the_same_view(): void
    {
        $this->seedRows();

        $this->actingAs($this->admin())
            ->post('/modules/awards?tab=governor_honor&year=2026&f[subtype_label]=Жуух', [
                'category' => 'governor_honor',
                'subtype' => 'juukh',
                'year' => 2026,
            ])
            ->assertRedirectContains('f%5Bsubtype_label%5D=%D0%96%D1%83%D1%83%D1%85')
            ->assertRedirectContains('year=2026');
    }

    public function test_the_new_row_is_visible_under_the_active_filter(): void
    {
        $this->seedRows();
        $admin = $this->admin();

        $redirect = $this->actingAs($admin)
            ->post('/modules/awards?tab=governor_honor&year=2026&f[subtype_label]=Жуух', [
                'category' => 'governor_honor',
                'subtype' => 'juukh',
                'year' => 2026,
            ])
            ->headers->get('Location');

        $rows = $this->actingAs($admin)->get($redirect)->viewData('page')['props']['rows'];

        $this->assertCount(2, $rows, 'Шүүлт нь хэвээр, шинэ мөр нь дээр нь нэмэгдэх ёстой.');
        $this->assertNull($rows[0]['surname'], 'Шинэ хоосон мөр эхэнд байна.');
    }

    public function test_deleting_a_row_returns_to_the_same_view(): void
    {
        $this->seedRows();
        $id = Award::query()->where('subtype', 'juukh')->value('id');

        $this->actingAs($this->admin())
            ->delete("/modules/awards/{$id}?tab=governor_honor&year=2026&f[subtype_label]=Жуух")
            ->assertRedirectContains('f%5Bsubtype_label%5D=%D0%96%D1%83%D1%83%D1%85');
    }
}
