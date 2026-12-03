<?php

namespace Tests\Feature;

use App\Console\Commands\ImportGovernorHonorAwards;
use App\Models\Award;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Өргөмжлөл, жуухын бүртгэлийг JSON-оос оруулах тушаал.
 *
 * Жинхэнэ бүртгэл нь регистрийн дугаартай тул агуулахад ордоггүй —
 * энд ижил бүтэцтэй жишиг өгөгдлөөр механизмыг шалгана.
 */
class GovernorHonorAwardImportTest extends TestCase
{
    use RefreshDatabase;

    private string $path = '';

    protected function setUp(): void
    {
        parent::setUp();

        User::factory()->create(['is_admin' => true]);

        $this->path = storage_path('framework/testing/governor-honor.json');

        if (! is_dir(dirname($this->path))) {
            mkdir(dirname($this->path), 0777, true);
        }

        file_put_contents($this->path, json_encode([
            'category' => 'governor_honor',
            'entries' => [
                [
                    'year' => 2025, 'subtype' => 'orgomjol',
                    'surname' => 'Жишээ', 'given_name' => 'Нэгдүгээр',
                    'register_no' => 'АА90010111', 'work_sector' => 'Хөдөө, аж ахуй',
                    'job_title' => 'Сумын малчин', 'total_years' => '29',
                    'order_ref' => 'А/137',
                ],
                [
                    'year' => 2025, 'subtype' => 'juukh',
                    'surname' => 'Жишээ', 'given_name' => 'Хоёрдугаар',
                    'register_no' => 'АА90010122', 'order_ref' => 'А137',
                ],
                // Эх бүртгэлд давхардсан мөр — хоёулаа орох ёстой.
                [
                    'year' => 2024, 'subtype' => 'juukh',
                    'surname' => 'Жишээ', 'given_name' => 'Гуравдугаар',
                ],
                [
                    'year' => 2024, 'subtype' => 'juukh',
                    'surname' => 'Жишээ', 'given_name' => 'Гуравдугаар',
                ],
                // Нэртэйгээ зөрсөн ижил регистр — өөр хүн гэж үзнэ.
                [
                    'year' => 2023, 'subtype' => 'juukh',
                    'surname' => 'Жишээ', 'given_name' => 'Дөрөвдүгээр',
                    'register_no' => 'АА90010133',
                ],
                [
                    'year' => 2023, 'subtype' => 'juukh',
                    'surname' => 'Жишээ', 'given_name' => 'Тавдугаар',
                    'register_no' => 'АА90010133',
                ],
            ],
        ], JSON_UNESCAPED_UNICODE));
    }

    protected function tearDown(): void
    {
        @unlink($this->path);

        parent::tearDown();
    }

    private function import(array $options = []): void
    {
        Artisan::call(ImportGovernorHonorAwards::class, ['--file' => $this->path] + $options);
    }

    public function test_every_row_lands_in_the_governor_honor_tab(): void
    {
        $this->import();

        $this->assertSame(6, Award::query()->where('category', 'governor_honor')->count());
        $this->assertSame(1, Award::query()->where('subtype', 'orgomjol')->count());
        $this->assertSame(5, Award::query()->where('subtype', 'juukh')->count());
    }

    public function test_the_register_number_fills_in_age_and_gender(): void
    {
        $this->import(['--year' => 2025, '--subtype' => 'orgomjol']);

        $award = Award::query()->sole();

        $this->assertSame('Нэгдүгээр', $award->given_name);
        $this->assertSame('А/137', $award->order_ref);
        $this->assertNotNull($award->age);
        $this->assertNotNull($award->gender);
    }

    public function test_a_row_the_source_repeats_is_kept_twice(): void
    {
        $this->import(['--year' => 2024]);

        $this->assertSame(2, Award::query()->where('given_name', 'Гуравдугаар')->count());
    }

    public function test_one_register_on_two_people_stays_two_people(): void
    {
        $this->import(['--year' => 2023]);

        $this->assertSame(2, Award::query()->where('register_no', 'АА90010133')->count());
    }

    public function test_running_twice_adds_nothing(): void
    {
        $this->import();
        $this->import();

        $this->assertSame(6, Award::query()->count());
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        $this->import(['--dry-run' => true]);

        $this->assertSame(0, Award::query()->count());
    }
}
