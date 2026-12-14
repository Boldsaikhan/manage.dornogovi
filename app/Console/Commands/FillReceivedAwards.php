<?php

namespace App\Console\Commands;

use App\Models\Award;
use App\Support\AwardNameNormalizer;
use App\Support\DocxTableReader;
use App\Support\MongolianRegister;
use App\Support\TabularFileReader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Шагнал гардуулах жагсаалтаас «Авсан шагнал» баганыг бөглөнө.
 *
 *   php artisan awards:fill-received --dir=file/turiindeed
 *   php artisan awards:fill-received --dir=file/turiindeed --write
 *
 * Жагсаалтад байгаа хүнийг системд байгаа бүртгэлтэй нь регистрээр,
 * эс бөгөөс овог нэрээр нь тулгана. **Шинэ хүн нэмэхгүй** — зөвхөн
 * одоо байгаа мөрийн хоосон «Шагналын төрөл»-ийг бөглөнө.
 *
 * Аюулгүйн үүднээс анхдагчаар юу ч бичихгүй: `--write` өгөх хүртэл
 * зөвхөн тоо, жишээг харуулна.
 */
class FillReceivedAwards extends Command
{
    protected $signature = 'awards:fill-received
                            {--dir=file/turiindeed : Жагсаалтын файлууд байгаа хавтас}
                            {--category=state_high : Аль таб руу тулгах}
                            {--write : Үнэхээр бичих (үгүй бол зөвхөн харуулна)}
                            {--force : Бөглөгдсөн шагналыг ч дарж бичих}';

    protected $description = 'Шагнал гардуулах жагсаалтаас «Авсан шагнал»-ыг бөглөх';

    public function handle(TabularFileReader $reader, DocxTableReader $docx, AwardNameNormalizer $names): int
    {
        $dir = (string) $this->option('dir');

        if (! is_dir($dir)) {
            $this->error("Хавтас олдсонгүй: {$dir}");

            return self::FAILURE;
        }

        $people = [];

        foreach ($this->files($dir) as $file) {
            $found = $this->readFile($file, $reader, $docx);
            $people = array_merge($people, $found);

            $this->line(sprintf('  %-52s %d хүн', mb_substr(basename($file), 0, 52), count($found)));
        }

        if ($people === []) {
            $this->warn('Жагсаалт олдсонгүй.');

            return self::SUCCESS;
        }

        $filled = 0;
        $already = 0;
        $missing = [];

        DB::transaction(function () use ($people, $names, &$filled, &$already, &$missing) {
            foreach ($people as $person) {
                $award = $this->match($person);

                if ($award === null) {
                    $missing[] = $person['full_name'];

                    continue;
                }

                if (trim((string) $award->received_award) !== '' && ! $this->option('force')) {
                    $already++;

                    continue;
                }

                $filled++;

                if ($this->option('write')) {
                    $award->received_award = $names->canonicalize($person['award']);
                    $award->save();
                }
            }
        });

        $this->newLine();
        $this->info(sprintf(
            '%s %d мөр, аль хэдийн бөглөгдсөн %d, системд олдоогүй %d.',
            $this->option('write') ? 'Бөглөсөн' : 'Бөглөх байсан',
            $filled,
            $already,
            count($missing),
        ));

        foreach (array_slice($missing, 0, 15) as $name) {
            $this->line('  олдсонгүй: '.$name);
        }

        if (! $this->option('write')) {
            $this->comment('Юу ч бичээгүй. Бодитоор хийхийн тулд --write нэмнэ үү.');
        }

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function files(string $dir): array
    {
        $files = array_merge(
            glob($dir.'/*.docx') ?: [],
            glob($dir.'/*.xlsx') ?: [],
        );

        sort($files);

        return $files;
    }

    /**
     * Нэг файлаас {овог нэр, регистр, шагнал} гурвалыг түүнэ.
     *
     * @return list<array{full_name: string, register: string, award: string}>
     */
    private function readFile(string $file, TabularFileReader $reader, DocxTableReader $docx): array
    {
        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));

