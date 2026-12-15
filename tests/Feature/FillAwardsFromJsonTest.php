<?php

namespace Tests\Feature;

use App\Console\Commands\FillAwardsFromJson;
use App\Models\Award;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * JSON-оос бүртгэлтэй мөрүүдийн хоосон талбарыг гүйцээх.
 */
class FillAwardsFromJsonTest extends TestCase
{
    use RefreshDatabase;

    private string $path = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = storage_path('framework/testing/state-high-fill.json');

        if (! is_dir(dirname($this->path))) {
            mkdir(dirname($this->path), 0777, true);
        }

        file_put_contents($this->path, json_encode([
            'category' => 'state_high',
            'entries' => [
                [
                    'year' => 2026,
                    'surname' => 'Жишээ',
                    'given_name' => 'Нэгдүгээр',
                    'register_no' => 'АА90010111',
                    'position' => 'Сумын малчин',
                    'address' => 'Эрдэнэ сум',
                    'profession' => 'Малчин',
                    'nominated_award' => 'АГО',
                ],
            ],
        ], JSON_UNESCAPED_UNICODE));
    }

    protected function tearDown(): void
    {
        @unlink($this->path);

        parent::tearDown();
    }

    private function fill(array $options = []): void
    {
        Artisan::call(FillAwardsFromJson::class, ['--file' => $this->path] + $options);
    }

    public function test_empty_fields_are_completed(): void
    {
        $award = Award::create([
            'category' => 'state_high',
            'year' => 2026,
            'surname' => 'Жишээ',
            'given_name' => 'Нэгдүгээр',
            'register_no' => 'АА90010111',
        ]);

        $this->fill(['--write' => true]);

        $award->refresh();
        $this->assertSame('Сумын малчин', $award->position);
        $this->assertSame('Эрдэнэ сум', $award->address);
        $this->assertSame('Малчин', $award->profession);
        $this->assertSame('Алтан гадас одон', $award->nominated_award);
    }

    public function test_a_written_value_is_kept(): void
    {
        $award = Award::create([
            'category' => 'state_high',
            'year' => 2026,
            'surname' => 'Жишээ',
            'given_name' => 'Нэгдүгээр',
            'register_no' => 'АА90010111',
            'profession' => 'Багш',
        ]);

        $this->fill(['--write' => true]);

        $this->assertSame('Багш', $award->fresh()->profession);
    }

    public function test_nobody_new_is_added(): void
    {
        $this->fill(['--write' => true]);

        $this->assertSame(0, Award::query()->count());
    }

    public function test_without_write_nothing_changes(): void
    {
        $award = Award::create([
            'category' => 'state_high',
            'year' => 2026,
            'surname' => 'Жишээ',
            'given_name' => 'Нэгдүгээр',
            'register_no' => 'АА90010111',
        ]);

        $this->fill();

        $this->assertNull($award->fresh()->position);
    }
}
