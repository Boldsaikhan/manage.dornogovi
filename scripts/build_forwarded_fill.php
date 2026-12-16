<?php

/**
 * «Дээд байгууллагад уламжилсан» огноог эх бүртгэлүүдээс цуглуулна.
 *
 *   php scripts/build_forwarded_fill.php <хавтас> <гаралт.json>
 *
 * Хавтас доторх Excel, Word бүртгэл бүрийн толгойг нэрээр нь таньж,
 * хүнийг нь регистр эсвэл овог нэрээр нь тэмдэглэж, уламжилсан
 * албан бичгийн огноо, дугаарыг салгана.
 *
 * Огноо нь уншигдаагүй мөрийг огт оруулахгүй — байхгүй огноог зохиохгүй.
 */

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\DocxTableReader;
use App\Support\LooseDate;
use App\Support\XlsxTableReader;

$dir = $argv[1] ?? '';
$target = $argv[2] ?? 'database/data/forwarded_fill.json';

if (! is_dir($dir)) {
    fwrite(STDERR, "Хавтас олдсонгүй: {$dir}\n");
    exit(1);
}

$t = static fn ($v): string => trim((string) preg_replace('/\s+/u', ' ', str_replace("\n", ' ', (string) $v)));

/** Толгойн бичвэрээс уламжилсан байгууллагын нэрийг тогтооно. */
$orgOf = static function (string $header): ?string {
    if (preg_match('/МУЕТГ|Ерөнхийлөгчийн\s+Тамгын/ui', $header) === 1) {
        return 'Ерөнхийлөгчийн Тамгын газар';
    }

    if (preg_match('/ИТХ|Иргэдийн\s+Төлөөлөгчдийн/ui', $header) === 1) {
        return 'Аймгийн Иргэдийн Төлөөлөгчдийн Хурал';
    }

    if (preg_match('/Дээд\s+байгууллага/ui', $header) === 1) {
        return 'Дээд байгууллага';
    }

    return null;
};

/** «1/52», «48-р а/б» → албан бичгийн дугаар. */
$numberOf = static function (string $text): ?string {
    if (preg_match('/(\d+\s*\/\s*\d+)/u', $text, $m) === 1) {
        return str_replace(' ', '', $m[1]);
    }

    if (preg_match('/(\d+)\s*-?\s*р\s*а\s*\/\s*б/u', $text, $m) === 1) {
        return $m[1];
    }

    return null;
};

/**
 * Хүснэгтийн толгой мөрийг олж, хэрэгтэй баганыг нь тэмдэглэнэ.
 *
 * @param  list<list<string>>  $rows
 * @return array{row:int, map:array<string,int>, orgs:array<int,string>}|null
 */
$layoutOf = static function (array $rows) use ($t, $orgOf): ?array {
    foreach (array_slice($rows, 0, 10, true) as $r => $row) {
        $map = [];
        $orgs = [];

        foreach ($row as $i => $cell) {
            $h = $t($cell);

            if ($h === '') {
                continue;
            }

            if (preg_match('/^Овог\s*,?\s*нэр/ui', $h)) {
                $map['full_name'] = $i;
            } elseif (preg_match('/^Овог$/ui', $h)) {
                $map['surname'] = $i;
            } elseif (preg_match('/^Нэр$/ui', $h)) {
                $map['given_name'] = $i;
            } elseif (preg_match('/Регистр/ui', $h)) {
                $map['register_no'] = $i;
            } elseif (preg_match('/Тодорхойлсон\s+он/ui', $h)) {
                $map['year'] = $i;
            } elseif (preg_match('/уламжилсан|хүргүүлсэн/ui', $h) && ($org = $orgOf($h)) !== null) {
                $orgs[$i] = $org;
            }
        }

        $hasPerson = isset($map['full_name']) || (isset($map['surname']) && isset($map['given_name']));

        if ($hasPerson && $orgs !== []) {
            return ['row' => $r, 'map' => $map, 'orgs' => $orgs];
        }
    }

    return null;
};

