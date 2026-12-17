<?php

namespace Tests\Feature;

use App\Models\Archive;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImportArchiveRegisterTest extends TestCase
{
    use RefreshDatabase;

    private function jsonFile(array $entries): string
    {
        $path = sys_get_temp_dir().'/arhiv-'.uniqid().'.json';
        file_put_contents($path, json_encode(['entries' => $entries], JSON_UNESCAPED_UNICODE));

        return $path;
    }

    public function test_it_only_counts_without_write(): void
    {
        $path = $this->jsonFile([['scope' => 'bainga', 'title' => 'Нэг']]);

        $this->artisan('archives:import', ['--json' => $path])->assertSuccessful();

        $this->assertSame(0, Archive::count());
        unlink($path);
    }

    public function test_it_imports_and_never_doubles_a_row(): void
    {
        $path = $this->jsonFile([
            ['scope' => 'bainga', 'title' => 'Нэг', 'period' => '2020', 'page_count' => 5],
            ['scope' => 'hhnj', 'title' => 'Хоёр', 'index_code' => '01/01'],
            // Яг ижил мөр хоёр удаа орсон ч нэг л удаа бүртгэгдэнэ.
            ['scope' => 'bainga', 'title' => 'Нэг', 'period' => '2020', 'page_count' => 5],
        ]);

        $this->artisan('archives:import', ['--json' => $path, '--write' => true])->assertSuccessful();
        $this->assertSame(2, Archive::count());

        // Дахин ажиллуулахад шинэ мөр нэмэгдэхгүй.
        $this->artisan('archives:import', ['--json' => $path, '--write' => true])->assertSuccessful();
        $this->assertSame(2, Archive::count());

        $this->assertSame('01/01', Archive::firstWhere('title', 'Хоёр')?->index_code);
        unlink($path);
    }

    public function test_two_units_with_the_same_title_both_arrive(): void
    {
        // Жинхэнэ бүртгэлд гарчиг, хугацаа нь ижил боловч д/д, хуудасны
        // тоогоор ялгагдах хоёр өөр хадгаламжийн нэгж байдаг.
        $path = $this->jsonFile([
            ['scope' => 'bainga', 'title' => 'Сумдын төсөв', 'period' => '2021', 'row_no' => '417', 'page_count' => 248],
            ['scope' => 'bainga', 'title' => 'Сумдын төсөв', 'period' => '2021', 'row_no' => '418', 'page_count' => 250],
        ]);

        $this->artisan('archives:import', ['--json' => $path, '--write' => true])->assertSuccessful();

        $this->assertSame(2, Archive::count());
        $this->assertSame([248, 250], Archive::orderBy('page_count')->pluck('page_count')->all());
        unlink($path);
    }

    public function test_a_long_title_is_kept_whole(): void
    {
        $long = str_repeat('Хадгаламжийн нэгжийн гарчиг. ', 20);
        $path = $this->jsonFile([['scope' => 'bainga', 'title' => $long]]);

        $this->artisan('archives:import', ['--json' => $path, '--write' => true])->assertSuccessful();

        $this->assertSame($long, Archive::first()?->title);
        unlink($path);
    }

    public function test_allow_duplicates_inserts_every_row(): void
    {
        // Маягтад яг ижил хоёр мөр байвал хоёуланг нь оруулах хэрэгтэй үе бий.
        $path = $this->jsonFile([
            ['scope' => 'bainga', 'title' => 'Мэдээнүүд', 'period' => '2022'],
            ['scope' => 'bainga', 'title' => 'Мэдээнүүд', 'period' => '2022'],
        ]);

        $this->artisan('archives:import', ['--json' => $path, '--write' => true, '--allow-duplicates' => true])
            ->assertSuccessful();

        $this->assertSame(2, Archive::count());
        unlink($path);
    }

    public function test_a_missing_file_fails_loudly(): void
    {
        $this->artisan('archives:import', ['--json' => '/baihgui/arhiv.json'])->assertFailed();
    }
}
