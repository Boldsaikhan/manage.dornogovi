<?php

namespace App\Support;

use RuntimeException;

/**
 * Word, Excel, PDF файлаас хүснэгтийн мөрүүдийг нэг хэлбэрээр уншина.
 */
class TabularFileReader
{
    public const EXTENSIONS = ['docx', 'docm', 'xlsx', 'xlsm', 'pdf'];

    public function __construct(
        private readonly DocxTableReader $docx,
        private readonly XlsxTableReader $xlsx,
        private readonly PdfTableReader $pdf,
    ) {}

    /**
     * @param  string|null  $sheet Excel дээр уншина гэсэн хуудасны нэр.
     * @return array<int, array<int, string>>
     */
    public function rows(string $path, string $extension, ?string $sheet = null): array
    {
        return match (strtolower($extension)) {
            'docx', 'docm' => $this->wordRows($path, $sheet),
            'xlsx', 'xlsm' => $this->xlsx->rows($path, $sheet),
            'pdf' => $this->pdf->rows($path),
            default => throw new RuntimeException('Зөвхөн Word (.docx), Excel (.xlsx), PDF файл дэмжинэ.'),
        };
    }

    /**
     * Word файлаас нэг бүртгэлийн хүснэгтийг сонгоно.
     *
     * Нэг файлд «Жуух бичиг», «Өргөмжлөл» хоёр бүртгэл зэрэг байж
     * болох тул хүснэгтийн өмнөх гарчгаар нь ялгана. Хүснэгтэд хамгийн
     * ойр дурдагдсан нь хожино — журмын урд талын тайлбар бичвэрт хоёр
     * нэр хоёулаа дурдагддаг тул зайг нь харгалзах ёстой.
     *
     * Таарах хүснэгт олдохгүй бол бүх хүснэгтийг нийлүүлнэ.
     *
     * @return array<int, array<int, string>>
     */
    private function wordRows(string $path, ?string $wanted): array
    {
        $sections = $this->docx->sections($path);

        // Нэг, хоёр баганатай нь бүртгэл биш — жагсаалт, тайлбар.
        $candidates = array_values(array_filter(
            $sections,
            static fn (array $section) => count($section['rows'][0] ?? []) >= 3,
        ));

        if ($candidates === []) {
            return $this->flatten(array_map(
                static fn (array $section) => $section['rows'],
                $sections,
            ));
        }

        if (count($candidates) === 1) {
            return $candidates[0]['rows'];
        }

        $needle = $this->fold((string) $wanted);

        if ($needle !== '') {
            $best = null;
            $bestDistance = PHP_INT_MAX;

            foreach ($candidates as $section) {
                foreach ($section['headings'] as $distance => $line) {
                    if (! str_contains($this->fold($line), $needle)) {
                        continue;
                    }

                    if ($distance < $bestDistance) {
                        $bestDistance = $distance;
                        $best = $section;
                    }

                    break;
                }
            }

            if ($best !== null) {
                return $best['rows'];
            }
        }

        /*
         * Таарах гарчиг олдсонгүй. Word-д нэг бүртгэл олон хуудсанд
         * тасарч, хэд хэдэн хүснэгт болдог тул тэднийг нийлүүлэх ёстой.
         * Гэхдээ зэрэгцээ байгаа өөр зориулалтын хүснэгтийг (жишээ нь
         * дүнгийн хураангуй) оруулж болохгүй — хамгийн урт хүснэгттэй
         * ижил баганатайг нь л авна.
         */
        $longest = $candidates[0];

        foreach ($candidates as $section) {
            if (count($section['rows']) > count($longest['rows'])) {
                $longest = $section;
            }
        }

        $width = count($longest['rows'][0] ?? []);

        $same = array_values(array_filter(
            $candidates,
            static fn (array $section) => count($section['rows'][0] ?? []) === $width,
        ));

        return $this->flatten(array_column($same, 'rows'));
    }

    /** Жижиг үсэг, зайгүй хэлбэр — «Жуух Бичиг» ~ «жуух». */
    private function fold(string $value): string
    {
        return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower(trim($value))) ?: '';
    }

    /**
     * @param  array<int, array<int, array<int, string>>>  $tables
     * @return array<int, array<int, string>>
     */
    private function flatten(array $tables): array
    {
        $rows = [];

        foreach ($tables as $table) {
            foreach ($table as $row) {
                $rows[] = $row;
            }
        }

        return $rows;
    }
}
