<?php

/**
 * Нэгтгэсэн Excel номноос «АЗД шагнал — өргөмжлөл, жуух»-ын JSON бэлдэнэ.
 *
 *   php scripts/build_governor_honor_workbook.php <ном.xlsx> <гаралт.json>
 *
 * Хуудас бүрийн нэрнээс он, төрлийг нь салгана: «Жуух бичиг_2026».
 */

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\AwardController;
use App\Support\AwardImporter;
use App\Support\ModuleRowImporter;
use App\Support\XlsxTableReader;

$source = $argv[1] ?? '';
$target = $argv[2] ?? 'database/data/governor_honor_workbook.json';

if (! is_file($source)) {
    fwrite(STDERR, "Ном олдсонгүй: {$source}\n");

    exit(1);
}

$zip = new ZipArchive;
$zip->open($source, ZipArchive::RDONLY);
preg_match_all('/<sheet\b[^>]*\bname="([^"]*)"/u', (string) $zip->getFromName('xl/workbook.xml'), $m);
$zip->close();

$columnsFor = new ReflectionMethod(AwardController::class, 'columnsFor');
$columnsFor->setAccessible(true);
$columns = $columnsFor->invoke(app(AwardController::class), 'governor_honor');

$fieldsOf = new ReflectionMethod(AwardImporter::class, 'fields');
$fieldsOf->setAccessible(true);
$importer = app(AwardImporter::class);
$fields = $fieldsOf->invoke($importer, $columns);

$tidy = new ReflectionMethod(AwardImporter::class, 'tidy');
$tidy->setAccessible(true);

$rowsImporter = app(ModuleRowImporter::class);
$entries = [];

foreach ($m[1] as $sheet) {
    $name = html_entity_decode($sheet, ENT_QUOTES | ENT_XML1, 'UTF-8');

    if (! preg_match('/(\d{4})\s*$/u', $name, $year)) {
        fwrite(STDERR, "Он танигдсангүй: {$name}\n");

        continue;
    }

    $subtype = str_contains(mb_strtolower($name), 'жуух') ? 'juukh' : 'orgomjol';

    $raw = app(XlsxTableReader::class)->rows($source, $name);
    $analysed = $rowsImporter->analyse($raw, $fields);
    $built = $rowsImporter->build($analysed['rows'], $analysed['mapping'], $fields);

    $kept = 0;

    foreach ($built as $entry) {
        $entry = $tidy->invoke($importer, array_filter(
            $entry,
            fn ($value) => $value !== null && $value !== '',
        ));

        $surname = trim((string) ($entry['surname'] ?? ''));
        $given = trim((string) ($entry['given_name'] ?? ''));

        // Хүний нэргүй мөр (он тусгаарлагч гэх мэт) хэрэггүй.
        if ($surname === '' && $given === '') {
            continue;
        }

        $entries[] = [
            'year' => (int) $year[1],
            'subtype' => $subtype,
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

    printf("%-24s %-10s %d\n", $name, $subtype, $kept);
}

file_put_contents($target, json_encode([
    'category' => 'governor_honor',
    'source' => basename($source),
    'total' => count($entries),
    'entries' => $entries,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

echo 'НИЙТ: '.count($entries)." мөр → {$target}\n";
