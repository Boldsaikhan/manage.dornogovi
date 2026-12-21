<?php

namespace App\Http\Controllers;

use App\Models\AnnualLeave;
use App\Models\Leave;
use App\Models\TravelAssignment;
use App\Support\ModuleAccess;
use App\Support\ModuleOwnScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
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

    public function index(Request $request): Response
    {
        abort_unless(ModuleAccess::canView($request->user(), self::MODULE), 403);

        $allowed = $this->allowedKinds($request);

        $kind = (string) $request->query('kind', 'all');

        if ($kind !== 'all' && ! in_array($kind, $allowed, true)) {
            $kind = 'all';
        }

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'kind' => $kind,
            'from' => trim((string) $request->query('from', '')),
            'to' => trim((string) $request->query('to', '')),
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

        return Inertia::render('Modules/TimeRegistry', [
            'rows' => $rows->take(1000)->values()->all(),
            'total' => $rows->count(),
            'tabs' => $tabs,
            'filters' => $filters,
            'allowed' => $allowed,
        ]);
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
        $query = match ($source) {
            'annual_leave' => AnnualLeave::query()->with(['user:id,name', 'department:id,name']),
            'assignment' => TravelAssignment::query()->with(['user:id,name', 'department:id,name']),
            default => Leave::query()->with(['user:id,name', 'department:id,name']),
        };

        ModuleOwnScope::apply($query, $request->user(), self::SOURCES[$source]);

        // Цаг бүртгэлийг «Харах (хамааралтай)»-аар өгсөн бол эх бүртгэлийн
        // эрхээс үл хамааран зөвхөн өөрийнх нь мөрийг харуулна.
        if (ModuleAccess::level($request->user(), self::MODULE) === 'view_own') {
            ModuleOwnScope::applyOwnRecords($query, $request->user(), self::SOURCES[$source]);
        }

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
            'org_name' => $this->orgName($row),
            'detail' => $this->detail($row, $source),
            'start_date' => $start,
            'end_date' => $end,
            'days' => $this->days($row, $source, $start, $end),
            'status' => $this->status($row, $source),
            'url' => route(self::ROUTES[$source]),
        ];
    }

    private function personName(Model $row): string
    {
        $name = trim((string) ($row->person_name ?? ''));

        return $name !== '' ? $name : trim((string) ($row->user?->name ?? ''));
    }

    private function position(Model $row, string $source): string
    {
        if ($source === 'leave') {
            return trim((string) ($row->unit_name ?? ''));
        }

        return trim((string) ($row->position ?? ''));
    }

    private function orgName(Model $row): string
    {
        $org = trim((string) ($row->org_name ?? ''));

        return $org !== '' ? $org : trim((string) ($row->department?->name ?? ''));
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
