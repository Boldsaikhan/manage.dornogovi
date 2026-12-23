<?php

namespace App\Support;

/**
 * «Хариуцах албан тушаалтан» нүдийг албан тушаал, овог нэр болгож хуваана.
 *
 * ХХНЖ-ийн маягтад «Ерөнхий нягтлан бодогч Н.Түмэннаст» гэж албан
 * тушаал, нэр хоёр нэг нүдэнд бичигдсэн байдаг. Нэрийг нь «Х.Нэр»
 * хэлбэрээр таньж салгана — таних тэмдэг нь том үсэг, цэг хоёр.
 *
 * Нэр нь хоёр хэсэг болж тасарсан бичлэг ч бий («Б.Дөлг өөн»). Утасны
 * жагсаалтад ийм нэр байхгүй бол дараагийн үгтэй нь нийлүүлж үзнэ.
 */
class ResponsibleSplitter
{
    /** Том үсэг, цэгээр эхэлсэн үг — «Н.Түмэннаст». */
    private const NAME = '/^\p{Lu}[\.\x{0387}]\p{Lu}?/u';

    /**
     * @param  list<string>  $directory  Утасны жагсаалтын нэрс.
     * @return array{position: string, name: string}
     */
    public static function split(string $text, array $directory = []): array
    {
        $known = [];
        foreach ($directory as $person) {
            $known[self::key($person)] = trim($person);
        }

        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $names = [];
        $rest = [];

        for ($i = 0; $i < count($words); $i++) {
            $word = $words[$i];

            if (! preg_match(self::NAME, $word)) {
                $rest[] = $word;
                continue;
            }

            $candidate = rtrim($word, ",.;·");

            // Тасарсан нэр: «Б.Дөлг» + «өөн» → «Б.Дөлгөөн».
            if (! isset($known[self::key($candidate)]) && isset($words[$i + 1])) {
                $joined = $candidate.rtrim($words[$i + 1], ",.;·");

                if (isset($known[self::key($joined)])) {
                    $names[] = $known[self::key($joined)];
                    $i++;

                    continue;
                }
            }

            $names[] = $known[self::key($candidate)] ?? $candidate;
        }

        return [
            'position' => trim(preg_replace('/\s+/u', ' ', implode(' ', $rest)) ?? ''),
            'name' => implode(', ', $names),
        ];
    }

    /** Жижиг үсгээр, зайгүй болгож харьцуулна. */
    private static function key(string $value): string
    {
        return mb_strtolower(preg_replace('/\s+/u', '', trim($value)) ?? '');
    }
}
