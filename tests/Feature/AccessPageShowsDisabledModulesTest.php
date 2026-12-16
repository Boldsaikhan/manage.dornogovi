<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ModuleAccess;
use App\Support\ModuleVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Хандах эрхийн хуудас.
 *
 * Системийн тохиргооноос хаасан цэсэнд эрх өгөөд ч хэрэглэгч түүнийг
 * харахгүй. Хуудас түүнийг тэмдэглээгүй бол админ эрхээ өгөөд «яагаад
 * гарахгүй байна» гэж эргэлздэг тул заавал харуулна.
 */
class AccessPageShowsDisabledModulesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    public function test_the_page_marks_a_globally_closed_module(): void
    {
        ModuleVisibility::setDisabled(['plans']);

        $modules = $this->actingAs($this->admin())
            ->get(route('admin.users.index'))
            ->assertOk()
            ->viewData('page')['props']['modules'];

        $byKey = collect($modules)->keyBy('key');

        $this->assertTrue($byKey['plans']['disabled'], 'Хаасан цэс тэмдэглэгдсэнгүй.');
        $this->assertFalse($byKey['decrees']['disabled'], 'Нээлттэй цэс хаалттай гэж тэмдэглэгдлээ.');
    }

    public function test_nothing_is_marked_when_every_module_is_open(): void
    {
        ModuleVisibility::setDisabled([]);

        $modules = $this->actingAs($this->admin())
            ->get(route('admin.users.index'))
            ->assertOk()
            ->viewData('page')['props']['modules'];

        foreach ($modules as $module) {
            $this->assertFalse($module['disabled'], "{$module['key']} буруугаар хаалттай гэж гарлаа.");
        }
    }

    public function test_a_closed_module_never_reaches_the_menu(): void
    {
        ModuleVisibility::setDisabled(['plans']);

        $keys = collect(ModuleAccess::navFor($this->admin()))
            ->flatMap(fn (array $group) => array_column($group['items'], 'key'));

        $this->assertNotContains('plans', $keys, 'Хаасан цэс админд гарч байна.');

        // Бусад нь бүгд хэвээрээ — хаалт нэгээс олныг унагаахгүй.
        $expected = collect(config('modules.items'))
            ->pluck('key')
            ->reject(fn (string $key) => $key === 'plans');

        foreach ($expected as $key) {
            $this->assertContains($key, $keys, "{$key} цэс алга болжээ.");
        }
    }
}
