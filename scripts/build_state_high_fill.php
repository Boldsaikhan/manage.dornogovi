<?php

/**
 * Нэгтгэсэн номноос «Төрийн дээд одон, медаль»-ын мэдээллийг гүйцээхэд
 * зориулсан JSON бэлдэнэ.
 *
 *   php scripts/build_state_high_fill.php <ном.xlsx> <гаралт.json>
 *
 * Шинэ хүн нэмэхгүй — энэ JSON нь бүртгэлтэй мөрийн хоосон талбарыг
 * нөхөхөд л хэрэглэгдэнэ.
 */

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\XlsxTableReader;

$source = $argv[1] ?? '';
$target = $argv[2] ?? 'database/data/state_high_fill.json';

if (! is_file($source)) {
    fwrite(STDERR, "Ном олдсонгүй: {$source}\n");

    exit(1);
}

/** Текстээс огноог салгана: 2018.02.12 / 2021-01-14 */
$dateOf = static function (string $text): ?string {
    if (preg_match('/(\d{4})[.\-\/](\d{1,2})[.\-\/](\d{1,2})/u', $text, $m) !== 1) {
        return null;
    }

    [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];

    return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
};

/** «14-р зарлиг» → 14,  «1/52» → 1/52,  «17-р а/б» → 17 */
$numberOf = static function (string $text): ?string {
    if (preg_match('/(\d+)\s*-?\s*р\s*(зарлиг|а\/б)/u', $text, $m) === 1) {
        return $m[1];
    }

    if (preg_match('/(\d+\s*\/\s*\d+)/u', $text, $m) === 1) {
        return str_replace(' ', '', $m[1]);
    }

    return null;
};

/** Уламжилсан байгууллагын багана → нэр. */
$orgColumns = [
    19 => 'Дээд байгууллага',
    20 => 'Ерөнхийлөгчийн Тамгын газар',
    21 => 'Аймгийн Иргэдийн Төлөөлөгчдийн Хурал',
    22 => 'Монгол Улсын Ерөнхийлөгчийн Тамгын газар',
];

$zip = new ZipArchive;
$zip->open($source, ZipArchive::RDONLY);
preg_match_all('/<sheet\b[^>]*\bname="([^"]*)"/u', (string) $zip->getFromName('xl/workbook.xml'), $sheets);
$zip->close();

$entries = [];

