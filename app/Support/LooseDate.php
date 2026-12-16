<?php

namespace App\Support;

/**
 * Гар бичилтийн алдаатай огноог уншина.
 *
 * Эх бүртгэлд огноо нь үргэлж цэвэр бичигдээгүй:
 *
 *   2021-0 4-30     — тооны дундуур санамсаргүй зай
 *   2021.12-.01     — давхарласан тусгаарлагч
 *   06.18 01/1007   — сар, өдрийг нь бичээд оныг нь орхисон
 *
 * Текстэд байгаа огноог л гаргана. Байхгүй бол хоосон буцаана —
 * дутуу огноог хэзээ ч зохиохгүй.
 */
class LooseDate
{
    /**
     * @param  int|null  $fallbackYear  Он нь мэдэгдэхгүй үед хаанаас авахыг заана
     *                                  (жишээ нь мөр нь сууж байгаа хуудасны он).
     */
    public static function parse(string $text, ?int $fallbackYear = null): ?string
    {
        foreach ([$text, self::repair($text)] as $candidate) {
            if (preg_match('/(\d{4})[.\-\/](\d{1,2})[.\-\/](\d{1,2})/u', $candidate, $m) === 1) {
                return self::build((int) $m[1], (int) $m[2], (int) $m[3]);
            }
        }

        /*
         * Сар, өдөр нь л бичигдсэн бол оныг нь дуудагчаас авна.
         *
         * «01/1007» гэх мэт албан бичгийн дугаарыг он гэж андуурахгүйн
         * тулд зөвхөн 19xx, 20xx хэлбэрийг он гэж үзнэ.
         */
        if ($fallbackYear !== null
            && preg_match('/(?:19|20)\d{2}/u', $text) !== 1
            && preg_match('/(?<!\d)(\d{1,2})[.\-\/](\d{1,2})(?!\d)/u', $text, $m) === 1) {
            return self::build($fallbackYear, (int) $m[1], (int) $m[2]);
        }

        return null;
    }

    /** Тооны дундах зай, давхарласан тусгаарлагчийг цэгцэлнэ. */
    private static function repair(string $text): string
    {
        $out = preg_replace('/(?<=[.\-\/]\d)\s+(?=\d)/u', '', $text);

        return (string) preg_replace('/([.\-\/])\s*[.\-\/]/u', '$1', (string) $out);
    }

    /** Хуанлид байдаг огноо бол л буцаана. */
    private static function build(int $year, int $month, int $day): ?string
    {
        if ($year < 1990 || $year > 2100 || ! checkdate($month, $day, $year)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }
}
