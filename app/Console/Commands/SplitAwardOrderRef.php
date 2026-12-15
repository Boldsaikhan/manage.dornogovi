<?php

namespace App\Console\Commands;

use App\Models\Award;
use App\Support\DecreeReference;
use Illuminate\Console\Command;

/**
 * «Захирамжийн огноо, дугаар» нэг нүднээс огноог нь салгаж авна.
 *
 *   php artisan awards:split-order-ref
 *   php artisan awards:split-order-ref --write
 *
 * Текстэд байгаа огноог л «Захирамжийн огноо» багана руу бичнэ —
 * байхгүй бол хоосон үлдээнэ, огноо зохиохгүй.
 *
 * Огноо олдсон мөрийн дугаарын нүдийг цэвэр дугаараар нь (А/74)
 * солино; огноогүй мөрийг огт хөндөхгүй.
 */
class SplitAwardOrderRef extends Command
{
    protected $signature = 'awards:split-order-ref
                            {--category=governor_honor : Аль таб}
                            {--write : Үнэхээр бичих (үгүй бол зөвхөн тоог харуулна)}';

    protected $description = 'Захирамжийн огноог тусдаа багана руу салгах';

    public function handle(): int
    {
        $write = (bool) $this->option('write');
        $dated = 0;
        $tidied = 0;
        $untouched = 0;

        Award::query()
            ->where('category', (string) $this->option('category'))
            ->whereNotNull('order_ref')
            ->where('order_ref', '!=', '')
            ->whereNull('award_date')
            ->chunkById(500, function ($awards) use ($write, &$dated, &$tidied, &$untouched) {
                foreach ($awards as $award) {
                    $parsed = DecreeReference::parse($award->order_ref);

                    if ($parsed['date'] === null) {
                        $untouched++;

                        continue;
                    }

                    $dated++;

                    if ($parsed['number'] !== null && $parsed['number'] !== $award->order_ref) {
                        $tidied++;
                    }

                    if ($write) {
                        $award->award_date = $parsed['date'];
                        $award->order_ref = $parsed['number'] ?? $award->order_ref;
                        $award->save();
                    }
                }
            });

        $this->info(sprintf(
            '%s огноо %d мөрөнд, дугаарыг нь цэгцэлсэн %d. Огноо олдоогүй %d мөрийг хөндөөгүй.',
            $write ? 'Бичсэн' : 'Бичих байсан',
            $dated,
            $tidied,
            $untouched,
        ));

        if (! $write) {
            $this->comment('Юу ч бичээгүй. Бодитоор хийхийн тулд --write нэмнэ үү.');
        }

        return self::SUCCESS;
    }
}
