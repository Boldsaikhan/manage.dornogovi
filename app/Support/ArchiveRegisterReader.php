<?php

namespace App\Support;

use DOMDocument;
use DOMNode;
use DOMXPath;
use ZipArchive;

/**
 * Архивын бүртгэлийн Word маягтуудыг уншина.
 *
 * Гурван маягт тус бүр өөр баганатай:
 *   байнгын  — д/д | гарчиг | он цагийн хязгаар | хуудасны тоо | тэмдэглэл
 *   түр      — дээрхэд «жагсаалтын зүйлийн дугаар, хадгалах хугацаа» нэмэгдэнэ
 *   ХХНЖ     — д/д | индекс | агуулга | цаас | цахим | хариуцагч | тайлбар
 *
 * Хэлтсийн нэр бичсэн нэг нүдтэй мөрийг бүлгийн гарчиг гэж үзэж, доорх
 * мөрүүдэд «section» болгон хадгална.
 */
class ArchiveRegisterReader
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    /** Файлын нэрээр аль хэсэг болохыг таана. */
    public static function scopeOfFile(string $path): ?string
    {
        $name = mb_strtoupper(pathinfo($path, PATHINFO_FILENAME));

        return match (true) {
            str_contains($name, 'ХХНЖ') => 'hhnj',
            str_contains($name, 'БАЙНГА') => 'bainga',
            str_contains($name, 'ТҮР') => 'tur',
            default => null,
        };
    }

    /**
     * Нэг хавтсан дахь бүх маягтыг уншина.
     *
     * @return list<array<string, mixed>>
     */
    public static function readDirectory(string $dir): array
    {
        $entries = [];

        foreach (glob(rtrim($dir, '/\\').'/*.docx') ?: [] as $file) {
            if (str_starts_with(basename($file), '~$')) {
                continue;
            }

            $scope = self::scopeOfFile($file);

            if ($scope === null) {
                continue;
            }

            array_push($entries, ...self::read($file, $scope));
        }

        return $entries;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function read(string $path, string $scope): array
    {
        $entries = [];
        $section = '';

        foreach (self::tables($path) as $rows) {
            // Дуу-дүрсний маягтад д/д байдаггүй тул мөрийн байрлалаар нь
            // дугаарлана — эс бөгөөс ижилхэн мөрүүд ялгарахгүй.
            $position = 0;

            foreach ($rows as $cells) {
                $filled = array_filter($cells, fn (string $c) => $c !== '');

                if ($filled === []) {
                    continue;
                }

                // Ганц нүдэнд хэлтсийн нэр бичсэн мөр — доорх мөрүүдийн бүлэг.
                if (count($filled) === 1) {
                    $candidate = trim((string) reset($filled));

                    if (self::looksLikeSection($candidate)) {
                        $section = $candidate;

                        continue;
                    }
                }

                if (self::isHeaderRow($cells)) {
                    continue;
                }

                $entry = self::mapRow($cells, $scope);

                if ($entry === null) {
                    continue;
                }

                $position++;

                if (($entry['row_no'] ?? '') === '') {
                    $entry['row_no'] = (string) $position;
                }

                $entry['scope'] = $scope;
                $entry['section'] = $section;
                $entry['year'] = self::yearOf($entry['period'] ?? '', $entry['title'] ?? '');

                $entries[] = $entry;
            }
        }

        return $entries;
    }

    /**
     * @param  list<string>  $cells
     * @return array<string, mixed>|null
     */
    private static function mapRow(array $cells, string $scope): ?array
    {
        $get = fn (int $i) => trim($cells[$i] ?? '');

        // Дуу-дүрсний баримтын бүртгэл — 12 баганатай тусдаа маягт.
        if (count($cells) >= 11 && $scope === 'bainga') {
            $title = $get(1);

            if ($title === '') {
                return null;
            }

            $note = array_filter([
                $get(2) !== '' ? 'Илтгэгч: '.$get(2) : '',
                $get(4) !== '' ? 'Хадгаламжийн нэгж: '.$get(4) : '',
                $get(8) !== '' ? 'Дагалдах: '.$get(8) : '',
            ]);

            return [
                'row_no' => '',
                'title' => $title,
                'period' => $get(3),
                'page_count' => null,
                'note' => implode('. ', $note),
            ];
        }

        $row = match ($scope) {
            'hhnj' => [
                'row_no' => $get(0),
                'index_code' => $get(1),
                'title' => $get(2),
                'retention' => $get(3),
                'retention_digital' => $get(4),
                'responsible' => $get(5),
                'note' => $get(6),
            ],
            'tur' => [
                'row_no' => $get(0),
                'title' => $get(1),
                'period' => $get(2),
                'page_count' => self::intOrNull($get(3)),
                'retention' => $get(4),
                'note' => $get(5),
            ],
            default => [
                'row_no' => $get(0),
                'title' => $get(1),
                'period' => $get(2),
                'page_count' => self::intOrNull($get(3)),
                'note' => $get(4),
            ],
        };

        return trim((string) $row['title']) === '' ? null : $row;
    }

    /**
     * Толгой мөр эсвэл «1 2 3 4 5» гэсэн багана дугаарлалтын мөр эсэх.
     *
     * @param  list<string>  $cells
     */
    private static function isHeaderRow(array $cells): bool
    {
        $first = mb_strtolower(trim($cells[0] ?? ''));

        if (in_array($first, ['д/д', 'дд', '№'], true)) {
            return true;
        }

        // Бүх нүд нь дараалсан тоо бол багана дугаарлах мөр.
        $numbers = [];

        foreach ($cells as $cell) {
            $cell = trim($cell);

            if ($cell === '') {
                continue;
            }

            if (! preg_match('/^\d{1,2}$/', $cell)) {
                return false;
            }

            $numbers[] = (int) $cell;
        }

        if (count($numbers) < 3) {
            return false;
        }

        foreach ($numbers as $i => $value) {
            if ($value !== $i + 1) {
                return false;
            }
        }

        return true;
    }

    /** Хэлтсийн нэр: «1.Төрийн захиргааны...» буюу бүхэлдээ том үсэг. */
    private static function looksLikeSection(string $text): bool
    {
        $text = trim($text);

        if ($text === '' || mb_strlen($text) > 160) {
            return false;
        }

        return (bool) preg_match('/^\d+\s*\.\s*\S/u', $text);
    }

    private static function intOrNull(string $value): ?int
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';

        return $digits === '' ? null : (int) $digits;
    }

    /** Он цагийн хязгаар, гарчигаас эхний оныг салгана. */
    private static function yearOf(string $period, string $title): ?int
    {
        foreach ([$period, $title] as $text) {
            if (preg_match('/\b(19|20)\d{2}\b/', $text, $m)) {
                return (int) $m[0];
            }
        }

        return null;
    }

    /**
     * Word файлын бүх хүснэгтийг нүдний массив болгож буцаана.
     *
     * @return list<list<list<string>>>
     */
    private static function tables(string $path): array
    {
        $zip = new ZipArchive();

        if ($zip->open($path) !== true) {
            return [];
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if (! is_string($xml) || $xml === '') {
            return [];
        }

        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadXML($xml, LIBXML_PARSEHUGE | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xp = new DOMXPath($doc);
        $xp->registerNamespace('w', self::W);

        $tables = [];

        foreach ($xp->query('//w:tbl') ?: [] as $tbl) {
            $rows = [];

            foreach ($xp->query('./w:tr', $tbl) ?: [] as $tr) {
                $cells = [];

                foreach ($xp->query('./w:tc', $tr) ?: [] as $tc) {
                    $cells[] = self::cellText($xp, $tc);
                }

                $rows[] = $cells;
            }

            $tables[] = $rows;
        }

        return $tables;
    }

    private static function cellText(DOMXPath $xp, DOMNode $cell): string
    {
        $parts = [];

        foreach ($xp->query('.//w:p', $cell) ?: [] as $p) {
            $text = '';

            foreach ($xp->query('.//w:t', $p) ?: [] as $node) {
                $text .= $node->textContent;
            }

            $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

            if ($text !== '') {
                $parts[] = $text;
            }
        }

        return implode(' ', $parts);
    }
}
