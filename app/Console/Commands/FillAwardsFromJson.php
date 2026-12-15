<?php

namespace App\Console\Commands;

use App\Support\AwardImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Бэлдсэн JSON-оос бүртгэлтэй мөрүүдийн хоосон талбарыг гүйцээнэ.
 *
 *   php artisan awards:fill-from-json --file=... --category=state_high
 *   php artisan awards:fill-from-json --file=... --write
 *
 * Шинэ хүн нэмэхгүй, бичигдсэн утгыг дарж бичихгүй. Файл дахь хүнийг
 * регистрээр, эс бөгөөс овог нэрээр нь системд байгаатай тулгана.
 */
class FillAwardsFromJson extends Command
{
    protected $signature = 'awards:fill-from-json
                            {--file= : JSON-ийн зам}
                            {--category=state_high : Аль таб}
                            {--write : Үнэхээр бичих (үгүй бол зөвхөн тоог харуулна)}
                            {--show-missing : Системд олдоогүй нэрсийг жагсаах}';

    protected $description = 'JSON-оос бүртгэлтэй шагналын мөрүүдийг гүйцээх';

    public function handle(AwardImporter $importer): int
    {
        $path = (string) $this->option('file');

        if (! is_file($path)) {
            $this->error("JSON олдсонгүй: {$path}");

            return self::FAILURE;
        }

        $payload = json_decode((string) file_get_contents($path), true);

        if (! is_array($payload) || ! is_array($payload['entries'] ?? null)) {
            $this->error('JSON бүтэц буруу.');

            return self::FAILURE;
        }

        $write = (bool) $this->option('write');

        $result = DB::transaction(fn () => $importer->fill(
            $payload['entries'],
            ['category' => (string) $this->option('category')],
            ! $write,
        ));

        $this->info(sprintf(
            '%s %d мөр, өөрчлөлтгүй %d, системд олдоогүй %d.',
            $write ? 'Гүйцээсэн' : 'Гүйцээх байсан',
            $result['filled'],
            $result['skipped'],
            $result['missing'],
        ));

        if ($this->option('show-missing')) {
            foreach (array_slice($result['unmatched'], 0, 50) as $name) {
                $this->line('  олдсонгүй: '.$name);
            }
        }

        if (! $write) {
            $this->comment('Юу ч бичээгүй. Бодитоор хийхийн тулд --write нэмнэ үү.');
        }

        return self::SUCCESS;
    }
}
