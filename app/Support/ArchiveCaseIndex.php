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
     * Бүлгийн гарчгаас нэгжийг таних түлхүүр үгс.
     *
     * Word бүртгэлд хэлтсийн нэр он тус бүрд өөрөөр, алдаатай
     * бичигдсэн байдаг («удирдалгын», «шижилгээ», «Ниймгийн»).
     * Тиймээс бүтэн нэрээр нь биш, бүх хувилбарт нь байдаг
     * хэсгээр нь таних бөгөөд дарааллыг нь чанд баримтална —
     * «Салбарын хяналт» нь «шинжилгээ»-ээс өмнө, «Хөрөнгө
     * оруулалт» нь «бодлого»-оос өмнө шалгагдана.
     *
     * @var array<int, array{0: list<string>, 1: string}>
     */
    private const HINTS = [
        [['захирга'], '01'],
        [['хууль'], '02'],
        [['салбарын', 'хяналт'], '04'],
        [['ажахуй'], '09'],
        [['төрийнсан'], '05'],
        [['хөрөнгө'], '03'],
        [['жилгээ'], '06'],
        [['штаб'], '08'],
        [['бодлог'], '07'],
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
     * Хэлтсийн сонголтууд: «01» => «Төрийн захиргааны удирдлагын хэлтэс».
     *
     * @return array<string, string>
     */
    public static function unitOptions(): array
    {
        return self::UNITS;
    }

    /**
     * Бичвэрээс нэгжийн дугаарыг таана.
     *
     * Хүлээж авах хэлбэрүүд: «04», «04/17», бүтэн нэр, эсвэл Word
     * бүртгэлийн бүлгийн гарчиг («6.Хяналт, шижилгээ-үнэлгээний хэлтэс»).
     * Танихгүй бол null — таавар хийхгүй.
     */
    public static function unitFor(?string $text): ?string
    {
        $raw = trim((string) $text);

        if ($raw === '') {
            return null;
        }

        // «04» эсвэл «04/17» гэсэн индекс.
        if (preg_match('#^(\\d{1,2})(?:/|$)#', $raw, $m)) {
            $code = str_pad($m[1], 2, '0', STR_PAD_LEFT);

            if (isset(self::UNITS[$code])) {
                return $code;
            }
        }

        /*
         * Үсэг, тооноос бусдыг хасна — таслал, зураас, зай нь он
         * тус бүрд өөр байдаг тул тэднээр тулгавал таарахгүй.
         */
        $flat = mb_strtolower(preg_replace('/[^\\p{L}]+/u', '', $raw) ?? '');

        if ($flat === '') {
            return null;
        }

        foreach (self::HINTS as [$needles, $code]) {
            $all = true;

            foreach ($needles as $needle) {
                if (! str_contains($flat, $needle)) {
                    $all = false;

                    break;
                }
            }

            if ($all) {
                return $code;
            }
        }

        return null;
    }

    /** Нэгжийн бүтэн нэр. */
    public static function unitName(?string $code): string
    {
        return self::UNITS[trim((string) $code)] ?? '';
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