foreach ($sheets[1] as $sheet) {
    $name = html_entity_decode($sheet, ENT_QUOTES | ENT_XML1, 'UTF-8');

    if (preg_match('/^\d{4}$/', $name) !== 1) {
        continue;
    }

    $rows = app(XlsxTableReader::class)->rows($source, $name);
    $kept = 0;

    foreach (array_slice($rows, 1) as $row) {
        $cell = static fn (int $i) => trim((string) preg_replace('/\s+/u', ' ', $row[$i] ?? ''));

        /*
         * 2021 оны хуудсанд өөр бүтэцтэй хүснэгт нийлүүлж тавьсан:
         * тэнд овог нэр, регистр, албан тушаал нь огт өөр баганад
         * байна. Регистр нь 17-р баганад байгаагаар нь танина.
         */
        $looksLikeRegister = static fn (string $v) => preg_match(
            '/^[А-ЯӨҮЁа-яөүё]{2}\s*\d{8}$/u',
            preg_replace('/\s+/u', '', $v) ?? '',
        ) === 1;

        if ($looksLikeRegister($cell(17)) && ! $looksLikeRegister($cell(5))) {
            $entries[] = array_filter([
                'year' => (int) $name,
                'surname' => $cell(3) ?: null,
                'given_name' => $cell(16) ?: null,
                'register_no' => $cell(17) ?: null,
                'position' => $cell(5) ?: null,
                'address' => $cell(20) ?: null,
                'nominated_award' => $cell(18) ?: null,
                'certificate_number' => $cell(14) ?: null,
            ], static fn ($v) => $v !== null && $v !== '');
            $kept++;

            continue;
        }

        $surname = $cell(2);
        $given = $cell(3);

        // Овог нэр нэг нүдэнд бичигдсэн байж болно.
        if ($given === '' && $cell(4) !== '') {
            $parts = preg_split('/\s+/u', $cell(4), -1, PREG_SPLIT_NO_EMPTY) ?: [];

            if (count($parts) > 1) {
                $given = (string) array_pop($parts);
                $surname = implode(' ', $parts);
            }
        }

        if ($surname === '' && $given === '' && $cell(5) === '') {
            continue;
        }

        // Хүснэгтийн дотор дахин суусан толгой мөр — хүн биш.
        if (in_array($given, ['Овог', 'Нэр'], true) || $cell(5) === 'Регистрийн дугаар') {
            continue;
        }

        $entry = [
            'year' => (int) $name,
            'surname' => $surname ?: null,
            'given_name' => $given ?: null,
            'register_no' => $cell(5) ?: null,
            'position' => $cell(8) ?: null,
            'address' => $cell(9) ?: null,
            'work_sector' => $cell(10) ?: null,
            'profession' => $cell(11) ?: null,
            'years_in_country' => $cell(13) ?: null,
            'nominated_award' => $cell(14) ?: null,
            'last_award' => $cell(15) ?: null,
        ];

        /*
         * Аймгийн зөвлөлөөс тодорхойлсон огноо, тогтоолын дугаар.
         *
         * Зарим мөрөнд эдгээр багана руу хүний нэр шилжиж орсон байдаг
         * тул огноо нь зөв танигдсан үед л хосыг нь авна — эс бөгөөс
         * хог мэдээлэл бүртгэлд орно.
         */
        $certified = $dateOf($cell(16));

        if ($certified !== null) {
            $entry['certified_on'] = $certified;
            $resolution = $cell(17);

            if ($resolution !== '' && preg_match('/^[\d\/\-\. ]{1,20}$/u', $resolution) === 1) {
                $entry['certificate_number'] = trim($resolution);
            }
        }

        // Зарлигийн огноо, дугаар.
        $decree = $cell(18);

        if ($decree !== '') {
            $entry['award_date'] = $dateOf($decree);
            $entry['resolution_number'] = $numberOf($decree);
        }

        /*
         * «Уламжилсан» дөрвөн баганыг бүгдийг нь харна.
         *
         * Эхний дүүрсэн нүдэнд нь «Аймгийн ИТХ шууд явуулахаар авсан.»
         * гэх мэт тэмдэглэл байж, огноо нь өөр баганад бичигдсэн
         * тохиолдол бий — зөвхөн эхнийхийг нь харвал тэр нь алдагдана.
         */
        $picked = null;

        foreach ($orgColumns as $index => $org) {
            $value = $cell($index);

            if ($value === '') {
                continue;
            }

            $date = $dateOf($value);

            // Эхний дүүрсэн нүдийг нөөцөд авна, огноотойг нь илүүд үзнэ.
            if ($picked === null || ($date !== null && $picked['date'] === null)) {
                $picked = ['org' => $org, 'date' => $date, 'no' => $numberOf($value)];
            }

            if ($date !== null) {
                break;
            }
        }

        if ($picked !== null) {
            $entry['supporting_org'] = $picked['org'];
            $entry['forwarded_on'] = $picked['date'];
            $entry['forwarded_letter_no'] = $picked['no'];
        }

        $entries[] = array_filter($entry, static fn ($v) => $v !== null && $v !== '');
        $kept++;
    }

    printf("%-8s %d\n", $name, $kept);
}

file_put_contents($target, json_encode([
    'category' => 'state_high',
    'source' => basename($source),
    'total' => count($entries),
    'entries' => $entries,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

echo 'НИЙТ: '.count($entries)." мөр → {$target}\n";
