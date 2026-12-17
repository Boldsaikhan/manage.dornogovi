<?php

namespace Tests\Feature;

use App\Models\Archive;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArchiveRegisterTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    public function test_the_page_offers_the_four_sections(): void
    {
        $response = $this->actingAs($this->admin())->get('/modules/archives');

        $response->assertOk();
        $tabs = collect($response->viewData('page')['props']['scopeTabs']);

        $this->assertSame(
            ['bainga', 'tur', 'hhnj', 'arhivlasan'],
            $tabs->pluck('value')->all(),
        );
        $this->assertSame(
            ['Байнгын баримт', 'Түр баримт', 'ХХНЖ', 'Архивласан'],
            $tabs->pluck('label')->all(),
        );
    }

    public function test_sections_keep_their_rows_apart(): void
    {
        Archive::create(['scope' => 'bainga', 'title' => 'Байнгынх']);
        Archive::create(['scope' => 'tur', 'title' => 'Түрийнх']);

        $props = $this->actingAs($this->admin())
            ->get('/modules/archives?scope=tur')
            ->viewData('page')['props'];

        $this->assertSame(['Түрийнх'], collect($props['rows'])->pluck('title')->all());
    }

    public function test_each_section_shows_its_own_columns(): void
    {
        $user = $this->admin();

        $bainga = $this->actingAs($user)->get('/modules/archives?scope=bainga')
            ->viewData('page')['props']['columns'];
        $hhnj = $this->actingAs($user)->get('/modules/archives?scope=hhnj')
            ->viewData('page')['props']['columns'];

        $this->assertNotContains('index_code', collect($bainga)->pluck('key')->all());
        $this->assertContains('index_code', collect($hhnj)->pluck('key')->all());
        $this->assertContains('retention_digital', collect($hhnj)->pluck('key')->all());
    }

    public function test_a_new_row_lands_in_the_section_being_viewed(): void
    {
        $this->actingAs($this->admin())
            ->post('/modules/archives?scope=hhnj', [
                'scope' => 'hhnj',
                'title' => 'Шинэ хэрэг',
                'index_code' => '01/99',
            ])
            ->assertRedirect();

        $this->assertSame('hhnj', Archive::firstWhere('title', 'Шинэ хэрэг')?->scope);
    }

    public function test_an_unknown_section_falls_back_to_the_default(): void
    {
        $props = $this->actingAs($this->admin())
            ->get('/modules/archives?scope=baihgui')
            ->viewData('page')['props'];

        $this->assertSame('bainga', $props['activeScope']);
    }
}
