<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Импортын цонхноос оноо бичиж өгнө.
 *
 * Хуудасны оны жагсаалтад бүртгэлтэй он л гардаг тул хуучин оны
 * бүртгэлийг оруулах өөр арга байхгүй байв.
 */
class AwardImportYearTest extends TestCase
{
    use RefreshDatabase;

    public function test_rows_land_in_the_year_the_import_asked_for(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->post(route('awards.import.store'), [
            'tab' => 'governor_honor',
            'subtype' => 'juukh',
            'year' => 2021,
            'entries' => [
                ['surname' => 'Жишээ', 'given_name' => 'Нэгдүгээр'],
            ],
        ])->assertRedirect();

        $award = Award::query()->sole();

        $this->assertSame(2021, (int) $award->year);
        $this->assertSame('juukh', $award->subtype);
    }

    public function test_the_import_dialog_offers_a_year_field(): void
    {
        $page = file_get_contents(resource_path('js/Pages/Modules/Awards.vue'));

        $this->assertStringContainsString('const importYear = ref(', $page);
        $this->assertStringContainsString('year: Number(importYear.value)', $page);
    }
}
