<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * «Төлөв» баганыг бичиж биш, сонгож шүүнэ.
 */
class AwardStatusFilterTest extends TestCase
{
    use RefreshDatabase;

    private function award(array $attributes = []): Award
    {
        return Award::create(array_merge([
            'category' => 'state_high',
            'year' => 2026,
            'surname' => 'Жишээ',
        ], $attributes));
    }

    /** @return list<string> */
    private function names(string $status): array
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $response = $this->actingAs($admin)->get(route('awards.index', [
            'tab' => 'state_high',
            'year' => 'all',
            'f' => ['received_status' => $status],
        ]))->assertOk();

        return array_column($response->viewData('page')['props']['rows'], 'given_name');
    }

    public function test_the_column_offers_both_states(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $response = $this->actingAs($admin)
            ->get(route('awards.index', ['tab' => 'state_high']))
            ->assertOk();

        $columns = collect($response->viewData('page')['props']['columns'])
            ->keyBy('key');

        $this->assertSame(['авсан', 'аваагүй'], $columns['received_status']['filter_options']);
    }

    public function test_picking_received_shows_only_those(): void
    {
        $this->award(['given_name' => 'Авсан', 'received_award' => 'Алтан гадас одон']);
        $this->award(['given_name' => 'Аваагүй']);

        $this->assertSame(['Авсан'], $this->names('авсан'));
    }

    public function test_picking_not_received_shows_only_those(): void
    {
        $this->award(['given_name' => 'Авсан', 'received_award' => 'Алтан гадас одон']);
        $this->award(['given_name' => 'Аваагүй']);

        $this->assertSame(['Аваагүй'], $this->names('аваагүй'));
    }
}
