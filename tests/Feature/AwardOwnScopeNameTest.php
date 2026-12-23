<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\User;
use App\Support\ModuleOwnScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Шагналын «хамааралтай» эрх нь ӨӨР ХҮНИЙ шагналыг харуулахгүй.
 *
 * Овог, нэр тусдаа баганад байдаг тул зөвхөн нэрээр тааруулж болохгүй:
 * «Гунаажав Болдсайхан», «Бархаа Болдсайхан» хоёр нь «Б.Болдсайхан»
 * хэрэглэгчид хоёулаа харагддаг байв.
 */
class AwardOwnScopeNameTest extends TestCase
{
    use RefreshDatabase;

    private function award(string $surname, string $given): Award
    {
        return Award::create([
            'category' => 'state_high',
            'surname' => $surname,
            'given_name' => $given,
        ]);
    }

    /**
     * @return array<int, string>
     */
    private function visibleTo(User $user): array
    {
        $this->grantModule($user, 'awards', 'view_own');
        $user = $user->fresh();

        $query = Award::query();
        ModuleOwnScope::apply($query, $user, 'awards');

        return $query->get()
            ->map(fn (Award $a) => trim($a->surname.' '.$a->given_name))
            ->sort()
            ->values()
            ->all();
    }

    public function test_another_persons_award_is_not_shown(): void
    {
        $user = User::factory()->create(['name' => 'Б.Болдсайхан']);

        $this->award('Гунаажав', 'Болдсайхан');
        $this->award('Бархаа', 'Болдсайхан');

        // Овог нь зөвхөн «Б» гэж мэдэгдэж байгаа тул бүтэн овогтой
        // мөрийг нь тухайн хүн мөн гэж батлах боломжгүй.
        $this->assertSame([], $this->visibleTo($user));
    }

    public function test_the_same_initial_in_both_places_still_matches(): void
    {
        $user = User::factory()->create(['name' => 'Б.Болдсайхан']);

        $mine = $this->award('Б', 'Болдсайхан');
        $this->award('Г', 'Болдсайхан');
        $this->award('Б', 'Батболд');

        $this->assertSame(['Б Болдсайхан'], $this->visibleTo($user));
        $this->assertTrue(ModuleOwnScope::allows($user->fresh(), 'awards', $mine));
    }

    public function test_a_full_surname_on_both_sides_matches(): void
    {
        $user = User::factory()->create(['name' => 'Гунаажав Болдсайхан']);

        $this->award('Гунаажав', 'Болдсайхан');
        $this->award('Гунаажавын', 'Болдсайхан');
        $this->award('Бархаа', 'Болдсайхан');

        $this->assertSame(
            ['Гунаажав Болдсайхан', 'Гунаажавын Болдсайхан'],
            $this->visibleTo($user),
        );
    }

    public function test_a_short_name_kept_in_one_cell_matches(): void
    {
        $user = User::factory()->create(['name' => 'Б.Болдсайхан']);

        $mine = $this->award('', 'Б.Болдсайхан');
        $this->award('', 'Г.Болдсайхан');

        $this->assertSame(['Б.Болдсайхан'], $this->visibleTo($user));
        $this->assertTrue(ModuleOwnScope::allows($user->fresh(), 'awards', $mine));
    }

    public function test_someone_elses_row_cannot_be_reached(): void
    {
        $user = User::factory()->create(['name' => 'Б.Болдсайхан']);
        $this->grantModule($user, 'awards', 'edit_own');

        $theirs = $this->award('Гунаажав', 'Болдсайхан');

        $this->assertFalse(ModuleOwnScope::allows($user->fresh(), 'awards', $theirs));
    }
}
