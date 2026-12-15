<?php

namespace App\Support;

/**
 * Хувийн импортлогчгүй (person_name-гүй) модулиудад зориулсан энгийн
 * Excel/Word импорт — тохиргооны `fields`-ийн шошгоор баганыг таамаглаж,
 * мөр бүрийг {талбар => утга} массив болгоно.
 *
 * @see AssignmentRegisterImporter Томилолтын бүртгэлийн тусгай (person_name
 *      суурьтай) хувилбар — энэ класс түүнийг орлохгүй, зэрэгцээ ажиллана.
 */
class ModuleRowImporter
{
    /**
     * @param  array<int, array<int, string>>  $rows
     * @param  array<int, array<string, mixed>>  $fields
     * @return array{headers: list<string>, mapping: array<string, int|null>, rows: array<int, array<int, string>>}
     */
    public function analyse(array $rows, array $fields): array
    {
        $rows = array_values(array_filter(
            $rows,
            fn (array $row) => trim(implode('', $row)) !== '',
        ));

        $headerIndex = $this->findHeaderRow($rows, $fields);
        $headers = $headerIndex === null ? [] : array_map('trim', $rows[$headerIndex]);

        return [
            'headers' => $headers,
            'mapping' => $this->guessMapping($headers, $fields),
            'rows' => $headerIndex === null ? $rows : array_values(array_slice($rows, $headerIndex + 1)),
        ];
    }

    /**
     * @param  list<string>  $headers
     * @param  array<int, array<string, mixed>>  $fields
     * @return array<string, int|null>
     */
    public function guessMapping(array $headers, array $fields): array
    {
        $normalized = array_map(fn ($h) => $this->normalize((string) $h), $headers);
        $used = [];
        $mapping = [];

        foreach ($fields as $field) {
            $name = (string) $field['name'];

            /*
             * Нэр нь эхлээд өөрийнх нь толгойгоор, дараа нь эх файлд
             * тохиолддог өөр нэрүүдээр («Авах шагнал» ~ «Шагналын
             * төрөл») тааруулна.
             */
            $candidates = array_map(
                fn ($label) => $this->normalize((string) $label),
                array_merge([$field['label'] ?? $name], (array) ($field['aliases'] ?? [])),
            );

            $found = null;

            foreach ($candidates as $candidate) {
                if ($candidate === '') {
                    continue;
                }

                foreach ($normalized as $index => $header) {
                    if ($header === '' || in_array($index, $used, true)) {
                        continue;
                    }

                    if ($header === $candidate || $this->contains($header, $candidate) || $this->contains($candidate, $header)) {
                        $found = $index;

                        break 2;
                    }
                }
            }

            if ($found !== null) {
                $used[] = $found;
            }

            $mapping[$name] = $found;
        }

        return $this->matchLeftovers($mapping, $headers, $fields);
    }

    /**
     * Үлдсэн талбаруудыг үгийн давхцлаар тааруулна.
     *
     * Excel-ийн толгой нь үргэлж системийн нэртэй яг таардаггүй:
     * «Тухайн ажил, албан тушаалд ажилласан хугацаа /жилээр/» гэсэн
     * толгой «Тухайн албан тушаалд ажилласан жил» талбартай үсэг
     * үсгээрээ таарахгүй ч утгаараа нэг. Хоёулангийнх нь үгийг
     * харьцуулж, хамгийн их давхцсаныг нь сонгоно.
     *
     * @param  array<string, int|null>  $mapping
     * @param  list<string>  $headers
     * @param  array<int, array<string, mixed>>  $fields
     * @return array<string, int|null>
     */
    private function matchLeftovers(array $mapping, array $headers, array $fields): array
    {
        $used = array_values(array_filter($mapping, fn ($index) => $index !== null));

        foreach ($fields as $field) {
            $name = (string) $field['name'];

            if (($mapping[$name] ?? null) !== null) {
                continue;
            }

            $wanted = $this->words((string) ($field['label'] ?? $name));

            if ($wanted === []) {
                continue;
            }

            $best = null;
            $bestScore = 0.0;

            foreach ($headers as $index => $header) {
                if (in_array($index, $used, true)) {
                    continue;
                }

                $have = $this->words((string) $header);

                if ($have === []) {
                    continue;
                }

                $shared = count(array_intersect($wanted, $have));
                $score = $shared / max(count($wanted), count($have));

                if ($score > $bestScore) {
                    $bestScore = $score;
                    $best = $index;
                }
            }

            // Талаас илүү үг нь таарсан үед л итгэнэ.
            if ($best !== null && $bestScore >= 0.5) {
                $mapping[$name] = $best;
                $used[] = $best;
            }
        }

        return $mapping;
    }

