<?php

namespace App\Console\Commands;

use App\Models\Archive;
use App\Support\ArchiveCaseIndex;
use Illuminate\Console\Command;

/**
 * Архивын мөрүүдийн хэлтсийг нөхнө.
 *
 * Эх сурвалж нь зөвхөн бүртгэлд аль хэдийн байгаа өгөгдөл:
 *   байнгын  — Word маягтын бүлгийн гарчиг («section»)
 *   ХХНЖ     — хэргийн индексийн эхний хоёр орон («04/17» → 04)
 *
 * Хаанаас ч танигдахгүй мөрийг хоосон үлдээнэ — таавар хийхгүй.
 *
 *   php artisan archives:fill-unit
 *   php artisan archives:fill-unit --write
 */
class FillArchiveUnit extends Command
{
    protected $signature = 'archives:fill-unit
        {--scope=* : Зөвхөн энэ хэсгүүдийг (bainga, tur, hhnj, arhivlasan)}
        {--write : Үгүй бол зөвхөн тоог харуулна}';

    protected $description = 'Архивын хэлтсийн баганыг бүлгийн гарчиг, индексээс нөхнө.';

    public function handle(): int
    {
        $write = (bool) $this->option('write');
        $scopes = $this->option('scope') ?: ['bainga', 'tur', 'hhnj', 'arhivlasan'];

        $filled = 0;
        $missed = 0;
        $unknown = [];
        $tally = [];

        Archive::query()
            ->whereIn('scope', $scopes)
            ->whereNull('unit')
            ->chunkById(500, function ($rows) use ($write, &$filled, &$missed, &$unknown, &$tally) {
                foreach ($rows as $row) {
                    // Индекс нь илүү тодорхой тул эхлээд түүнийг үзнэ.
                    $code = ArchiveCaseIndex::unitFor($row->index_code)
                        ?? ArchiveCaseIndex::unitFor($row->unit)
                        ?? ArchiveCaseIndex::unitFor($row->section);

                    if ($code === null) {
                        $missed++;
                        $text = trim((string) $row->section);

                        if ($text !== '') {
                            $unknown[$text] = ($unknown[$text] ?? 0) + 1;
                        }

                        continue;
                    }

                    if ($write) {
                        $row->forceFill(['unit' => $code])->saveQuietly();
                    }

                    $filled++;
                    $key = $row->scope.' '.$code;
                    $tally[$key] = ($tally[$key] ?? 0) + 1;
                }
            });

        ksort($tally);

        foreach ($tally as $key => $count) {
            [$scope, $code] = explode(' ', $key);
            $this->line(sprintf('  %-10s %s  %-5d %s', $scope, $code, $count, ArchiveCaseIndex::unitName($code)));
        }

        if ($unknown !== []) {
            arsort($unknown);
            $this->newLine();
            $this->comment('Танигдаагүй бүлгийн гарчиг:');

            foreach (array_slice($unknown, 0, 15, true) as $text => $count) {
                $this->line(sprintf('  %-5d %s', $count, $text));
            }
        }

        $this->newLine();
        $this->info(($write ? 'Нөхсөн ' : 'Нөхөх байсан ').$filled.' мөр, хоосон үлдэх '.$missed.' мөр.');

        if (! $write) {
            $this->comment('Бодитоор бичихийн тулд --write нэмнэ үү.');
        }

        return self::SUCCESS;
    }
}
