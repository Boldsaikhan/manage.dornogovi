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

        foreach (array_chunk($entries, 500) as $chunk) {
            foreach ($chunk as $entry) {
                if ($this->exists($entry)) {
                    $skipped++;

                    continue;
                }

                if ($write) {
                    Archive::create($this->attributes($entry));
                }

                $added++;
                $scope = $entry['scope'] ?? '?';
                $byScope[$scope] = ($byScope[$scope] ?? 0) + 1;
            }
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
     * Нэг мөр хоёр удаа орохоос сэргийлнэ.
     *
     * @param  array<string, mixed>  $entry
     */
    private function exists(array $entry): bool
    {
        return Archive::query()
            ->where('scope', $entry['scope'] ?? '')
            ->where('title', $entry['title'] ?? '')
            ->where('period', $entry['period'] ?? '')
            ->where('index_code', $entry['index_code'] ?? '')
            ->exists();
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
