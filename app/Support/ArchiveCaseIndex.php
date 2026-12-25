<?php

namespace App\Support;

use App\Models\Archive;

/**
 * Хөтлөх хэргийн нэрийн жагсаалтын индекс.
 *
 * Аймгийн Засаг даргын Тамгын газрын даргын 2025 оны тушаалын
 * 2 дугаар хавсралт — зохион байгуулалтын нэгж бүрийн индекс.
 * Хэргийн индекс нь «нэгж/дугаар» хэлбэртэй: 04/17.
 */
final class ArchiveCaseIndex
{
    /** @var array<string, string> */
    public const UNITS = [
        '01' => 'Төрийн захиргааны удирдлагын хэлтэс',
        '02' => 'Хууль, эрх зүйн хэлтэс',
        '03' => 'Бүс, орон нутгийн хөрөнгө оруулалт, бодлого, төлөвлөлтийн хэлтэс',
        '04' => 'Салбарын хяналт, зохицуулалтын хэлтэс',
        '05' => 'Санхүү, төрийн сангийн хэлтэс',
        '06' => 'Хяналт-шинжилгээ, үнэлгээний хэлтэс',
        '07' => 'Нийгмийн бодлогын хэлтэс',
        '08' => 'Цэргийн штаб',
        '09' => 'Санхүү, аж ахуй',
    ];

    /**
     * Нүдэнд гарах сонголтууд.
     *
     * @return array<int, array{value: string, label: string, hint: string}>
     */
    public static function options(): array
    {
        $out = [];

        foreach (self::UNITS as $code => $name) {
            $out[] = ['value' => $code, 'label' => $code, 'hint' => $name];
        }

        return $out;
    }

    /** Зөвхөн нэгжийн дугаар бичигдсэн эсэх («04»). */
    public static function isUnit(string $value): bool
    {
        return (bool) preg_match('/^\d{1,2}$/', trim($value));
    }

    /**
     * Тухайн нэгжийн дараагийн сул индекс: «04» → «04/17».
     *
     * Хэрэглэгч дараа нь гараар засаж болно — энэ нь зөвхөн санал.
     */
    public static function nextCode(string $unit, string $scope = 'hhnj'): string
    {
        $unit = str_pad(ltrim(trim($unit), '0') ?: '0', 2, '0', STR_PAD_LEFT);

        $used = Archive::query()
            ->where('scope', $scope)
            ->where('index_code', 'like', $unit.'/%')
            ->pluck('index_code');

        $max = 0;

        foreach ($used as $code) {
            if (preg_match('#^\d{1,2}/(\d+)$#', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }

        return $unit.'/'.str_pad((string) ($max + 1), 2, '0', STR_PAD_LEFT);
    }
}
