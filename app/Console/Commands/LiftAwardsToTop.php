<?php

namespace App\Console\Commands;

use App\Models\Award;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Жагсаалтын эхний N мөрийг «сүүлд бүртгэгдсэн» болгон дээш гаргана.
 *
 *   php artisan awards:lift-to-top --year=2026 --subtype=orgomjol --count=48
 *   php artisan awards:lift-to-top --year=2026 --subtype=orgomjol --count=48 --write
 *
 * Д/д 1-ээс эхлэн дурдсан тооны мөрийг авч, жагсаалтын хамгийн дээд
 * талд (хамгийн том д/д-тэй) байрлуулна. Өгөгдлийг нь хөндөхгүй —
 * зөвхөн эрэмбэ өөрчлөгдөнө.
 */
class LiftAwardsToTop extends Command
{
    protected $signature = 'awards:lift-to-top
                            {--category=governor_honor : Аль таб}
                            {--subtype= : Өргөмжлөл/жуух гэх мэт}
                            {--year= : Аль он}
                            {--count=1 : Эхний хэдэн мөрийг дээш гаргах}
                            {--write : Үнэхээр бичих (үгүй бол зөвхөн харуулна)}';

    protected $description = 'Бүртгэлийн эхний мөрүүдийг жагсаалтын эхэнд гаргах';

    public function handle(): int
    {
        $count = max(1, (int) $this->option('count'));
        $write = (bool) $this->option('write');

        $scope = fn () => Award::query()
            ->where('category', (string) $this->option('category'))
            ->when($this->option('subtype'), fn ($q, $v) => $q->where('subtype', $v))
            ->when($this->option('year'), fn ($q, $v) => $q->where('year', (int) $v));

        // Д/д 1 гэдэг нь эрэмбийн хамгийн доод утга.
        $lifting = $scope()
            ->orderBy(Award::sortKey())
            ->limit($count)
            ->get();

        if ($lifting->isEmpty()) {
            $this->warn('Мөр олдсонгүй.');

            return self::SUCCESS;
        }

        $top = (int) ($scope()->max(DB::raw('COALESCE(sort_order, id)')) ?? 0);

        $this->info(sprintf(
            '%s %d мөр. Эхнийх: %s %s, сүүлийнх: %s %s.',
            $write ? 'Дээш гаргасан' : 'Дээш гаргах байсан',
            $lifting->count(),
            $lifting->first()->surname,
            $lifting->first()->given_name,
            $lifting->last()->surname,
            $lifting->last()->given_name,
        ));

        if (! $write) {
            $this->comment('Юу ч бичээгүй. Бодитоор хийхийн тулд --write нэмнэ үү.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($lifting, $top) {
            $next = $top;

            // Харьцангуй дараалал нь хэвээр үлдэнэ.
            foreach ($lifting as $award) {
                $award->sort_order = ++$next;
                $award->save();
            }
        });

        return self::SUCCESS;
    }
}
