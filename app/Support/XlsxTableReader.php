<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/**
 * Excel (.xlsx) файлын эхний хуудсыг мөр/нүдний массив болгож уншина.
 */
class XlsxTableReader
{
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    /**
     * @return array<int, array<int, string>>
     */
    public function rows(string $path, ?string $sheet = null): array
    {
        $zip = new ZipArchive;

        // RDONLY — эс бөгөөс буруу файлыг хаахад ZipArchive эх файлыг устгаж болно.
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Excel файлыг нээж чадсангүй. .xlsx хэлбэрээр хадгалж дахин оруулна уу.');
        }

        $shared = $this->sharedStrings($zip);
        $xml = $this->sheetXml($zip, $sheet);
        $zip->close();

        if ($xml === null) {
            throw new RuntimeException('Excel файлаас хуудас олдсонгүй.');
        }

        return $this->parseSheet($xml, $shared);
    }

    /**
     * @return array<int, string>
     */
    private function sharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');

        if ($xml === false) {
            return [];
        }

        $dom = new DOMDocument;
        $dom->loadXML($xml, LIBXML_NOENT | LIBXML_NONET);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('s', self::NS);

        $strings = [];

        foreach ($xpath->query('//s:si') as $si) {
            $parts = [];

            foreach ($xpath->query('.//s:t', $si) as $t) {
                $parts[] = $t->textContent;
            }

            $strings[] = implode('', $parts);
        }

        return $strings;
    }

    /**
     * Нэрээр нь хуудас сонгоно — олдохгүй бол эхний хуудас.
     *
     * Нэг номонд «Өргөмжлөл», «Жуух» гэсэн хоёр хуудас байдаг тул
     * зөвхөн эхнийхийг нь уншвал нөгөө хагас нь чимээгүй алга болно.
     */
    private function sheetXml(ZipArchive $zip, ?string $wanted): ?string
    {
        $files = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);

            if (preg_match('#^xl/worksheets/sheet\d*\.xml$#', $name)) {
                $files[] = $name;
            }
        }

        if (! $files) {
            return null;
        }

        natsort($files);
        $files = array_values($files);
        $target = $files[0];

        if (is_string($wanted) && trim($wanted) !== '') {
            $index = $this->sheetIndexByName($zip, $wanted);

            if ($index !== null && isset($files[$index])) {
                $target = $files[$index];
            }
        }

        $xml = $zip->getFromName($target);

        return $xml === false ? null : $xml;
    }

    /** Номын хуудсуудаас нэрээр нь дугаарыг нь олно (0-оос). */
    private function sheetIndexByName(ZipArchive $zip, string $wanted): ?int
    {
        $workbook = $zip->getFromName('xl/workbook.xml');

        if (! is_string($workbook)) {
            return null;
        }

        if (! preg_match_all('/<sheet\b[^>]*\bname="([^"]*)"/u', $workbook, $matches)) {
            return null;
        }

        $needle = $this->fold($wanted);

        foreach ($matches[1] as $index => $name) {
            $candidate = $this->fold(html_entity_decode($name, ENT_QUOTES | ENT_XML1, 'UTF-8'));

            if ($candidate === $needle
                || str_starts_with($candidate, $needle)
                || str_starts_with($needle, $candidate)) {
                return $index;
            }
        }

        return null;
    }

    /** Жижиг үсэг, зайгүй хэлбэр — «Жуух бичиг» ~ «Жуух». */
    private function fold(string $value): string
    {
        return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower(trim($value))) ?: '';
    }

    /**
     * @param  array<int, string>  $shared
     * @return array<int, array<int, string>>
     */
    private function parseSheet(string $xml, array $shared): array
    {
        $dom = new DOMDocument;
        $dom->loadXML($xml, LIBXML_NOENT | LIBXML_NONET);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('s', self::NS);

        /** @var array<int, array<int, string>> $grid мөрийн дугаар => багана => утга */
        $grid = [];
        /** @var list<int> $order уншсан дараалал */
        $order = [];
        $nextRow = 0;

        foreach ($xpath->query('//s:sheetData/s:row') as $row) {
            /** @var DOMElement $row */
            $number = (int) $row->getAttribute('r');
            $number = $number > 0 ? $number : $nextRow + 1;
            $nextRow = max($nextRow, $number);

            $cells = [];

            foreach ($xpath->query('./s:c', $row) as $c) {
                /** @var DOMElement $c */
                $index = $this->columnIndex((string) $c->getAttribute('r'), count($cells));
                $cells[$index] = $this->cellValue($xpath, $c, $shared);
            }

            $grid[$number] = $cells;
            $order[] = $number;
        }

        $this->spreadMerges($xpath, $grid);

        $rows = [];

        foreach ($order as $number) {
            $cells = $grid[$number] ?? [];

            if (! $cells) {
                $rows[] = [];

                continue;
            }

            // Дунд нь хоосон үлдсэн баганыг нөхнө.
            $max = max(array_keys($cells));
            $line = [];

            for ($i = 0; $i <= $max; $i++) {
                $line[] = $cells[$i] ?? '';
            }

            $rows[] = $line;
        }

        return $rows;
    }

    /**
     * Нэгтгэсэн нүднүүдийн утгыг хамрах муж даяар тараана.
     *
     * Excel дээр «Захирамжийн огноо, дугаар» гэх мэт багана олон мөрийг
     * хамарч нэгтгэгддэг. Утга нь зөвхөн зүүн дээд буланд бичигддэг тул
     * бусад мөр нь хоосон орж ирдэг байв.
     *
     * @param  array<int, array<int, string>>  $grid
     */
    private function spreadMerges(DOMXPath $xpath, array &$grid): void
    {
        foreach ($xpath->query('//s:mergeCells/s:mergeCell') as $merge) {
            /** @var DOMElement $merge */
            $ref = (string) $merge->getAttribute('ref');

            if (! preg_match('/^([A-Z]+)([0-9]+):([A-Z]+)([0-9]+)$/i', $ref, $m)) {
                continue;
            }

            $fromCol = $this->columnIndex($m[1].$m[2], 0);
            $fromRow = (int) $m[2];
            $toCol = $this->columnIndex($m[3].$m[4], 0);
            $toRow = (int) $m[4];

            $value = $grid[$fromRow][$fromCol] ?? '';

            if (trim($value) === '') {
                continue;
            }

            for ($r = $fromRow; $r <= $toRow; $r++) {
                if (! array_key_exists($r, $grid)) {
                    continue;
                }

                for ($c = $fromCol; $c <= $toCol; $c++) {
                    if (trim($grid[$r][$c] ?? '') === '') {
                        $grid[$r][$c] = $value;
                    }
                }
            }
        }
    }

    /**
     * @param  array<int, string>  $shared
     */
    private function cellValue(DOMXPath $xpath, DOMElement $c, array $shared): string
    {
        $type = (string) $c->getAttribute('t');

        if ($type === 'inlineStr') {
            $parts = [];

            foreach ($xpath->query('.//s:t', $c) as $t) {
                $parts[] = $t->textContent;
            }

            return trim(implode('', $parts));
        }

        $value = $xpath->query('./s:v', $c)->item(0);

        if (! $value) {
            return '';
        }

        $raw = $value->textContent;

        if ($type === 's') {
            return trim($shared[(int) $raw] ?? '');
        }

        return trim($raw);
    }

    /**
     * "B7" → 1. Хаяг байхгүй бол дарааллаар нь авна.
     */
    private function columnIndex(string $reference, int $fallback): int
    {
        if (! preg_match('/^([A-Z]+)/', $reference, $m)) {
            return $fallback;
        }

        $index = 0;

        foreach (str_split($m[1]) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }
}
