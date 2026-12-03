<?php

/**
 * «АЗД шагнал — өргөмжлөл, жуух» бүртгэлийн эх файлуудаас JSON бэлдэнэ.
 *
 *   php scripts/build_governor_honor_awards.php file database/data/governor_honor_awards.json
 *
 * Excel номонд «Өргөмжлөл», «Жуух» хоёр хуудас, Word-д нэг файлд хоёр
 * хүснэгт байж болно — тус бүрийг он, төрлөөр нь ялгаж бичнэ.
 */

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\AwardController;
use App\Support\AwardImporter;
use App\Support\DocxTableReader;
use App\Support\ModuleRowImporter;
use App\Support\XlsxTableReader;

$source = $argv[1] ?? 'file';
$target = $argv[2] ?? 'database/data/governor_honor_awards.json';

/** Эх файл → он, төрөл, хуудас/хүснэгт. */
$plan = [
    ['file' => 'ЖУУХ, ӨРГӨМЖЛӨЛ 2025ОН.xlsx', 'year' => 2025, 'subtype' => 'orgomjol', 'sheet' => 'Өргөмжлөл'],
    ['file' => 'ЖУУХ, ӨРГӨМЖЛӨЛ 2025ОН.xlsx', 'year' => 2025, 'subtype' => 'juukh', 'sheet' => 'Жуух'],
    ['file' => 'ЖУУХ, ӨРГӨМЖЛӨЛ 2026 ОН.xlsx', 'year' => 2026, 'subtype' => 'orgomjol', 'sheet' => 'Өргөмжлөл'],
    ['file' => 'ЖУУХ, ӨРГӨМЖЛӨЛ 2026 ОН.xlsx', 'year' => 2026, 'subtype' => 'juukh', 'sheet' => 'Жуух'],
    ['file' => '2021.docx', 'year' => 2021, 'subtype' => 'juukh', 'table' => 0],
    ['file' => '2021.docx', 'year' => 2021, 'subtype' => 'orgomjol', 'table' => 2],
    ['file' => 'ЖУУХ-2022.docx', 'year' => 2022, 'subtype' => 'juukh', 'table' => 0],
    ['file' => 'ЖУУХ-2023.docx', 'year' => 2023, 'subtype' => 'juukh', 'table' => 0],
    ['file' => 'ЖУУХ-2024.docx', 'year' => 2024, 'subtype' => 'juukh', 'table' => 0],
];

$columnsFor = new ReflectionMethod(AwardController::class, 'columnsFor');
$columnsFor->setAccessible(true);
$columns = $columnsFor->invoke(app(AwardController::class), 'governor_honor');

$fieldsOf = new ReflectionMethod(AwardImporter::class, 'fields');
$fieldsOf->setAccessible(true);
$fields = $fieldsOf->invoke(app(AwardImporter::class), $columns);

$tidy = new ReflectionMethod(AwardImporter::class, 'tidy');
$tidy->setAccessible(true);
$importer = app(AwardImporter::class);

$rowsImporter = app(ModuleRowImporter::class);
$entries = [];
$summary = [];

foreach ($plan as $step) {
    $path = $source.'/'.$step['file'];

    if (! is_file($path)) {
        fwrite(STDERR, "ОЛДСОНГҮЙ: {$path}\n");

        continue;
    }

    $raw = isset($step['sheet'])
        ? app(XlsxTableReader::class)->rows($path, $step['sheet'])
        : (app(DocxTableReader::class)->tables($path)[$step['table']] ?? []);

    $analysed = $rowsImporter->analyse($raw, $fields);
    $built = $rowsImporter->build($analysed['rows'], $analysed['mapping'], $fields);

    $kept = 0;

    foreach ($built as $entry) {
        $entry = $tidy->invoke($importer, array_filter(
            $entry,
            fn ($value) => $value !== null && $value !== '',
        ));

        if (trim((string) ($entry['surname'] ?? '')) === ''
            && trim((string) ($entry['given_name'] ?? '')) === '') {
            continue;
        }

        $entries[] = [
            'year' => $step['year'],
            'subtype' => $step['subtype'],
            'surname' => $entry['surname'] ?? null,
            'given_name' => $entry['given_name'] ?? null,
            'register_no' => $entry['register_no'] ?? null,
            'work_sector' => $entry['work_sector'] ?? null,
            'job_title' => $entry['job_title'] ?? null,
            'total_years' => $entry['total_years'] ?? null,
            'position_years' => $entry['position_years'] ?? null,
            'order_ref' => $entry['order_ref'] ?? null,
            'award_note' => $entry['award_note'] ?? null,
        ];
        $kept++;
    }

    $summary[] = sprintf('%-30s %-10s %d  → %d', $step['file'], $step['subtype'], $step['year'], $kept);
}

file_put_contents($target, json_encode([
    'category' => 'governor_honor',
    'source' => 'ЖУУХ, ӨРГӨМЖЛӨЛ 2021-2026',
    'total' => count($entries),
    'entries' => $entries,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

echo implode("\n", $summary)."\n";
echo 'НИЙТ: '.count($entries)." мөр → {$target}\n";