        $tables = $extension === 'docx' || $extension === 'docm'
            ? array_map(static fn (array $section) => $section['rows'], $docx->sections($file))
            : [$reader->rows($file, $extension)];

        $people = [];

        foreach ($tables as $rows) {
            $people = array_merge($people, $this->readTable($rows));
        }

        return $people;
    }

    /**
     * @param  array<int, array<int, string>>  $rows
     * @return list<array{full_name: string, register: string, award: string}>
     */
    private function readTable(array $rows): array
    {
        $header = null;
        $columns = [];

        foreach ($rows as $index => $row) {
            $columns = $this->columnsOf($row);

            if (isset($columns['name'], $columns['award'])) {
                $header = $index;

                break;
            }
        }

        if ($header === null) {
            return [];
        }

        $people = [];

        foreach (array_slice($rows, $header + 1) as $row) {
            $name = $this->clean($row[$columns['name']] ?? '');
            $award = $this->clean($row[$columns['award']] ?? '');

            // Сумын нэр бичсэн тусгаарлах мөр — хүн биш.
            if ($name === '' || $award === '') {
                continue;
            }

            /*
             * «Гавьяат» гэдэг нь төрөл биш, зэрэг. Жинхэнэ нэр нь
             * харьяаллын баганад байдаг: «Монгол улсын хүний гавьяат эмч».
             */
            if (isset($columns['title']) && $this->fold($award) === 'гавьяат') {
                $title = $this->clean($row[$columns['title']] ?? '');

                if (str_contains($this->fold($title), 'гавьяат') || str_contains($this->fold($title), 'гавъяат')) {
                    $award = $title;
                }
            }

            $people[] = [
                'full_name' => $name,
                'register' => isset($columns['register'])
                    ? $this->clean($row[$columns['register']] ?? '')
                    : '',
                'award' => $award,
            ];
        }

        return $people;
    }

    /**
     * Толгой мөрнөөс хэрэгтэй баганыг олно.
     *
     * @param  array<int, string>  $row
     * @return array<string, int>
     */
    private function columnsOf(array $row): array
    {
        $columns = [];

        foreach ($row as $index => $cell) {
            $text = $this->fold($cell);

            if ($text === '') {
                continue;
            }

            if (! isset($columns['name']) && str_contains($text, 'овог')) {
                $columns['name'] = $index;
            }

            if (! isset($columns['register']) && str_contains($text, 'регистр')) {
                $columns['register'] = $index;
            }

            if (! isset($columns['title']) && str_contains($text, 'харьяалал')) {
                $columns['title'] = $index;
            }

            if (! isset($columns['award']) && str_contains($text, 'шагнал')) {
                $columns['award'] = $index;
            }
        }

        return $columns;
    }

    /**
     * Системд байгаа бүртгэлийг олно — эхлээд регистрээр, дараа нь нэрээр.
     *
     * @param  array{full_name: string, register: string, award: string}  $person
     */
    private function match(array $person): ?Award
    {
        $category = (string) $this->option('category');
        $register = trim($person['register']);

        if ($register !== '') {
            $parsed = MongolianRegister::parse($register, (int) date('Y'));
            $value = $parsed['register'] ?? $register;

            $found = Award::query()
                ->where('category', $category)
                ->where('register_no', $value)
                ->orderByDesc('id')
                ->first();

            if ($found !== null) {
                return $found;
            }
        }

        $parts = preg_split('/\s+/u', trim($person['full_name']), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($parts) < 2) {
            return null;
        }

        $given = (string) array_pop($parts);
        $surname = implode(' ', $parts);

        $matches = Award::query()
            ->where('category', $category)
            ->whereRaw('LOWER(surname) = ?', [mb_strtolower($surname)])
            ->whereRaw('LOWER(given_name) = ?', [mb_strtolower($given)])
            ->orderByDesc('id')
            ->get();

        // Нэр давхардсан бол аль нь болох нь тодорхойгүй — гар аргаар шийднэ.
        return $matches->count() === 1 ? $matches->first() : null;
    }

    private function clean(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\n", ' ', $value)));
    }

    private function fold(string $value): string
    {
        return mb_strtolower(trim($value));
    }
}