/** Нэг хүснэгтээс бүртгэл цуглуулна. */
$collect = static function (array $rows, string $where, ?int $sheetYear) use ($t, $layoutOf, $numberOf, &$entries, &$stat): void {
    $layout = $layoutOf($rows);

    if ($layout === null) {
        printf("  %-46s — толгой таниагүй\n", $where);

        return;
    }

    ['row' => $headRow, 'map' => $map, 'orgs' => $orgs] = $layout;
    $kept = 0;

    foreach (array_slice($rows, $headRow + 1) as $row) {
        $cell = static fn (?int $i): string => $i === null ? '' : $t($row[$i] ?? '');

        $surname = $cell($map['surname'] ?? null);
        $given = $cell($map['given_name'] ?? null);

        // «Овог нэр» нэг нүдэнд бичигдсэн байж болно.
        if ($given === '' && isset($map['full_name'])) {
            $parts = preg_split('/\s+/u', $cell($map['full_name']), -1, PREG_SPLIT_NO_EMPTY) ?: [];

            if (count($parts) > 1) {
                $given = (string) array_pop($parts);
                $surname = implode(' ', $parts);
            }
        }

        $register = $cell($map['register_no'] ?? null);

        if ($register === '' && ($surname === '' || $given === '')) {
            continue;
        }

        // Хүснэгтийн дотор дахин суусан толгой мөр — хүн биш.
        if (in_array($given, ['Нэр', 'Овог'], true) || preg_match('/Регистр/ui', $register) === 1) {
            continue;
        }

        $picked = null;

        foreach ($orgs as $index => $org) {
            $value = $cell($index);

            if ($value === '') {
                continue;
            }

            $date = LooseDate::parse($value);

            if ($date !== null) {
                $picked = ['org' => $org, 'date' => $date, 'no' => $numberOf($value)];

                break;
            }
        }

        if ($picked === null) {
            $stat['noDate']++;

            continue;
        }

        /*
         * Нэг хүн олон жилийн бүртгэлтэй байдаг тул оныг нь заавал
         * дагуулна — эс бөгөөс аль мөрийнх нь огноо болох нь мэдэгдэхгүй.
         *
         * Он нь хуудасны нэр эсвэл «Тодорхойлсон он» баганаас мэдэгдэнэ.
         * Хоёулаа байхгүй бол уламжилсан албан бичгийн оныг авна —
         * тэр нь эх бичигт байгаа огноо, зохиосон утга биш.
         */
        $year = $sheetYear;

        if ($year === null && isset($map['year'])) {
            $written = (int) preg_replace('/\D/', '', $cell($map['year']));
            $year = $written >= 1990 && $written <= 2100 ? $written : null;
        }

        $year ??= (int) substr($picked['date'], 0, 4);

        $entries[] = array_filter([
            'year' => $year,
            'register_no' => $register ?: null,
            'surname' => $surname ?: null,
            'given_name' => $given ?: null,
            'supporting_org' => $picked['org'],
            'forwarded_on' => $picked['date'],
            'forwarded_letter_no' => $picked['no'],
        ], static fn ($v) => $v !== null && $v !== '');

        $kept++;
    }

    $stat['kept'] += $kept;
    printf("  %-46s %d мөр\n", $where, $kept);
};

$entries = [];
$stat = ['kept' => 0, 'noDate' => 0];

foreach (scandir($dir) ?: [] as $file) {
    $path = $dir.'/'.$file;

    if (! is_file($path)) {
        continue;
    }

    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    echo $file."\n";

    if ($ext === 'xlsx' || $ext === 'xlsm') {
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::RDONLY);
        preg_match_all('/<sheet\b[^>]*\bname="([^"]*)"/u', (string) $zip->getFromName('xl/workbook.xml'), $sheets);
        $zip->close();

        $fileYear = preg_match('/(?:19|20)\d{2}/u', $file, $fm) === 1 ? (int) $fm[0] : null;

        foreach ($sheets[1] as $sheet) {
            $sheetYear = preg_match('/^(?:19|20)\d{2}$/u', trim($sheet)) === 1 ? (int) trim($sheet) : $fileYear;

            $collect(app(XlsxTableReader::class)->rows($path, $sheet), '['.$sheet.']', $sheetYear);
        }

        continue;
    }

    if ($ext === 'docx' || $ext === 'docm') {
        // Word бүртгэлд хэд хэдэн оны хүснэгт нийлсэн байдаг тул
        // файлын нэрнээс он таахгүй — мөр бүрийнхээ огноогоор нь авна.
        foreach (app(DocxTableReader::class)->sections($path) as $i => $section) {
            $collect($section['rows'], '[хүснэгт '.$i.']', null);
        }
    }
}

file_put_contents($target, json_encode([
    'category' => 'state_high',
    'source' => basename($dir),
    'total' => count($entries),
    'entries' => $entries,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

printf("\nНИЙТ: %d мөр (огноогүй тул алгассан %d) → %s\n", $stat['kept'], $stat['noDate'], $target);
