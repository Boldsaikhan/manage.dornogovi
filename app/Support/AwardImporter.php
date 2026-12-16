<?php

namespace App\Support;

use App\Models\Award;

/**
 * Шагналын бүртгэлд Excel мөрүүдийг толгойгоор тааруулж оруулна.
 */
class AwardImporter
{
    /** Бөглөх горимд хөндөж болох талбарууд. */
    private const FILLABLE = [
        'received_award', 'award_date', 'resolution_number',
        'certified_on', 'certificate_number',
        'nominated_award', 'last_award', 'last_award_date',
        'supporting_org', 'forwarded_on', 'forwarded_letter_no',
        'work_sector', 'profession', 'job_title', 'position', 'address',
        'total_years', 'position_years', 'years_in_country',
        'order_ref', 'award_note', 'notes',
    ];

    /** Уламжилсан талбарууд — хоорондоо салшгүй хос. */
    private const FORWARDING = [
        'supporting_org', 'forwarded_on', 'forwarded_letter_no',
    ];

    public function __construct(private readonly ModuleRowImporter $rows) {}

    /**
     * @param  array<int, array<int, string>>  $tableRows
     * @param  list<array<string, mixed>>  $columns
     * @return array{
     *     headers: list<string>,
     *     mapping: array<string, int|null>,
     *     fields: array<string, string>,
     *     rows: array<int, array<int, string>>,
     *     entries: list<array<string, mixed>>,
     *     total: int
     * }
     */
    public function preview(array $tableRows, array $columns): array
    {
        $fields = $this->fields($columns);
        $analysed = $this->rows->analyse($tableRows, $fields);
        $entries = $this->rows->build($analysed['rows'], $analysed['mapping'], $fields);

        return [
            'headers' => array_values($analysed['headers']),
            'mapping' => $analysed['mapping'],
            'fields' => collect($fields)->mapWithKeys(fn (array $field) => [$field['name'] => $field['label']])->all(),
            'rows' => array_slice($analysed['rows'], 0, 400),
            'entries' => $entries,
            'total' => count($entries),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     * @param  array{category: string, subtype?: string|null, year?: int|null, created_by?: int|null}  $defaults
     */
    public function store(array $entries, array $defaults): int
    {
        $created = 0;

        foreach (array_values($entries) as $entry) {
            if (! is_array($entry) || $created >= 400) {
                continue;
            }

            $payload = $this->tidy(array_merge($defaults, array_filter(
                $entry,
                fn ($value) => $value !== null && $value !== '',
            )));

            if ($this->isBlankRow($payload)) {
                continue;
            }

            $year = (int) ($payload['year'] ?? $defaults['year'] ?? date('Y'));
            $parsed = MongolianRegister::parse(
                is_string($payload['register_no'] ?? null) ? $payload['register_no'] : null,
                $year,
            );

            if ($parsed !== null) {
                $payload['register_no'] = $parsed['register'];
                $payload['age'] = $parsed['age'];
                $payload['gender'] = $parsed['gender'];
            }

            if (empty($payload['year'])) {
                $payload['year'] = $year;
            }

            $names = app(AwardNameNormalizer::class);

            foreach (['nominated_award', 'received_award', 'award_name'] as $nameField) {
                if (array_key_exists($nameField, $payload) && is_string($payload[$nameField] ?? null)) {
                    $payload[$nameField] = $names->canonicalize($payload[$nameField]);
                }
            }

            [$lastAward, $lastAwardDate] = $names->splitLastAward(
                is_string($payload['last_award'] ?? null) ? $payload['last_award'] : null,
                $payload['last_award_date'] ?? null,
            );

            Award::query()->create([
                'category' => $defaults['category'],
                'subtype' => $defaults['subtype'] ?? null,
                'year' => $payload['year'] ?? $year,
                'surname' => $payload['surname'] ?? null,
                'given_name' => $payload['given_name'] ?? null,
                'register_no' => $payload['register_no'] ?? null,
                'age' => $payload['age'] ?? null,
                'gender' => $payload['gender'] ?? null,
                'nominated_award' => $payload['nominated_award'] ?? null,
                'years_in_country' => $payload['years_in_country'] ?? null,
                'years_in_sector' => $payload['years_in_sector'] ?? null,
                'award_date' => $payload['award_date'] ?? null,
                'resolution_number' => $payload['resolution_number'] ?? null,
                'position' => $payload['position'] ?? null,
                'address' => $payload['address'] ?? null,
                'last_award' => $lastAward,
                'last_award_date' => $lastAwardDate,
                'supporting_org' => $payload['supporting_org'] ?? null,
                'forwarded_on' => $payload['forwarded_on'] ?? null,
                'forwarded_letter_no' => $payload['forwarded_letter_no'] ?? null,
                'received_award' => $payload['received_award'] ?? null,
                'presidential_letter' => $payload['presidential_letter'] ?? null,
                'award_name' => $payload['award_name'] ?? null,
                'work_sector' => $payload['work_sector'] ?? null,
                'profession' => $payload['profession'] ?? null,
                'job_title' => $payload['job_title'] ?? null,
                'total_years' => $payload['total_years'] ?? null,
                'position_years' => $payload['position_years'] ?? null,
                'order_ref' => $payload['order_ref'] ?? null,
                'award_note' => $payload['award_note'] ?? null,
                'notes' => $payload['notes'] ?? null,
                'created_by' => $defaults['created_by'] ?? null,
            ]);

            $created++;
        }

        return $created;
    }

    /**
     * Шинээр нэмэхгүй — байгаа бүртгэлийн хоосон талбарыг бөглөнө.
     *
     * Гардуулах жагсаалт зэрэг эх сурвалжаас ирсэн мөрийг системд
     * байгаа хүнтэй нь регистрээр, эс бөгөөс овог нэрээр нь тулгана.
     * Нэр давхардсан бол аль нь болох нь тодорхойгүй тул хөндөхгүй.
     *
     * @param  list<array<string, mixed>>  $entries
     * @param  array{category: string, subtype?: string|null}  $defaults
     * @return array{filled: int, skipped: int, missing: int, unmatched: list<string>}
     */
    public function fill(array $entries, array $defaults, bool $dry = false): array
    {
        $names = app(AwardNameNormalizer::class);
        $index = $this->indexOf((string) $defaults['category']);
        $filled = 0;
        $skipped = 0;
        $unmatched = [];

        foreach (array_values($entries) as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $entry = $this->tidy(array_filter(
                $entry,
                fn ($value) => $value !== null && $value !== '',
            ));

            $award = $this->findExisting($entry, $index);

            if ($award === null) {
                $unmatched[] = trim(
                    trim((string) ($entry['surname'] ?? '')).' '.trim((string) ($entry['given_name'] ?? ''))
                );

                continue;
            }

            $changed = false;

            /*
             * Уламжилсан огноо нь байгууллагатайгаа хос.
             *
             * Нэг хүнийг дээд байгууллагад ч, Ерөнхийлөгчийн Тамгын
             * газарт ч өөр өөр огноогоор уламжилсан байдаг. Бүртгэлд
             * аль нэг байгууллага нь бичигдсэн бол өөр байгууллагын
             * огноог тавих нь буруу хос үүсгэнэ — тэр тохиолдолд
             * уламжилсан талбаруудыг хөндөхгүй.
             */
            $recordedOrg = $this->orgKey((string) $award->supporting_org);
            $entryOrg = $this->orgKey((string) ($entry['supporting_org'] ?? ''));
            $orgClash = $recordedOrg !== '' && $entryOrg !== '' && $recordedOrg !== $entryOrg;

            /*
             * Нэг хүнийг олон жил дараалан өргөн мэдүүлсэн байдаг.
             *
             * Уламжилсан албан бичиг нь тухайн удаагийн мэдүүлэгтэйгээ
             * нэг онд, эсвэл оны зааг давсан бол дараа оных нь эхэнд
             * бичигддэг. Үүнээс хол зөрсөн огноо нь өөр удаагийнх тул
             * энэ мөрөнд хамаарахгүй.
             */
            $entryYear = (int) ($entry['year'] ?? 0);
            $awardYear = (int) $award->year;
            $yearClash = $entryYear > 0 && $awardYear > 0 && abs($entryYear - $awardYear) > 1;

            // Хоёрын аль нэг нь таарахгүй бол уламжилсан хэсгийг хөндөхгүй.
            $skipForwarding = $orgClash || $yearClash;

            foreach (self::FILLABLE as $field) {
                if ($skipForwarding && in_array($field, self::FORWARDING, true)) {
                    continue;
                }

                $value = trim((string) ($entry[$field] ?? ''));

                // Байгаа утгыг дарж бичихгүй — зөвхөн хоосныг нөхнө.
                if ($value === '' || trim((string) $award->{$field}) !== '') {
                    continue;
                }

                if (in_array($field, ['nominated_award', 'received_award', 'award_name'], true)) {
                    $value = (string) $names->canonicalize($value);
                }

                $award->{$field} = $value;
                $changed = true;
            }

            if (! $changed) {
                $skipped++;

                continue;
            }

            if (! $dry) {
                $award->save();
            }

            $filled++;
        }

        return [
            'filled' => $filled,
            'skipped' => $skipped,
            'missing' => count($unmatched),
            'unmatched' => $unmatched,
        ];
    }

    /**
     * Тухайн табын бүртгэлийг регистр, нэрээр нь индекслэнэ.
     *
     * Харьцуулалтыг PHP талд хийнэ: SQLite-ийн LOWER() кирилл үсгийг
     * жижигрүүлдэггүй тул SQL дээр тулгавал нэр таарахгүй байв.
     *
     * @return array{register: array<string, Award>, name: array<string, list<Award>>}
     */
    private function indexOf(string $category): array
    {
        $register = [];
        $name = [];

        Award::query()
            ->where('category', $category)
            ->orderBy('id')
            ->each(function (Award $award) use (&$register, &$name) {
                $key = $this->fold((string) $award->register_no);

                if ($key !== '') {
                    // Нэг хүн олон жилийн бүртгэлтэй байж болно — бүгдийг нь хадгална.
                    $register[$key][] = $award;
                }

                foreach ($this->nameKeys((string) $award->surname, (string) $award->given_name) as $key) {
                    $name[$key][] = $award;
                }
            });

        return ['register' => $register, 'name' => $name];
    }

    /**
     * Системд байгаа бүртгэлийг олно.
     *
     * @param  array<string, mixed>  $entry
     * @param  array{register: array<string, Award>, name: array<string, list<Award>>}  $index
     */
    /**
     * Байгууллагын нэрийг жишиж болохуйц түлхүүр болгоно.
     *
     * Нэг л байгууллагыг бүртгэл болгон өөрөөр бичсэн байдаг:
     * «МУЕТГ», «Ерөнхийлөгчийн Тамгын газар», «Монгол Улсын
     * Ерөнхийлөгчийн Тамгын газар» гурав нь нэг.
     */
    private function orgKey(string $value): string
    {
        $text = trim($value);

        if ($text === '') {
            return '';
        }

        if (preg_match('/МУЕТГ|Ерөнхийлөгч/ui', $text) === 1) {
            return 'etg';
        }

        if (preg_match('/ИТХ|Иргэдийн\s+Төлөөлөгчдийн/ui', $text) === 1) {
            return 'itkh';
        }

        return $this->fold($text);
    }

    private function findExisting(array $entry, array $index): ?Award
    {
        $raw = trim((string) ($entry['register_no'] ?? ''));

        if ($raw !== '') {
            $parsed = MongolianRegister::parse($raw, (int) date('Y'));
            $key = $this->fold($parsed['register'] ?? $raw);

            if ($key !== '' && isset($index['register'][$key])) {
                return $this->pickOne($index['register'][$key], $entry);
            }
        }

        $given = $this->fold((string) ($entry['given_name'] ?? ''));
        $surname = $this->fold((string) ($entry['surname'] ?? ''));

        if ($given === '' || $surname === '') {
            return null;
        }

        $keys = $this->nameKeys($surname, $given);
        $matches = $keys === [] ? [] : ($index['name'][$keys[0]] ?? []);

        return $this->pickOne($matches, $entry);
    }

    /**
     * Нэг хүний олон бүртгэлээс алийг нь гэдгийг оноор нь ялгана.
     *
     * Нэг хүн өөр өөр жилд, өөр шагналаар бүртгэгдсэн байдаг бөгөөд
     * тэдгээрийн уламжилсан огноо нь ч өөр. Оныг нь мэдэхгүй бол аль
     * нь болох нь тодорхойгүй тул буруу мөрөнд бичихээс сэргийлж
     * хөндөхгүй орхино.
     *
     * @param  list<Award>  $candidates
     * @param  array<string, mixed>  $entry
     */
    private function pickOne(array $candidates, array $entry): ?Award
    {
        if (count($candidates) === 1) {
            return $candidates[0];
        }

        if ($candidates === []) {
            return null;
        }

        $year = (int) ($entry['year'] ?? 0);

        if ($year <= 0) {
            return null;
        }

        $sameYear = array_values(array_filter(
            $candidates,
            static fn (Award $award) => (int) $award->year === $year,
        ));

        return count($sameYear) === 1 ? $sameYear[0] : null;
    }

    /**
     * Овог нэрийг тулгах түлхүүр болгоно.
     *
     * Бүртгэлийн зарим мөрөнд овог, нэр хоёр нэг нүдэнд бичигдсэн
     * байдаг («Жадамбын Ганбаатар»). Тийм мөрийг ч олохын тулд
     * сүүлчийн үгийг нэр, үлдсэнийг овог гэж үзсэн түлхүүрийг
     * нэмж бодно.
     *
     * @return list<string>
     */
    private function nameKeys(string $surname, string $given): array
    {
        $surname = $this->fold($surname);
        $given = $this->fold($given);
        $keys = [];

        if ($surname !== '' && $given !== '') {
            $keys[] = $this->surnameStem($surname).'|'.$given;
        }

        // Нэр нь хоосон, овгийн нүдэнд бүтэн нэр байвал задална.
        if ($given === '' && $surname !== '') {
            $parts = preg_split('/\s+/u', $surname, -1, PREG_SPLIT_NO_EMPTY) ?: [];

            if (count($parts) > 1) {
                $last = (string) array_pop($parts);
                $keys[] = $this->surnameStem(implode(' ', $parts)).'|'.$last;
            }
        }

        return $keys;
    }

    /**
     * Овгийн үндэс — харьяалахын нөхцөлийг хаяна.
     *
     * Бүртгэлд эцгийн нэр заримдаа «Чулууны», заримдаа «Чулуун» гэж
     * бичигддэг. Нэр нь мөн адил таарч байж л тулгах тул үндсээр нь
     * харьцуулахад буруу хүн таарах эрсдэлгүй.
     */
    private function surnameStem(string $surname): string
    {
        foreach (['гийн', 'ийн', 'ын', 'ний', 'ий', 'ы'] as $suffix) {
            if (mb_strlen($surname) - mb_strlen($suffix) >= 3 && str_ends_with($surname, $suffix)) {
                $surname = mb_substr($surname, 0, -mb_strlen($suffix));

                break;
            }
        }

        /*
         * Үлдсэн «н»-ийг ч хаяна: «Чулууны» → «чулуун», «Чулуун» →
         * хоёулаа «чулуу» болж нийлнэ.
         */
        return mb_strlen($surname) > 3 && str_ends_with($surname, 'н')
            ? mb_substr($surname, 0, -1)
            : $surname;
    }

    private function fold(string $value): string
    {
        return mb_strtolower(trim($value));
    }

    /**
     * Word-ийн бүртгэлээс ирсэн нийлмэл нүднүүдийг цэгцэлнэ.
     *
     *  • «Овог нэр» нэг баганад бичигдсэн бол овог, нэр болгон салгана.
     *  • Регистрийн нүдэнд ТТД зэрэг нэмэлт мөр байвал хасна.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function tidy(array $payload): array
    {
        $surname = trim((string) ($payload['surname'] ?? ''));
        $given = trim((string) ($payload['given_name'] ?? ''));

        if ($given === '' && $surname !== '') {
            $parts = preg_split('/\s+/u', $surname, -1, PREG_SPLIT_NO_EMPTY) ?: [];

            if (count($parts) > 1) {
                $payload['given_name'] = (string) array_pop($parts);
                $payload['surname'] = implode(' ', $parts);
            }
        }

        $register = trim((string) ($payload['register_no'] ?? ''));

        if ($register !== '') {
            // Эхний мөр нь регистр — доорх ТТД, тайлбар мөрийг хасна.
            $first = preg_split('/[\r\n]+/u', $register)[0] ?? $register;
            $payload['register_no'] = trim(preg_replace('/\s*ТТД\s*:.*$/ui', '', $first) ?? $first);
        }

        return $payload;
    }

    /**
     * @param  list<array<string, mixed>>  $columns
     * @return list<array{name: string, label: string, type?: string}>
     */
    private function fields(array $columns): array
    {
        $fields = [];

        foreach ($columns as $column) {
            $field = (string) ($column['field'] ?? '');

            if ($field === '' || ! empty($column['readonly'])) {
                continue;
            }

            $type = match ($column['input'] ?? 'text') {
                'number' => 'integer',
                'date' => 'date',
                default => 'string',
            };

            $fields[] = [
                'name' => $field,
                'label' => $this->heading($column),
                'type' => $type,
                // Эх файлд өөрөөр нэрлэгдсэн байж болох толгойнууд.
                'aliases' => array_values((array) ($column['aliases'] ?? [])),
            ];
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $column
     */
    private function heading(array $column): string
    {
        if (! empty($column['lines'])) {
            return implode(' ', $column['lines']);
        }

        return (string) ($column['label'] ?? $column['field'] ?? '');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function isBlankRow(array $payload): bool
    {
        foreach (['surname', 'given_name', 'register_no', 'nominated_award', 'award_name', 'received_award', 'position', 'job_title'] as $key) {
            if (! empty($payload[$key])) {
                return false;
            }
        }

        return true;
    }
}
