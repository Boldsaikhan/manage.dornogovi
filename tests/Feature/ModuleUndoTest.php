<?php

namespace Tests\Feature;

use App\Models\Archive;
use App\Models\AuditLog;
use App\Models\PhoneDirectoryEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Хийсэн үйлдлээ буцаах, дахин хийх.
 */
class ModuleUndoTest extends TestCase
{
    use RefreshDatabase;

    private function manager(string $name = 'Б.Одгэрэл'): User
    {
        $user = User::factory()->create(['name' => $name]);
        $this->grantModule($user, 'archives', 'manage');

        return $user;
    }

    private function edit(User $user, Archive $row, string $value): void
    {
        $this->actingAs($user)
            ->post(route('modules.field', ['module' => 'archives', 'id' => $row->id]), [
                'field' => 'title',
                'value' => $value,
                'scope' => 'hhnj',
            ])
            ->assertRedirect();
    }

    public function test_нүдний_засварыг_буцаана(): void
    {
        $user = $this->manager();
        $row = Archive::create(['scope' => 'hhnj', 'title' => 'Хуучин']);

        $this->edit($user, $row, 'Шинэ');
        $this->assertSame('Шинэ', $row->refresh()->title);

        $this->actingAs($user)
            ->post(route('modules.undo', 'archives'))
            ->assertRedirect();

        $this->assertSame('Хуучин', $row->refresh()->title);
    }

    public function test_буцаасныг_дахин_хийнэ(): void
    {
        $user = $this->manager();
        $row = Archive::create(['scope' => 'hhnj', 'title' => 'Хуучин']);

        $this->edit($user, $row, 'Шинэ');
        $this->actingAs($user)->post(route('modules.undo', 'archives'));
        $this->assertSame('Хуучин', $row->refresh()->title);

        $this->actingAs($user)->post(route('modules.redo', 'archives'))->assertRedirect();

        $this->assertSame('Шинэ', $row->refresh()->title);
    }

    public function test_хэд_хэдэн_засварыг_дарааллаар_нь_буцаана(): void
    {
        $user = $this->manager();
        $row = Archive::create(['scope' => 'hhnj', 'title' => 'Нэг']);

        $this->edit($user, $row, 'Хоёр');
        $this->edit($user, $row, 'Гурав');

        $this->actingAs($user)->post(route('modules.undo', 'archives'));
        $this->assertSame('Хоёр', $row->refresh()->title);

        $this->actingAs($user)->post(route('modules.undo', 'archives'));
        $this->assertSame('Нэг', $row->refresh()->title);
    }

    public function test_устгасан_мөрийг_буцаахад_сэргэнэ(): void
    {
        $user = $this->manager();
        $row = Archive::create(['scope' => 'hhnj', 'title' => 'Устах мөр', 'index_code' => '01/77']);
        $id = $row->id;

        $this->actingAs($user)
            ->delete(route('modules.destroy', ['module' => 'archives', 'id' => $id]))
            ->assertRedirect();

        $this->assertNull(Archive::find($id));

        $this->actingAs($user)->post(route('modules.undo', 'archives'))->assertRedirect();

        $back = Archive::find($id);
        $this->assertNotNull($back);
        $this->assertSame('Устах мөр', $back->title);
        $this->assertSame('01/77', $back->index_code);
    }

    public function test_шинээр_нэмсэн_мөрийг_буцаахад_устана(): void
    {
        $user = $this->manager();

        $this->actingAs($user)
            ->post(route('modules.store', 'archives'), ['scope' => 'hhnj', 'title' => 'Шинэ хэрэг'])
            ->assertRedirect();

        $row = Archive::query()->latest('id')->firstOrFail();

        $this->actingAs($user)->post(route('modules.undo', 'archives'))->assertRedirect();

        $this->assertNull(Archive::find($row->id));
    }

    public function test_бусдын_үйлдлийг_буцаахгүй(): void
    {
        $other = $this->manager('Н.Түмэннаст');
        $mine = $this->manager();

        $row = Archive::create(['scope' => 'hhnj', 'title' => 'Хуучин']);
        $this->edit($other, $row, 'Бусдын засвар');

        $this->actingAs($mine)
            ->post(route('modules.undo', 'archives'))
            ->assertRedirect();

        $this->assertSame('Бусдын засвар', $row->refresh()->title);
    }

    public function test_шинэ_засвар_хийвэл_дахих_боломжгүй(): void
    {
        $user = $this->manager();
        $row = Archive::create(['scope' => 'hhnj', 'title' => 'Нэг']);

        $this->edit($user, $row, 'Хоёр');
        $this->actingAs($user)->post(route('modules.undo', 'archives'));
        $this->edit($user, $row, 'Гурав');

        $this->actingAs($user)->post(route('modules.redo', 'archives'));

        $this->assertSame('Гурав', $row->refresh()->title);
    }

    public function test_хамааралтай_эрхтэй_хүн_бусдын_мөрийг_буцаахгүй(): void
    {
        $user = User::factory()->create(['name' => 'Н.Түмэннаст']);
        PhoneDirectoryEntry::create([
            'org_name' => 'Аймгийн Засаг даргын Тамгын газар',
            'person_name' => 'Н.Түмэннаст',
            'position' => 'Ерөнхий нягтлан бодогч',
        ]);
        $this->grantModule($user, 'archives', 'manage_own');

        $row = Archive::create(['scope' => 'hhnj', 'title' => 'Бусдынх', 'responsible_name' => 'Б.Одгэрэл']);

        // Эрх нь солигдсон мэт лог үлдээнэ — буцаахдаа эрхийг нь дахин шалгана.
        AuditLog::query()->create([
            'user_id' => $user->id,
            'model_type' => 'archives',
            'model_id' => $row->id,
            'action' => 'updated',
            'label' => 'Бусдынх',
            'changes' => ['Гарчиг' => ['field' => 'title', 'from' => 'Хуучин', 'to' => 'Бусдынх']],
            'created_at' => now(),
        ]);

        $this->actingAs($user)->post(route('modules.undo', 'archives'))->assertRedirect();

        $this->assertSame('Бусдынх', $row->refresh()->title);
    }

    public function test_эрхгүй_хэрэглэгч_буцааж_чадахгүй(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('modules.undo', 'archives'))
            ->assertForbidden();
    }

    public function test_хуудас_нь_товчны_төлвийг_дамжуулна(): void
    {
        $user = $this->manager();
        $row = Archive::create(['scope' => 'hhnj', 'title' => 'Хуучин']);

        $this->actingAs($user)
            ->get(route('archives.index', ['scope' => 'hhnj']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('undoState.can_undo', false)
                ->where('undoState.can_redo', false));

        $this->edit($user, $row, 'Шинэ');

        $this->actingAs($user)
            ->get(route('archives.index', ['scope' => 'hhnj']))
            ->assertInertia(function (AssertableInertia $page) {
                $state = $page->toArray()['props']['undoState'];

                $this->assertTrue($state['can_undo']);
                $this->assertStringContainsString('Засварласан', $state['undo_label']);
            });
    }
}
