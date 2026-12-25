<?php

namespace App\Http\Controllers;

use App\Models\AnnualLeave;
use App\Models\Leave;
use App\Models\PhoneDirectoryEntry;
use App\Models\TravelAssignment;
use App\Support\LeaveLimits;
use App\Support\ModuleAccess;
use App\Support\ModuleOwnScope;
use App\Support\PersonName;
use App\Support\XlsxTableWriter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Цаг бүртгэл — ээлжийн амралт, томилолт, чөлөөг нэг хүснэгтэд харуулна.
 *
 * Энэ хуудас юу ч үүсгэдэггүй, зөвхөн гурван бүртгэлийг нэгтгэж уншина.
 * Хэрэглэгч аль бүртгэлийг нь харах эрхтэй, түүнийг нь л харна — эрхгүй
 * бүртгэл мөр ч, тооллого ч дээр гарахгүй.
 */
class TimeRegistryController extends Controller
{
    public const MODULE = 'time_registry';

    /** Эх бүртгэл бүрийн модулийн түлхүүр. */
    private const SOURCES = [
        'annual_leave' => 'annual_leaves',
        'assignment' => 'assignments',
        'leave' => 'leaves',
    ];

    private const KIND_LABELS = [
        'annual_leave' => 'Ээлжийн амралт',
        'assignment' => 'Томилолт',
        'leave' => 'Чөлөө',
    ];

    private const ROUTES = [
        'annual_leave' => 'annual-leaves.index',
        'assignment' => 'assignments.index',
        'leave' => 'leaves.index',
    ];

    /** Хүснэгтийн нүдэнд багтаах богино тэмдэг. */
    private const KIND_CODES = [
        'annual_leave' => 'А',
        'assignment' => 'Т',
        'leave' => 'Ч',
    ];

    /** Нэг нүдэнд хоёр бүртгэл давхацвал дээд талынх нь харагдана. */
    private const KIND_PRIORITY = ['annual_leave', 'leave', 'assignment'];

    /** Да–Ням. Carbon-ы 0 = Ням тул эхэнд нь Ням байрлана. */
    private const WEEKDAYS = ['Ня', 'Да', 'Мя', 'Лх', 'Пү', 'Ба', 'Бя'];

    /**
     * Байгууллагын хүрээ — чөлөө, ээлжийн амралтын бүртгэлийнхтэй ижил.
     *
     * Томилолтод ийм багана байхгүй — тэр нь бүхэлдээ АЗДТГ-ынх.
     */
    public const SCOPES = [
        'baiguullaga' => 'АЗДТГ',
        'agentlag' => 'Агентлаг',
        'sum' => 'Сумд',
    ];

    /** Хуанлид зурах хамгийн урт хугацаа. */
    private const MAX_DAYS = 92;

    /** Татахад зөвшөөрөх хамгийн урт хугацаа — хэдэн жил ч байж болно. */
    private const MAX_EXPORT_DAYS = 1100;

    public function index(Request $request): Response
    {
        abort_unless(ModuleAccess::canView($request->user(), self::MODULE), 403);

        $allowed = $this->allowedKinds($request);

        $kind = (string) $request->query('kind', 'all');

        if ($kind !== 'all' && ! in_array($kind, $allowed, true)) {
            $kind = 'all';
        }

        [$from, $to] = $this->range($request);

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'kind' => $kind,
            'scope' => $this->scope($request),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ];

        $rows = collect();
        $counts = [];

        foreach ($allowed as $source) {
            $items = $this->rowsOf($request, $source, $filters);
            $counts[$source] = $items->count();

            if ($filters['kind'] === 'all' || $filters['kind'] === $source) {
                $rows = $rows->concat($items);
            }
        }

        $rows = $rows
            ->sortByDesc(fn (array $row) => [$row['start_date'] ?? '', $row['id']])
            ->values();

