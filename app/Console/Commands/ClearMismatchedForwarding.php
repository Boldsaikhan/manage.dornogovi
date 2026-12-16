<?php

namespace App\Console\Commands;

use App\Models\Award;
use Illuminate\Console\Command;

/**
 * Өөр удаагийн мэдүүлэгт хамаарах уламжилсан огноог цэвэрлэнэ.
 *
 * Нэг хүнийг олон жил дараалан өргөн мэдүүлсэн байдаг. Эх бүртгэлээс
 * оруулахдаа аль удаагийнх болохыг нь ялгалгүй тавьсан тул зарим мөрөнд
 * огт өөр жилийн албан бичгийн огноо бичигдсэн байна — жишээ нь 2025 оны
 * мэдүүлэгт 2017 оны огноо.
 *
 * Уламжилсан албан бичиг нь мэдүүлэгтэйгээ нэг онд, эсвэл оны зааг
 * давсан бол дараа оных нь эхэнд бичигддэг. Түүнээс хол зөрсөнийг нь
 * хоослоно — байгууллага, албан бичгийн дугаар нь ч хамт явна.
 */
class ClearMismatchedForwarding extends Command
{
    protected $signature = 'awards:clear-mismatched-forwarding
                            {--category=state_high : Шагналын ангилал}
                            {--years=1 : Хэдэн жилийн зөрүүг зөвшөөрөх}
                            {--write : Бодитоор цэвэрлэнэ}';

    protected $description = 'Өөр жилийн уламжилсан огноог цэвэрлэх';

    public function handle(): int
    {
        $category = (string) $this->option('category');
        $allowed = max(0, (int) $this->option('years'));
        $write = (bool) $this->option('write');

        $cleared = 0;
        $kept = 0;

        Award::query()
            ->where('category', $category)
            ->whereNotNull('forwarded_on')
            ->orderBy('id')
            ->chunkById(500, function ($awards) use ($allowed, $write, &$cleared, &$kept) {
                foreach ($awards as $award) {
                    $awardYear = (int) $award->year;
                    $letterYear = (int) $award->forwarded_on->format('Y');

                    if ($awardYear <= 0 || abs($letterYear - $awardYear) <= $allowed) {
                        $kept++;

                        continue;
                    }

                    if ($cleared < 10) {
                        $this->line(sprintf(
                            '  %s %s — бүртгэл %d, огноо %s',
                            $award->surname,
                            $award->given_name,
                            $awardYear,
                            $award->forwarded_on->toDateString(),
                        ));
                    }

                    $cleared++;

                    if ($write) {
                        $award->forwarded_on = null;
                        $award->forwarded_letter_no = null;
                        $award->save();
                    }
                }
            });

        $this->info(sprintf(
            '%s %d мөр, хэвээр үлдсэн %d.',
            $write ? 'Цэвэрлэсэн' : 'Цэвэрлэх байсан',
            $cleared,
            $kept,
        ));

        if (! $write) {
            $this->comment('Юу ч өөрчлөөгүй. Бодитоор хийхийн тулд --write нэмнэ үү.');
        }

        return self::SUCCESS;
    }
}
