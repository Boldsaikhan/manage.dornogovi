<?php

namespace App\Console\Commands;

use App\Models\Award;
use App\Models\User;
use App\Support\MongolianRegister;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * «АЗД шагнал — өргөмжлөл, жуух» бүртгэлийг JSON-оос оруулна.
 *
 *   php artisan awards:import-governor-honor
 *   php artisan awards:import-governor-honor --dry-run
 *
 * JSON-г `scripts/build_governor_honor_awards.php` бэлдэнэ.
 *
 * Байгаа мөрийг давхардуулахгүй: он, төрөл, регистр (регистргүй бол
 * овог нэр) гурвын хослолоор шалгана. Тийм учраас дахин ажиллуулахад
 * аюулгүй — юу ч устгахгүй, зөвхөн дутууг нэмнэ.
 */
class ImportGovernorHonorAwards extends Command
{
    protected $signature = 'awards:import-governor-honor
                            {--file= : JSON замыг гараар заах}
                            {--year= : Зөвхөн энэ оны мөрүүд}
                            {--subtype= : orgomjol эсвэл juukh}
                            {--dry-run : Юу ч бичихгүй, зөвхөн тоог харуулах}';

    protected $description = 'Өргөмжлөл, жуухын бүртгэлийг JSON-оос оруулах';

    public function handle(): int
    {
        $path = (string) ($this->option('file')
            ?: database_path('data/governor_honor_awards.json'));

        if (! is_file($path)) {
            $this->error("JSON олдсонгүй: {$path}");

            return self::FAILURE;
        }

        $payload = json_decode((string) file_get_contents($path), true);

        if (! is_array($payload) || ! is_array($payload['entries'] ?? null)) {
            $this->error('JSON бүтэц буруу.');

            return self::FAILURE;
        }

        $year = $this->option('year') !== null && $this->option('year') !== ''
            ? (int) $this->option('year')
            : null;
        $subtype = (string) ($this->option('subtype') ?? '');
        $dry = (bool) $this->option('dry-run');

        $entries = array_values(array_filter(
            $payload['entries'],
            fn ($entry) => is_array($entry)
                && ($year === null || (int) ($entry['year'] ?? 0) === $year)
                && ($subtype === '' || (string) ($entry['subtype'] ?? '') === $subtype),
        ));

        if ($entries === []) {
            $this->warn('Оруулах мөр алга.');

            return self::SUCCESS;
        }

        $author = User::query()->where('is_admin', true)->orderBy('id')->value('id');
        $created = 0;
        $skipped = 0;

        /*
         * Эх бүртгэлд нэг хүн хоёр удаа бичигдсэн тохиолдол бий
         * (жишээ нь «захирамж давхардаж гарсан»). Тиймээс ганцаарчлан
         * биш, хослол тус бүрээр тоолж, дутуу хэсгийг нь нөхнө —
         * ингэснээр эх файлтайгаа яг тэнцэж, дахин ажиллуулахад
         * давхардахгүй.
         */
        $groups = [];

        foreach ($entries as $entry) {
            $groups[$this->key($entry)][] = $entry;
        }

        DB::transaction(function () use ($groups, $author, $dry, &$created, &$skipped) {
            foreach ($groups as $rows) {
                $have = $this->countExisting($rows[0]);
                $missing = max(0, count($rows) - $have);
                $skipped += count($rows) - $missing;

                for ($i = 0; $i < $missing; $i++) {
                    if (! $dry) {
                        Award::query()->create($this->row($rows[$i], $author));
                    }

                    $created++;
                }
            }
        });

        $this->info(sprintf(
            '%s %d мөр, давхардсан %d мөрийг алгаслаа.',
            $dry ? 'Оруулах байсан' : 'Нэмэгдсэн',
            $created,
            $skipped,
        ));

        return self::SUCCESS;
    }

    /** Он, төрөл, хүнээр ялгах түлхүүр. @param  array<string, mixed>  $entry */
    private function key(array $entry): string
    {
        return implode('|', [
            (int) ($entry['year'] ?? 0),
            (string) ($entry['subtype'] ?? ''),
            $this->register($entry) ?? '',
            (string) ($entry['surname'] ?? ''),
            (string) ($entry['given_name'] ?? ''),
        ]);
    }

    /** Ийм хүн бүртгэлд хэдэн удаа байгаа вэ. @param  array<string, mixed>  $entry */
    private function countExisting(array $entry): int
    {
        $query = Award::query()
            ->where('category', 'governor_honor')
            ->where('subtype', (string) ($entry['subtype'] ?? ''))
            ->where('year', (int) ($entry['year'] ?? 0));

        $register = $this->register($entry);

        /*
         * Зөвхөн регистрээр хайж болохгүй: эх бүртгэлд нэг регистрийн
         * дугаар хоёр өөр хүнд бичигдсэн алдаа бий. Нэртэй нь хамт
         * шалгаж байж жинхэнэ давхардлыг л алгасна.
         */
        if ($register !== null) {
            $query->where('register_no', $register);
        }

        foreach (['surname', 'given_name'] as $field) {
            $value = trim((string) ($entry[$field] ?? ''));

            // Хоосон утга нь өгөгдлийн санд NULL-аар хадгалагддаг.
            $value === ''
                ? $query->whereNull($field)
                : $query->where($field, $value);
        }

        return $query->count();
    }

    /**
     * Хадгалагдах хэлбэрийн регистр — хайхдаа ч ийм хэлбэрээр хайна.
     *
     * @param  array<string, mixed>  $entry
     */
    private function register(array $entry): ?string
    {
        $raw = trim((string) ($entry['register_no'] ?? ''));

        if ($raw === '') {
            return null;
        }

        $parsed = MongolianRegister::parse($raw, (int) ($entry['year'] ?? date('Y')));

        return $parsed['register'] ?? $raw;
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private function row(array $entry, ?int $author): array
    {
        $year = (int) ($entry['year'] ?? date('Y'));
        $register = $this->register($entry);
        $parsed = $register === null ? null : MongolianRegister::parse($register, $year);

        return [
            'category' => 'governor_honor',
            'subtype' => $entry['subtype'] ?? null,
            'year' => $year,
            'surname' => $entry['surname'] ?? null,
            'given_name' => $entry['given_name'] ?? null,
            'register_no' => $register,
            'age' => $parsed['age'] ?? null,
            'gender' => $parsed['gender'] ?? null,
            'work_sector' => $entry['work_sector'] ?? null,
            'job_title' => $entry['job_title'] ?? null,
            'total_years' => $entry['total_years'] ?? null,
            'position_years' => $entry['position_years'] ?? null,
            'order_ref' => $entry['order_ref'] ?? null,
            'award_note' => $entry['award_note'] ?? null,
            'created_by' => $author,
        ];
    }
}
