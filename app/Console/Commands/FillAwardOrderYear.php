<?php

namespace App\Console\Commands;

use App\Models\Award;
use Illuminate\Console\Command;

/**
 * «Захирамжийн огноо, дугаар» хоосон мөрүүдэд тухайн оныг нь бичнэ.
 *
 *   php artisan awards:fill-order-year
 *   php artisan awards:fill-order-year --write
 *
 * Хуучин жилүүдийн бүртгэлд захирамжийн дугаар тэмдэглэгдээгүй мөр
 * олон бий. Ядаж аль онд шагнагдсан нь харагддаг байх зорилготой.
 *
 * Зөвхөн хоосон нүдийг хөндөнө — бичигдсэн дугаарыг дарж бичихгүй.
 * `--write` өгөх хүртэл юу ч бичихгүй.
 */
class FillAwardOrderYear extends Command
{
    protected $signature = 'awards:fill-order-year
                            {--category=governor_honor : Аль таб}
                            {--year= : Зөвхөн энэ он}
                            {--write : Үнэхээр бичих (үгүй бол зөвхөн тоог харуулна)}';

    protected $description = 'Захирамжийн огноо хоосон мөрүүдэд оныг нь бичих';

    public function handle(): int
    {
        $query = Award::query()
            ->where('category', (string) $this->option('category'))
            ->whereNotNull('year')
            ->where(fn ($q) => $q->whereNull('order_ref')->orWhere('order_ref', ''));

        if ($this->option('year') !== null && $this->option('year') !== '') {
            $query->where('year', (int) $this->option('year'));
        }

        $total = (clone $query)->count();
        $write = (bool) $this->option('write');
        $changed = 0;

        if ($write) {
            $query->chunkById(500, function ($awards) use (&$changed) {
                foreach ($awards as $award) {
                    $award->order_ref = (string) $award->year;
                    $award->save();
                    $changed++;
                }
            });
        }

        $this->info(sprintf(
            '%s %d мөр.',
            $write ? 'Бичсэн' : 'Бичих байсан',
            $write ? $changed : $total,
        ));

        if (! $write) {
            $this->comment('Юу ч бичээгүй. Бодитоор хийхийн тулд --write нэмнэ үү.');
        }

        return self::SUCCESS;
    }
}
