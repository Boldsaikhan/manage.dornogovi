<?php

namespace App\Support;

/**
 * «Захирамжийн огноо, дугаар» гэсэн нэг нүднээс огноо, дугаарыг салгана.
 *
 * Бүртгэл олон жилийн турш янз бүрээр хөтлөгдсөн:
 *
 *   А/560
 *   2020-12-23 А/878
 *   Аймгийн Засаг даргын 2022 оны 01-р сарын 26-ны өдрийн А/74 ...
 *   2023 оны 12-26-ны өдрийн А/901-р захирамжаар шагналыг гаргасан.
 *
 * Текстэд байгаа огноог л авна — байхгүй бол хоосон буцаана, зохиохгүй.
 */
class DecreeReference
{
    /**
     * @return array{date: string|null, number: string|null}
     */
    public static function parse(?string $value): array
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', str_replace("\n", ' ', (string) $value)));

        if ($text === '') {
            return ['date' => null, 'number' => null];
        }

        return ['date' => self::date($text), 'number' => self::number($text)];
    }

    /** Текстэд байгаа огноо — YYYY-MM-DD, эс бөгөөс null. */
    private static function date(string $text): ?string
    {
        // 2020-12-23
        if (preg_match('/(\d{4})-(\d{1,2})-(\d{1,2})(?!\d)/u', $text, $m) === 1) {
            return self::build((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        // 2022 оны 01-р сарын 26-ны
        if (preg_match('/(\d{4})\s*оны\s*(\d{1,2})\s*-?\s*[рb]?\s*сарын\s*(\d{1,2})/u', $text, $m) === 1) {
            return self::build((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        // 2023 оны 12-26-ны
        if (preg_match('/(\d{4})\s*оны\s*(\d{1,2})-(\d{1,2})/u', $text, $m) === 1) {
            return self::build((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        // 2021.01.19
        if (preg_match('/(\d{4})\.(\d{1,2})\.(\d{1,2})(?!\d)/u', $text, $m) === 1) {
            return self::build((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        /*
         * «5/10/2012» гэх мэт нь 5 дугаар сарын 10 ч байж болно,
         * 10 дугаар сарын 5 ч байж болно — таамаглахгүй орхино.
         */
        return null;
    }

    /** Захирамжийн дугаар — «А/560» хэлбэрт оруулна. */
    private static function number(string $text): ?string
    {
        // А/560, А560, A/560 (латин «A», алдаатай «À» ч тохиолдоно)
        if (preg_match('/[АAÀà]\s*\/?\s*(\d{1,5})/u', $text, $m) === 1) {
            return 'А/'.$m[1];
        }

        // Зарим жилд «№293» гэж зөвхөн дугаараар нь тэмдэглэсэн байдаг.
        if (preg_match('/№\s*(\d{1,5})(?!\d)/u', $text, $m) === 1) {
            return '№'.$m[1];
        }

        return null;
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
