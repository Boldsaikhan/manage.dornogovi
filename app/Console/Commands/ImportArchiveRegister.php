<?php

namespace App\Console\Commands;

use App\Models\Archive;
use App\Support\ArchiveRegisterReader;
use Illuminate\Console\Command;

/**
 * Архивын Word бүртгэлийг системд оруулна.
 *
 * Эх өгөгдөл нь Word файл эсвэл түүнээс бэлдсэн JSON байж болно — сервер
 * дээр Word файл байхгүй тул JSON-оор дамжуулна.
 *
 *   php artisan archives:import --source=file/arhiv --dump=storage/app/arhiv.json
 *   php artisan archives:import --json=storage/app/arhiv.json --write
 */
class ImportArchiveRegister extends Command
{
    protected $signature = 'archives:import
        {--source= : Word файлуудын хавтас}
        {--json= : Өмнө нь бэлдсэн JSON}
        {--dump= : Уншсанаа JSON болгож хадгална (өгөгдөлд хүрэхгүй)}
        {--allow-duplicates : Давхардлын шалгалтгүйгээр бүх мөрийг оруулна}
        {--write : Үгүй бол зөвхөн тоог харуулна}';

    protected $description = 'Архивын байнгын, түр, ХХНЖ бүртгэлийг оруулна.';

    public function handle(): int
    {
        $entries = $this->entries();

        if ($entries === []) {
            $this->error('Оруулах мөр олдсонгүй. --source эсвэл --json-оо шалгана уу.');

            return self::FAILURE;
        }

        if ($dump = $this->option('dump')) {
            file_put_contents($dump, json_encode([
                'total' => count($entries),
                'entries' => $entries,
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            $this->info(count($entries).' мөрийг '.$dump.' рүү бичлээ.');

            return self::SUCCESS;
        }

        $write = (bool) $this->option('write');
        $added = 0;
        $skipped = 0;
        $byScope = [];

        // Байгаа мөрүүдийн түлхүүрийг нэг удаа уншина — мөр тутамд асуувал удаан.
        $checkDuplicates = ! $this->option('allow-duplicates');
        $seen = $checkDuplicates ? $this->existingKeys() : [];

        foreach ($entries as $entry) {
            $key = $this->keyOf($entry);

            if ($checkDuplicates && isset($seen[$key])) {
                $skipped++;

                continue;
            }

            $seen[$key] = true;

            if ($write) {
                Archive::create($this->attributes($entry));
            }

            $added++;
            $scope = $entry['scope'] ?? '?';
            $byScope[$scope] = ($byScope[$scope] ?? 0) + 1;
        }

        foreach ($byScope as $scope => $count) {
            $this->line('  '.str_pad($scope, 12).$count);
        }

        $this->info(($write ? 'Орсон ' : 'Орох байсан ').$added.' мөр, давхардсан тул алгассан '.$skipped.' мөр.');

        if (! $write) {
            $this->comment('Бодитоор оруулахын тулд --write нэмнэ үү.');
        }

        return self::SUCCESS;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function entries(): array
    {
        if ($json = $this->option('json')) {
            if (! is_file($json)) {
                $this->error('JSON олдсонгүй: '.$json);

                return [];
            }

            $data = json_decode((string) file_get_contents($json), true);

            return is_array($data['entries'] ?? null) ? $data['entries'] : [];
        }

        $source = (string) ($this->option('source') ?: base_path('file/arhiv'));

        if (! is_dir($source)) {
            $this->error('Хавтас олдсонгүй: '.$source);

            return [];
        }

        return ArchiveRegisterReader::readDirectory($source);
    }

    /**
     * Байгаа бүртгэлийн түлхүүрүүд.
     *
     * @return array<string, true>
     */
    private function existingKeys(): array
    {
        $keys = [];

        Archive::query()
            ->select(['scope', 'index_code', 'title', 'period', 'row_no', 'page_count'])
            ->orderBy('id')
            ->chunk(1000, function ($rows) use (&$keys): void {
                foreach ($rows as $row) {
                    $keys[$this->keyOf([
                        'scope' => $row->scope,
                        'index_code' => $row->index_code,
                        'title' => $row->title,
                        'period' => $row->period,
                        'row_no' => $row->row_no,
                        'page_count' => $row->page_count,
                    ])] = true;
                }
            });

        return $keys;
    }

    /**
     * Нэг мөр хоёр удаа орохоос сэргийлэх түлхүүр.
     *
     * Гарчиг, он цагийн хязгаар нь ижил боловч өөр хадгаламжийн нэгж байж
     * болно — тэднийг д/д болон хуудасны тоогоор нь ялгана.
     *
     * @param  array<string, mixed>  $entry
     */
    private function keyOf(array $entry): string
    {
        return implode('|', [
            trim((string) ($entry['scope'] ?? '')),
            trim((string) ($entry['index_code'] ?? '')),
            trim((string) ($entry['title'] ?? '')),
            trim((string) ($entry['period'] ?? '')),
            trim((string) ($entry['row_no'] ?? '')),
            trim((string) ($entry['page_count'] ?? '')),
        ]);
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private function attributes(array $entry): array
    {
        return [
            'scope' => $entry['scope'] ?? 'bainga',
            'section' => $entry['section'] ?? '',
            'row_no' => $entry['row_no'] ?? '',
            'index_code' => $entry['index_code'] ?? '',
            'title' => $entry['title'] ?? '',
            'period' => $entry['period'] ?? '',
            'page_count' => $entry['page_count'] ?? null,
            'retention' => $entry['retention'] ?? '',
            'retention_digital' => $entry['retention_digital'] ?? '',
            'responsible' => $entry['responsible'] ?? '',
            'note' => $entry['note'] ?? '',
            'year' => $entry['year'] ?? null,
        ];
    }
}