        $tabs = [['value' => 'all', 'label' => 'Нийт', 'count' => array_sum($counts)]];

        foreach ($allowed as $source) {
            $tabs[] = [
                'value' => $source,
                'label' => self::KIND_LABELS[$source],
                'count' => $counts[$source] ?? 0,
            ];
        }

        $calendar = $this->calendar($from, $to);

        return Inertia::render('Modules/TimeRegistry', [
            'people' => $this->people($rows, $calendar),
            'calendar' => $calendar,
            'total' => $rows->count(),
            'tabs' => $tabs,
            'filters' => $filters,
            'allowed' => $allowed,
            'scopes' => self::SCOPES,
        ]);
    }

    /**
     * Нэг төрлийн бүртгэлийг Excel болгон татна.
     *
     * Хүснэгтээс мөр сонгосон бол зөвхөн тэр албан хаагчдынхыг авна.
     */
    public function export(Request $request, XlsxTableWriter $xlsx): HttpResponse
    {
        abort_unless(ModuleAccess::canView($request->user(), self::MODULE), 403);

        $allowed = $this->allowedKinds($request);
        $kind = (string) $request->query('kind', '');

        abort_unless($kind === 'all' ? $allowed !== [] : in_array($kind, $allowed, true), 404);

        // Татахдаа жилээр ч сонгож болно — хуанлийн 92 хоногийн хязгаар үйлчлэхгүй.
        [$from, $to] = $this->range($request, self::MAX_EXPORT_DAYS);

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'kind' => $kind,
            'scope' => $this->scope($request),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ];

        $rows = collect();

        foreach ($kind === 'all' ? $allowed : [$kind] as $source) {
            $rows = $rows->concat($this->rowsOf($request, $source, $filters));
        }

        // Сонгосон мөр байвал зөвхөн тэдгээр албан хаагчийн бүртгэл.
        $people = collect(explode(',', (string) $request->query('people', '')))
            ->map(fn (string $name) => $this->personKey($name))
            ->filter()
            ->values();

        if ($people->isNotEmpty()) {
            $rows = $rows->filter(fn (array $row) => $people->contains($this->personKey($row['person_name'])));
        }

        $rows = $rows
            ->sortBy(fn (array $row) => [$this->personKey($row['person_name']), $row['start_date'] ?? ''])
            ->values();

        [$headings, $table] = match ($kind) {
            'leave' => $this->leaveSummaryTable($rows),
            'all' => $this->combinedTable($rows),
            default => $this->exportTable($kind, $rows),
        };

        $label = $kind === 'all' ? 'Цаг ашиглалт' : self::KIND_LABELS[$kind];
        $scopeLabel = self::SCOPES[$filters['scope']] ?? null;
        $title = $label
            .($scopeLabel ? ' ('.$scopeLabel.')' : '')
            .' '.$filters['from'].' — '.$filters['to'];
        $tmp = tempnam(sys_get_temp_dir(), 'time_registry_');
        $path = $tmp.'.xlsx';

        try {
            $xlsx->write($path, $title, $headings, $table);
            $content = (string) file_get_contents($path);
            @unlink($path);
        } finally {
            @unlink($tmp);
        }

        return response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="time-registry.xlsx"; '
                ."filename*=UTF-8''".rawurlencode($title.'.xlsx'),
            'Content-Length' => (string) strlen($content),
        ]);
    }

    /**
     * Бүх төрлийн нэгдсэн тайлан.
     *
     * Мөр нь албан хаагч, багана нь төрөл тус бүрийн удаа, хоног.
     * Хамгийн дээр нь нийт дүнгийн мөр гарна.
     *
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $rows
     * @return array{0: list<string>, 1: list<list<string>>}
     */
    private function combinedTable($rows): array
    {
        $headings = ['Д/д', 'Хэлтэс', 'Албан тушаал', 'Нэр'];

        foreach (self::KIND_LABELS as $label) {
            array_push($headings, $label.' — удаа', $label.' — хоног');
        }

        array_push($headings, 'Нийт удаа', 'Нийт хоног');

        $people = [];

        foreach ($rows as $row) {
            $key = $this->personKey((string) $row['person_name']);

            if (! isset($people[$key])) {
                $people[$key] = [
                    'unit' => '',
                    'position' => '',
                    'person_name' => (string) $row['person_name'],
                    'times' => array_fill_keys(array_keys(self::KIND_LABELS), 0),
                    'days' => array_fill_keys(array_keys(self::KIND_LABELS), 0),
                ];
            }

            if ($people[$key]['unit'] === '') {
                $people[$key]['unit'] = (string) $row['unit'];
            }

            if ($people[$key]['position'] === '') {
                $people[$key]['position'] = (string) $row['position'];
            }

            $kind = (string) $row['kind'];
            $people[$key]['times'][$kind]++;
            $people[$key]['days'][$kind] += (int) ($row['days'] ?? 0);
        }

        uasort($people, fn (array $a, array $b) => strcoll($a['person_name'], $b['person_name']));

        $blank = fn (int $value) => $value === 0 ? '' : (string) $value;

        // Хэлтсээр нь бүлэглэж, дотор нь нэрийн дарааллаар.
        $people = $this->sortedByUnit($people);

        $table = [];
        $index = 0;

        foreach ($people as $person) {
            $cells = [
                (string) (++$index),
                $person['unit'],
                $person['position'],
                $person['person_name'],
            ];

            foreach (array_keys(self::KIND_LABELS) as $kind) {
                $cells[] = $blank($person['times'][$kind]);
                $cells[] = $blank($person['days'][$kind]);
            }

            array_push(
                $cells,
                $blank(array_sum($person['times'])),
                $blank(array_sum($person['days'])),
            );

            $table[] = $cells;
        }

        if ($table === []) {
            return [$headings, $table];
        }

        // Нийт дүн — хамгийн дээр.
        $total = ['', '', '', 'НИЙТ'];
        $allTimes = 0;
        $allDays = 0;

        foreach (array_keys(self::KIND_LABELS) as $kind) {
            $times = array_sum(array_column(array_column($people, 'times'), $kind));
            $days = array_sum(array_column(array_column($people, 'days'), $kind));
            $allTimes += $times;
            $allDays += $days;

            $total[] = $blank($times);
            $total[] = $blank($days);
        }

        array_push($total, $blank($allTimes), $blank($allDays));

        array_unshift($table, $total);

        return [$headings, $table];
    }

    /**
     * Чөлөөг нэгтгэсэн хүснэгт.
     *
     * Мөр нь албан хаагч, багана нь журмын заалт — нүдэнд тухайн заалтаар
     * хэдэн удаа чөлөө авсныг бичнэ.
     *
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $rows
     * @return array{0: list<string>, 1: list<list<string>>}
     */
    private function leaveSummaryTable($rows): array
    {
        $rules = $this->leaveRules($rows);

        $headings = ['Д/д', 'Хэлтэс', 'Албан тушаал', 'Нэр'];

        // Заалт бүрт «хэдэн удаа / хэдэн хоног» нэг нүдэнд.
        foreach ($rules as $code => $label) {
            $name = $code === '' ? $label : $code.' — '.$label;
            $headings[] = $name.' (удаа / хоног)';
        }

        array_push($headings, 'Нийт удаа', 'Нийт хоног');

        $people = [];

        foreach ($rows as $row) {
            $key = $this->personKey((string) $row['person_name']);

            if (! isset($people[$key])) {
                $people[$key] = [
                    'unit' => (string) $row['unit'],
                    'position' => (string) $row['position'],
                    'person_name' => (string) $row['person_name'],
                    'counts' => array_fill_keys(array_keys($rules), 0),
                    'ruleDays' => array_fill_keys(array_keys($rules), 0),
                    'times' => 0,
                    'days' => 0,
                ];
            }

            $code = (string) $row['rule_code'];

            if (! array_key_exists($code, $people[$key]['counts'])) {
                $code = '';
            }

            $days = (int) ($row['days'] ?? 0);

            $people[$key]['counts'][$code]++;
            $people[$key]['ruleDays'][$code] += $days;
            $people[$key]['times']++;
            $people[$key]['days'] += $days;

            if ($people[$key]['unit'] === '') {
                $people[$key]['unit'] = (string) $row['unit'];
            }

            if ($people[$key]['position'] === '') {
                $people[$key]['position'] = (string) $row['position'];
            }
        }

        // Хэлтсээр нь бүлэглэж, дотор нь нэрийн дарааллаар.
        $people = $this->sortedByUnit($people);

        $table = [];
        $index = 0;

        foreach ($people as $person) {
            $cells = [
                (string) (++$index),
                $person['unit'],
                $person['position'],
                $person['person_name'],
            ];

            foreach (array_keys($rules) as $code) {
                $cells[] = $this->timesAndDays(
                    $person['counts'][$code] ?? 0,
                    $person['ruleDays'][$code] ?? 0,
                );
            }

            array_push($cells, (string) $person['times'], (string) $person['days']);

            $table[] = $cells;
        }

        // Хамгийн сүүлд нийлбэрийн мөр.
        if ($table !== []) {
            $total = ['', '', '', 'Нийт'];

            foreach (array_keys($rules) as $code) {
                $total[] = $this->timesAndDays(
                    array_sum(array_column(array_column($people, 'counts'), $code)),
                    array_sum(array_column(array_column($people, 'ruleDays'), $code)),
                );
            }

            array_push(
                $total,
                (string) array_sum(array_column($people, 'times')),
                (string) array_sum(array_column($people, 'days')),
            );

            $table[] = $total;
        }

        return [$headings, $table];
    }

    /**
     * Хүснэгтийн толгойд гарах журмын заалтууд.
     *
     * Чөлөө олгох лимит нь хамрах хүрээ тус бүрт өөр байж болох тул
     * тохиолдсон бүх хүрээний заалтыг нэгтгэнэ.
     *
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $rows
     * @return array<string, string> код => нэр
     */
    private function leaveRules($rows): array
    {
        $scopes = $rows->pluck('leave_scope')->unique()->values()->all();

        if ($scopes === []) {
            $scopes = [''];
        }

        $rules = [];

        foreach ($scopes as $scope) {
            foreach (LeaveLimits::all((string) $scope) as $rule) {
                $code = trim((string) ($rule['code'] ?? ''));

                if ($code !== '' && ! isset($rules[$code])) {
                    $rules[$code] = (string) ($rule['label'] ?? $code);
                }
            }
        }

        // Заалт сонгоогүй чөлөөнүүд нэг баганад цугларна.
        $rules[''] = 'Үндэслэл заагаагүй';

        return $rules;
    }

    /**
     * Төрөл бүрийн баганууд.
     *
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $rows
     * @return array{0: list<string>, 1: list<list<string>>}
     */
    private function exportTable(string $kind, $rows): array
    {
        $extra = match ($kind) {
            'assignment' => 'Хаана, ямар ажлаар',
            'leave' => 'Төрөл',
            default => null,
        };

        $headings = ['Д/д', 'Хэлтэс', 'Албан тушаал', 'Овог, нэр'];

        if ($extra !== null) {
            $headings[] = $extra;
        }

        array_push($headings, 'Эхлэх', 'Дуусах', 'Хоног', 'Төлөв');

        $table = $rows->values()->map(function (array $row, int $index) use ($extra) {
            $cells = [
                (string) ($index + 1),
                (string) $row['unit'],
                (string) $row['position'],
                (string) $row['person_name'],
            ];

            if ($extra !== null) {
                $cells[] = (string) $row['detail'];
            }

            array_push(
                $cells,
                (string) ($row['start_date'] ?? ''),
                (string) ($row['end_date'] ?? ''),
                (string) ($row['days'] ?? ''),
                (string) $row['status'],
            );

            return $cells;
        })->all();

        return [$headings, $table];
    }

    /** Нэрийг давхардуулахгүй харьцуулах хэлбэр. */
    private function personKey(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);

        return $name === '' ? '' : mb_strtolower($name);
    }

    /**
     * Сонгосон хугацаа. Өгөөгүй бол энэ сар.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function range(Request $request, int $maxDays = self::MAX_DAYS): array
    {
        $today = CarbonImmutable::today();

        $from = $this->parseDate((string) $request->query('from', '')) ?? $today->startOfMonth();
        $to = $this->parseDate((string) $request->query('to', '')) ?? $from->endOfMonth();

        if ($to->lessThan($from)) {
            $to = $from;
        }

        // Хуанли хэт өргөн болбол уншиж болохоо больдог.
        if ($from->diffInDays($to) >= $maxDays) {
            $to = $from->addDays($maxDays - 1);
        }

        return [$from, $to];
    }

    private function parseDate(string $value): ?CarbonImmutable
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Хуанлийн баганууд — өдөр бүрийн дугаар, гаригийн товчлол.
     *
     * @return list<array<string, mixed>>
     */
    private function calendar(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $days = [];

        for ($day = $from; $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
            $days[] = [
                'date' => $day->toDateString(),
                'label' => $day->format('d'),
                'weekday' => self::WEEKDAYS[(int) $day->dayOfWeek],
                'weekend' => in_array((int) $day->dayOfWeek, [0, 6], true),
            ];
        }

        return $days;
    }

    /**
     * Бүртгэлүүдийг хүн тус бүрээр нэгтгэнэ — нэр давхардахгүй.
     *
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $rows
     * @param  list<array<string, mixed>>  $calendar
     * @return list<array<string, mixed>>
     */
    private function people($rows, array $calendar): array
    {
        $dates = array_column($calendar, 'date');
        $first = $dates === [] ? null : $dates[0];
        $last = $dates === [] ? null : end($dates);

        $people = [];

        foreach ($rows as $row) {
            $name = trim((string) $row['person_name']);

            if ($name === '') {
                $name = 'Нэргүй';
            }

            $key = $this->personKey($name);

            if (! isset($people[$key])) {
                $people[$key] = [
                    'key' => $key,
                    'person_name' => $name,
                    'position' => '',
                    'unit' => '',
                    'days' => [],
                    'totals' => ['annual_leave' => 0, 'assignment' => 0, 'leave' => 0],
                    'records' => [],
                ];
            }

            // Албан тушаал, хэлтсийг хамгийн сүүлд бөглөсөн мөрөөс авна.
            if ($people[$key]['position'] === '' && $row['position'] !== '') {
                $people[$key]['position'] = $row['position'];
            }

            if ($people[$key]['unit'] === '' && $row['unit'] !== '') {
                $people[$key]['unit'] = $row['unit'];
            }

            $people[$key]['records'][] = $row;

            $this->markDays($people[$key], $row, $first, $last);
        }

        $people = array_values($people);

        usort($people, fn (array $a, array $b) => strcoll($a['person_name'], $b['person_name']));

        return $people;
    }

    /**
     * Нэг бүртгэлийн өдрүүдийг хуанлид тэмдэглэнэ.
     *
     * @param  array<string, mixed>  $person
     * @param  array<string, mixed>  $row
     */
    private function markDays(array &$person, array $row, ?string $first, ?string $last): void
    {
        if ($row['start_date'] === null || $first === null || $last === null) {
            return;
        }

        $start = max($row['start_date'], $first);
        $end = min($row['end_date'] ?? $row['start_date'], $last);

        if ($start > $end) {
            return;
        }

        $kind = $row['kind'];
        $day = CarbonImmutable::parse($start);
        $stop = CarbonImmutable::parse($end);

        for (; $day->lessThanOrEqualTo($stop); $day = $day->addDay()) {
            $date = $day->toDateString();
            $current = $person['days'][$date]['kind'] ?? null;

            $person['totals'][$kind]++;

            if ($current !== null && $this->rank($current) <= $this->rank($kind)) {
                continue;
            }

            $person['days'][$date] = [
                'kind' => $kind,
                'code' => self::KIND_CODES[$kind],
                'label' => self::KIND_LABELS[$kind],
                'detail' => $row['detail'],
            ];
        }
    }

    private function rank(string $kind): int
    {
        $index = array_search($kind, self::KIND_PRIORITY, true);

        return $index === false ? count(self::KIND_PRIORITY) : (int) $index;
    }

    /**
     * Хэрэглэгчийн харах эрхтэй бүртгэлүүд.
     *
     * @return list<string>
     */
    private function allowedKinds(Request $request): array
    {
        $allowed = [];

        foreach (self::SOURCES as $source => $moduleKey) {
            if (ModuleAccess::canView($request->user(), $moduleKey)) {
                $allowed[] = $source;
            }
        }

        return $allowed;
    }

    /**
     * @param  array<string, string>  $filters
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function rowsOf(Request $request, string $source, array $filters)
    {
        $with = ['user:id,name,position,department_id', 'user.department:id,name', 'department:id,name'];

        $query = match ($source) {
            'annual_leave' => AnnualLeave::query()->with($with),
            'assignment' => TravelAssignment::query()->with($with),
            default => Leave::query()->with($with),
        };

        ModuleOwnScope::apply($query, $request->user(), self::SOURCES[$source]);

        // Цаг бүртгэлийг «Харах (хамааралтай)»-аар өгсөн бол эх бүртгэлийн
        // эрхээс үл хамааран зөвхөн өөрийнх нь мөрийг харуулна.
        if (ModuleAccess::level($request->user(), self::MODULE) === 'view_own') {
            ModuleOwnScope::applyOwnRecords($query, $request->user(), self::SOURCES[$source]);
        }

        $this->applyScope($query, $source, $filters['scope'] ?? 'baiguullaga');
        $this->applyDateRange($query, $filters);
        $this->applySearch($query, $source, $filters['q']);

        return $query
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->limit(1000)
            ->get()
            ->map(fn (Model $row) => $this->serialize($row, $source));
    }

    /**
     * «2 / 3» — хэдэн удаа, хэдэн хоног.
     */
    private function timesAndDays(int $times, int $days): string
    {
        return $times === 0 ? '' : $times.' / '.$days;
    }

    /**
     * Хэлтсээр нь эрэмбэлнэ — хэлтэсгүй нь хамгийн сүүлд.
     *
     * @param  array<string, array<string, mixed>>  $people
     * @return array<string, array<string, mixed>>
     */
    private function sortedByUnit(array $people): array
    {
        uasort($people, function (array $a, array $b): int {
            $unitA = trim((string) $a['unit']);
            $unitB = trim((string) $b['unit']);

            if ($unitA === '' xor $unitB === '') {
                return $unitA === '' ? 1 : -1;
            }

            return [$unitA, $this->personKey((string) $a['person_name'])]
                <=> [$unitB, $this->personKey((string) $b['person_name'])];
        });

        return $people;
    }

    /**
     * Хүсэлтийн байгууллагын хүрээ. Өгөгдмөл нь АЗДТГ.
     */
    private function scope(Request $request): string
    {
        $scope = (string) $request->query('scope', 'baiguullaga');

        if ($scope === 'all' || array_key_exists($scope, self::SCOPES)) {
            return $scope;
        }

        return 'baiguullaga';
    }

    /**
     * Байгууллагын хүрээгээр шүүнэ.
     *
     * Томилолтын бүртгэлд ийм багана байхгүй — бүгд АЗДТГ-ынх тул
     * зөвхөн агентлаг, сумыг сонгоход хоосолно.
     */
    private function applyScope(Builder $query, string $source, string $scope): void
    {
        if ($scope === 'all') {
            return;
        }

        if ($source === 'assignment') {
            if ($scope !== 'baiguullaga') {
                $query->whereRaw('1 = 0');
            }

            return;
        }

        $query->where('scope', $scope);
    }

    /**
     * Хугацааны огтлолцол — сонгосон хооронд үргэлжилсэн бүх бүртгэл.
     *
     * @param  array<string, string>  $filters
     */
    private function applyDateRange(Builder $query, array $filters): void
    {
        if ($filters['from'] !== '') {
            $query->where(function (Builder $inner) use ($filters): void {
                $inner->whereNull('end_date')->orWhere('end_date', '>=', $filters['from']);
            });
        }

        if ($filters['to'] !== '') {
            $query->where(function (Builder $inner) use ($filters): void {
                $inner->whereNull('start_date')->orWhere('start_date', '<=', $filters['to']);
            });
        }
    }

    private function applySearch(Builder $query, string $source, string $term): void
    {
        if ($term === '') {
            return;
        }

        $like = '%'.$term.'%';

        $query->where(function (Builder $inner) use ($source, $like): void {
            $inner->where('person_name', 'like', $like)
                ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', $like));

            match ($source) {
                'assignment' => $inner->orWhere('destination', 'like', $like)
                    ->orWhere('purpose', 'like', $like)
                    ->orWhere('position', 'like', $like),
                'annual_leave' => $inner->orWhere('position', 'like', $like)
                    ->orWhere('org_name', 'like', $like),
                default => $inner->orWhere('reason', 'like', $like)
                    ->orWhere('unit_name', 'like', $like)
                    ->orWhere('org_name', 'like', $like),
            };
        });
    }

    /**
     * Гурван өөр маягтыг нэг хэлбэрт оруулна.
     *
     * @return array<string, mixed>
     */
    private function serialize(Model $row, string $source): array
    {
        $start = $row->start_date?->format('Y-m-d');
        $end = $row->end_date?->format('Y-m-d');

        return [
            'id' => $source.'-'.$row->id,
            'kind' => $source,
            'kind_label' => self::KIND_LABELS[$source],
            'person_name' => $this->personName($row),
            'position' => $this->position($row, $source),
            'unit' => $this->unitName($row, $source),
            'detail' => $this->detail($row, $source),
            'start_date' => $start,
            'end_date' => $end,
            'days' => $this->days($row, $source, $start, $end),
            'status' => $this->status($row, $source),
            // Чөлөөний нэгтгэсэн тайланд журмын заалтаар нь ангилна.
            'rule_code' => $source === 'leave' ? trim((string) ($row->rule_code ?? '')) : '',
            'leave_scope' => $source === 'leave' ? trim((string) ($row->scope ?? '')) : '',
            'url' => route(self::ROUTES[$source]),
        ];
    }

    private function personName(Model $row): string
    {
        $name = trim((string) ($row->person_name ?? ''));

        return $name !== '' ? $name : trim((string) ($row->user?->name ?? ''));
    }

    /** Албан тушаал. Бүртгэлд байхгүй бол хэрэглэгчийн картаас авна. */
    /**
     * Албан тушаал.
     *
     * Бүртгэлийн `user` нь ЧӨЛӨӨ АВСАН хүн биш, ТҮҮНИЙГ БҮРТГЭСЭН хүн
     * байж болно (хүний нөөцийн мэргэжилтэн бүгдийг нь оруулдаг). Тиймээс
     * хэрэглэгчийн албан тушаалыг зөвхөн нэр нь таарвал авна; үгүй бол
     * утасны жагсаалтаас хайна.
     */
    private function position(Model $row, string $source): string
    {
        // Чөлөөний бүртгэлд албан тушаалын талбар байдаггүй.
        $position = $source === 'leave' ? '' : trim((string) ($row->position ?? ''));

        if ($position !== '') {
            return $position;
        }

        $name = trim((string) ($row->person_name ?? ''));

        if ($this->isOwnRow($row, $name)) {
            $own = trim((string) ($row->user?->position ?? ''));

            if ($own !== '') {
                return $own;
            }
        }

        return $this->directoryPositions()[$this->personKey($name)] ?? '';
    }

    /**
     * Мөрийн `user` нь уг бүртгэлийн эзэн мөн үү.
     */
    private function isOwnRow(Model $row, string $name): bool
    {
        $user = $row->user;

        return $user !== null && ($name === '' || PersonName::matchesUser($user, $name));
    }

    /**
     * Утасны жагсаалтын нэр → албан тушаал.
     *
     * @var array<string, string>|null
     */
    private ?array $directoryPositions = null;

    /**
     * @return array<string, string>
     */
    private function directoryPositions(): array
    {
        if ($this->directoryPositions !== null) {
            return $this->directoryPositions;
        }

        $map = [];

        foreach (PhoneDirectoryEntry::query()
            ->whereNotNull('person_name')
            ->orderBy('org_order')
            ->orderBy('sort_order')
            ->get(['person_name', 'position']) as $entry) {
            $position = trim((string) $entry->position);

            if ($position === '') {
                continue;
            }

            foreach ([trim((string) $entry->person_name), PersonName::short($entry->person_name)] as $name) {
                $key = $this->personKey((string) $name);

                if ($key !== '' && ! isset($map[$key])) {
                    $map[$key] = $position;
                }
            }
        }

        return $this->directoryPositions = $map;
    }

    /** Хэлтэс. Чөлөөний бүртгэлд гараар бичсэн нэгж давуу эрхтэй. */
    private function unitName(Model $row, string $source): string
    {
        if ($source === 'leave') {
            $unit = trim((string) ($row->unit_name ?? ''));

            if ($unit !== '') {
                return $unit;
            }
        }

        $department = trim((string) ($row->department?->name ?? ''));

        if ($department !== '') {
            return $department;
        }

        // Бүртгэгчийн хэлтсийг эзэн нь биш бол авахгүй.
        if (! $this->isOwnRow($row, trim((string) ($row->person_name ?? '')))) {
            return '';
        }

        return trim((string) ($row->user?->department?->name ?? ''));
    }

    /** Мөр бүрийн «юуны учир» багана. */
    private function detail(Model $row, string $source): string
    {
        return match ($source) {
            'assignment' => trim(implode(' — ', array_filter([
                trim((string) ($row->destination ?? '')),
                trim((string) ($row->purpose ?? '')),
            ]))),
            'leave' => trim((string) (Leave::TYPES[$row->type] ?? $row->type ?? '')),
            default => '',
        };
    }

    private function days(Model $row, string $source, ?string $start, ?string $end): ?int
    {
        if ($source === 'leave' && $row->days !== null) {
            return (int) $row->days;
        }

        if ($source === 'annual_leave' && $row->entitled_days !== null && $start === null) {
            return (int) $row->entitled_days;
        }

        if ($start === null || $end === null) {
            return null;
        }

        return $row->start_date->diffInDays($row->end_date) + 1;
    }

    private function status(Model $row, string $source): string
    {
        $status = trim((string) ($row->status ?? ''));

        return match ($status) {
            'pending' => 'Хүлээгдэж буй',
            'approved' => 'Зөвшөөрсөн',
            'rejected' => 'Татгалзсан',
            'done' => 'Дууссан',
            '' => $source === 'annual_leave' ? 'Бүртгэсэн' : '',
            default => $status,
        };
    }
}