    /**
     * Толгойг үг болгон задална — таслал, ташуу зураас, тоо хасагдана.
     *
     * @return list<string>
     */
    private function words(string $value): array
    {
        preg_match_all('/\p{L}{3,}/u', mb_strtolower($value), $matches);

        return array_values(array_unique($matches[0] ?? []));
    }

    /**
     * Тааруулалтын дагуу түүхий мөрүүдийг {талбар => утга} массив болгоно
     * (хадгалахгүй — зөвхөн бэлтгэнэ).
     *
     * @param  array<int, array<int, string>>  $rows
     * @param  array<string, int|null>  $mapping
     * @param  array<int, array<string, mixed>>  $fields
     * @return list<array<string, mixed>>
     */
    public function build(array $rows, array $mapping, array $fields): array
    {
        $out = [];

        foreach ($rows as $row) {
            $entry = [];

            foreach ($fields as $field) {
                $name = (string) $field['name'];
                $index = $mapping[$name] ?? null;
                $raw = $index === null ? '' : trim((string) ($row[$index] ?? ''));

                $entry[$name] = $this->castValue($raw, $field);
            }

            /*
             * Нэг ч талбар бөглөгдөөгүй мөрийг л хаяна. Урьд нь эхний
             * баганыг заавал шаарддаг байсан тул эх файлд тэр багана
             * байхгүй бол бүх мөр алга болдог байв.
             */
            $filled = array_filter(
                $entry,
                static fn ($value) => trim((string) $value) !== '',
            );

            if ($filled === []) {
                continue;
            }

            $out[] = $entry;
        }

        return $out;
    }

    /** @param  array<string, mixed>  $field */
    private function castValue(string $raw, array $field): mixed
    {
        if ($raw === '') {
            return null;
        }

        return match ($field['type'] ?? 'text') {
            'number', 'integer' => $this->toNumber($raw),
            'select' => $this->matchOption($raw, $field['options'] ?? []),
            default => mb_substr($raw, 0, 5000),
        };
    }

    private function toNumber(string $raw): ?int
    {
        $normalized = str_replace(',', '.', $raw);

        if (is_numeric($normalized)) {
            return (int) round((float) $normalized);
        }

        /*
         * Тоон нүдэнд тайлбар бичсэн байж болно: «Хөдөө аж ахуйн
         * салбарт 35, төмөр замын байгууллагад 17 жил». Эхний тоог нь
         * авна — эс бөгөөс өгөгдлийн сан бүхэл тоо хүлээж байгаад
         * импорт бүхэлдээ унана.
         */
        return preg_match('/\d+/u', $normalized, $m) === 1 ? (int) $m[0] : null;
    }

    /** @param  array<string, string>  $options */
    private function matchOption(string $raw, array $options): ?string
    {
        $needle = $this->normalize($raw);

        foreach ($options as $key => $label) {
            if ($this->normalize((string) $label) === $needle || $this->normalize((string) $key) === $needle) {
                return (string) $key;
            }
        }

        return null;
    }

    /**
     * @param  array<int, array<int, string>>  $rows
     * @param  array<int, array<string, mixed>>  $fields
     */
    private function findHeaderRow(array $rows, array $fields): ?int
    {
        $labels = [];

        foreach ($fields as $field) {
            // Нэр, өөр нэрс хоёуланг нь толгой таних үед харгалзана.
            foreach (array_merge([$field['label'] ?? $field['name']], (array) ($field['aliases'] ?? [])) as $label) {
                $normalized = $this->normalize((string) $label);

                if ($normalized !== '') {
                    $labels[] = $normalized;
                }
            }
        }

        foreach (array_slice($rows, 0, 10, true) as $index => $row) {
            $hits = 0;

            foreach ($row as $cell) {
                $cell = $this->normalize((string) $cell);

                if ($cell === '') {
                    continue;
                }

                foreach ($labels as $label) {
                    if ($cell === $label || $this->contains($cell, $label)) {
                        $hits++;

                        break;
                    }
                }
            }

            if ($hits >= 2) {
                return $index;
            }
        }

        return null;
    }

    /**
     * Богино үг санамсаргүй таарахаас сэргийлнэ.
     *
     * «Нас» гэсэн толгой нь «…өндөр настан бол…» гэсэн урт нэрний
     * дотор багтдаг тул гурван үсэгтэй таарц итгэл төрүүлэхгүй.
     */
    private function contains(string $haystack, string $needle): bool
    {
        return mb_strlen($needle) >= 4 && str_contains($haystack, $needle);
    }

    private function normalize(string $value): string
    {
        return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower(trim($value))) ?: '';
    }
}
