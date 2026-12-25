<?php

namespace App\Console\Commands;

use App\Models\ArchiveCaseCatalog;
use Illuminate\Console\Command;

/**
 * ҮЖ-ийн лавлахыг «database/data/archive_case_catalog.json»-оос оруулна.
 *
 * Жагсаалт шинэчлэгдэх бүрд дахин ажиллуулахад хуучин мөрүүд солигдоно.
 */
class ImportArchiveCaseCatalog extends Command
{
    protected $signature = 'archive:import-case-catalog {--path=} {--fresh : Хуучин мөрийг устгаад шинээр оруулна}';

    protected $description = 'Үлгэрчилсэн жагсаалтын лавлахыг оруулна.';

    public function handle(): int
    {
        $path = $this->option('path') ?: database_path('data/archive_case_catalog.json');

        if (! is_file($path)) {
            $this->error('Файл олдсонгүй: '.$path);

            return self::FAILURE;
        }

        $data = json_decode((string) file_get_contents($path), true);
        $entries = $data['entries'] ?? null;

        if (! is_array($entries) || $entries === []) {
            $this->error('Файлд «entries» олдсонгүй.');

            return self::FAILURE;
        }

        if ($this->option('fresh')) {
            ArchiveCaseCatalog::query()->delete();
        }

        $added = 0;
        $updated = 0;

        foreach ($entries as $entry) {
            $title = trim((string) ($entry['title'] ?? ''));

            if ($title === '') {
                continue;
            }

            $values = [
                'section' => trim((string) ($entry['section'] ?? '')) ?: null,
                'retention_paper' => trim((string) ($entry['retention_paper'] ?? '')) ?: null,
                'retention_digital' => trim((string) ($entry['retention_digital'] ?? '')) ?: null,
                'note' => trim((string) ($entry['note'] ?? '')) ?: null,
                'sort_order' => (int) ($entry['sort_order'] ?? 0),
            ];

            $row = ArchiveCaseCatalog::query()
                ->where('item_no', trim((string) ($entry['item_no'] ?? '')) ?: null)
                ->where('sub', trim((string) ($entry['sub'] ?? '')) ?: null)
                ->where('title', $title)
                ->first();

            if ($row) {
                $row->fill($values)->save();
                $updated++;

                continue;
            }

            ArchiveCaseCatalog::query()->create($values + [
                'item_no' => trim((string) ($entry['item_no'] ?? '')) ?: null,
                'sub' => trim((string) ($entry['sub'] ?? '')) ?: null,
                'title' => $title,
            ]);
            $added++;
        }

        $this->info("Нэмсэн: $added   шинэчилсэн: $updated   нийт: ".ArchiveCaseCatalog::query()->count());

        return self::SUCCESS;
    }
}
