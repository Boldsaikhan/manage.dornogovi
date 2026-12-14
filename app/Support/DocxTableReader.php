<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/**
 * Word (.docx) файлын хүснэгтүүдийг мөр/нүдний энгийн массив болгож уншина.
 */
class DocxTableReader
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    /**
     * @return array<int, array<int, array<int, string>>> Хүснэгт → мөр → нүдний текст
     */
    public function tables(string $path): array
    {
        return array_map(
            static fn (array $section) => $section['rows'],
            $this->sections($path),
        );
    }

    /**
     * Хүснэгт бүрийг түүний өмнөх гарчигтай нь хамт буцаана.
     *
     * Нэг Word файлд «Жуух бичиг», «Өргөмжлөл» хоёр бүртгэл зэрэг
     * байдаг тул аль нь болохыг гарчгаар нь л ялгаж чадна.
     *
     * @return array<int, array{headings: list<string>, rows: array<int, array<int, string>>}>
     */
    public function sections(string $path): array
    {
        $dom = new DOMDocument;
        $dom->loadXML($this->documentXml($path), LIBXML_NOENT | LIBXML_NONET);

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::W);

        $tables = [];

        foreach ($xpath->query('//w:tbl') as $table) {
            $headings = $this->headingsBefore($table);
            $rows = [];

            foreach ($xpath->query('.//w:tr', $table) as $tr) {
                $cells = [];
                $previous = $rows === [] ? [] : $rows[count($rows) - 1];

                foreach ($xpath->query('./w:tc', $tr) as $index => $tc) {
                    /** @var DOMElement $tc */
                    $text = $this->cellText($xpath, $tc);

                    /*
                     * Босоо нэгтгэсэн нүд — утга нь зөвхөн эхний мөрөнд
                     * бичигддэг. «Захирамжийн огноо, дугаар» багана олон
                     * мөрийг хамардаг тул үргэлжлэл бүрд нь хуулна.
                     */
                    if ($text === '' && $this->continuesAbove($xpath, $tc)) {
                        $text = (string) ($previous[$index] ?? '');
                    }

                    $cells[] = $text;
                }

                if ($cells) {
                    $rows[] = $cells;
                }
            }

            if ($rows) {
                $tables[] = ['headings' => $headings, 'rows' => $rows];
            }
        }

        return $tables;
    }

    /**
     * Хүснэгтийн өмнөх догол мөрүүд — ойрхоноос нь эхэлж.
     *
     * Жинхэнэ гарчиг нь хүснэгтэд хамгийн ойр байдаг. Түүнээс дээш
     * журмын тайлбар бичвэрт хоёр шагналын нэр хоёулаа дурдагддаг тул
     * зайг нь харгалзах ёстой.
     *
     * @return list<string>
     */
    private function headingsBefore(DOMElement $table): array
    {
        $lines = [];
        $node = $table->previousSibling;

        while ($node !== null && count($lines) < 6) {
            if ($node instanceof DOMElement && $node->localName === 'tbl') {
                break;
            }

            if ($node instanceof DOMElement && $node->localName === 'p') {
                $text = trim($node->textContent);

                if ($text !== '') {
                    $lines[] = $text;
                }
            }

            $node = $node->previousSibling;
        }

        return $lines;
    }

    /** Дээрх нүдний үргэлжлэл эсэх (w:vMerge, restart биш). */
    private function continuesAbove(DOMXPath $xpath, DOMElement $tc): bool
    {
        foreach ($xpath->query('./w:tcPr/w:vMerge', $tc) as $merge) {
            /** @var DOMElement $merge */
            return $merge->getAttributeNS(self::W, 'val') !== 'restart';
        }

        return false;
    }

    private function documentXml(string $path): string
    {
        $zip = new ZipArchive;

        // RDONLY — эс бөгөөс буруу файлыг хаахад ZipArchive эх файлыг устгаж болно.
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Word файлыг нээж чадсангүй. .docx хэлбэрээр хадгалж дахин оруулна уу.');
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if ($xml === false) {
            throw new RuntimeException('Файлын агуулга уншигдсангүй. .docx хэлбэрээр хадгалж дахин оруулна уу.');
        }

        return $xml;
    }

    private function cellText(DOMXPath $xpath, DOMElement $tc): string
    {
        $parts = [];

        foreach ($xpath->query('.//w:p', $tc) as $p) {
            $line = [];

            /*
             * Мөр таслагчийг (w:br) алгасвал «Дагвасамбуугийн» ба
             * «Чинтогтох» хоёр нийлж нэг үг болдог байв.
             */
            foreach ($xpath->query('.//w:t|.//w:br|.//w:cr', $p) as $node) {
                $line[] = $node->localName === 't' ? $node->textContent : "
";
            }

            $line = trim((string) preg_replace('/[ \t]+/u', ' ', implode('', $line)));

            if ($line !== '') {
                $parts[] = $line;
            }
        }

        return trim(implode("\n", $parts));
    }
}
