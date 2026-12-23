<?php

namespace App\Console\Commands;

use App\Models\Archive;
use App\Models\PhoneDirectoryEntry;
use App\Support\ResponsibleSplitter;
use Illuminate\Console\Command;

/**
 * ХХНЖ-ийн «Хариуцах албан тушаалтан» баганыг хоёр болгон салгана.
 *
 * Байгаа бичлэгийг албан тушаал, овог нэр болгож хуваана. Нэрийг
 * утасны жагсаалттай тулгаж, тасарсан бичлэгийг нь зөв болгоно.
 */
class SplitArchiveResponsible extends Command
{
    protected $signature = 'archives:split-responsible {--write : Өөрчлөлтийг хадгална}';

    protected $description = 'Архивын хариуцагчийн албан тушаал, нэрийг тусад нь салгана.';

    public function handle(): int
    {
        $directory = PhoneDirectoryEntry::query()
            ->whereNotNull('person_name')
            ->pluck('person_name')
            ->all();

        $write = (bool) $this->option('write');
        $changed = 0;
        $named = 0;

        Archive::query()
            ->whereNotNull('responsible')
            ->where('responsible', '<>', '')
            ->where(function ($query) {
                $query->whereNull('responsible_name')->orWhere('responsible_name', '');
            })
            ->chunkById(200, function ($rows) use ($directory, $write, &$changed, &$named) {
                foreach ($rows as $row) {
                    $split = ResponsibleSplitter::split((string) $row->responsible, $directory);

                    if ($split['name'] === '') {
                        continue;
                    }

                    $changed++;
                    $named++;

                    if ($write) {
                        $row->update([
                            'responsible' => $split['position'] !== '' ? $split['position'] : null,
                            'responsible_name' => $split['name'],
                        ]);
                    }
                }
            });

        $this->info($write
            ? "Салгасан: {$changed} мөр, нэр олдсон: {$named}."
            : "Салгах мөр: {$changed} (хуурай ажиллагаа — --write өгнө үү).");

        return self::SUCCESS;
    }
}
