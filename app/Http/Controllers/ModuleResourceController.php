<?php

namespace App\Http\Controllers;

use App\Models\ArchiveCaseCatalog;
use App\Models\AuditLog;
use App\Models\PhoneDirectoryEntry;
use App\Models\RegulationCategory;
use App\Support\ArchiveCaseIndex;
use App\Support\AssignmentSheet;
use App\Support\AssignmentRegisterImporter;
use App\Support\DocxTableWriter;
use App\Support\ModuleAccess;
use App\Support\ModuleRowImporter;
use App\Support\ModuleUndo;
use App\Support\PdfTableWriter;
use App\Support\XlsxTableWriter;
use App\Support\TabularFileReader;
use App\Support\ModuleOwnScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ModuleResourceController extends Controller
{
    public function index(Request $request): Response
    {
        $module = $this->moduleFromRequest($request);
        $config = $this->configFor($module);
        $this->authorizeModule($request, $module);

        $modelClass = $config['model'];
        /** @var Model $modelClass */
        $query = $modelClass::query()->latest('id');

        if (method_exists($modelClass, 'user')) {
            // Албан тушаал нь хүснэгтийн баганад хэрэгтэй.
            $query->with('user:id,name,position');
        }

        // Хамрах хүрээгээр (агентлаг/сумд/байгууллага) тусад нь бүртгэх — 'all' үед бүгд.
        $scopes = $config['scopes'] ?? [];
        $scopeColumn = $config['scope_column'] ?? 'scope';
        $hideAll = (bool) ($config['hide_all_scope'] ?? false);
        $defaultScope = (string) ($config['default_scope'] ?? ($scopes ? array_key_first($scopes) : 'all'));
        $activeScope = (string) $request->query('scope', $hideAll ? $defaultScope : 'all');

        if (! $scopes || (! $hideAll && $activeScope === 'all')) {
            $activeScope = $hideAll ? $defaultScope : 'all';
        } elseif (! array_key_exists($activeScope, $scopes)) {
            $activeScope = $hideAll ? $defaultScope : 'all';
        }

        if ($scopes && $activeScope !== 'all') {
            $query->where($scopeColumn, $activeScope);
        }

        ModuleOwnScope::apply($query, $request->user(), $module);

        // Таб бүрт өөр багана/талбар
        if ($activeScope !== 'all' && ! empty($config['scope_views'][$activeScope])) {
            $view = $config['scope_views'][$activeScope];
            $config['columns'] = $view['columns'] ?? $config['columns'];
            $config['fields'] = $view['fields'] ?? $config['fields'];
        }

        $serverFilters = $this->applyServerFilters($request, $config, $query);

        $scopeTabs = [];
        $counts = collect();
        if ($scopes) {
            $countsQuery = $modelClass::query();
            ModuleOwnScope::apply($countsQuery, $request->user(), $module);

            $counts = $countsQuery
                ->selectRaw("{$scopeColumn} as scope_key, count(*) as aggregate")
                ->groupBy($scopeColumn)
                ->pluck('aggregate', 'scope_key');

            $groups = $config['scope_groups'] ?? [];
            $groupOf = [];
            foreach ($groups as $groupKey => $group) {
                foreach ($group['scopes'] ?? [] as $value) {
                    $groupOf[$value] = ['key' => $groupKey, 'label' => $group['label'] ?? ''];
                }
            }

            // «Нийт» нь эхний бүлэгт хамаарна.
            $firstGroup = $groups ? array_key_first($groups) : null;

            if (! $hideAll) {
                $scopeTabs[] = [
                    'value' => 'all',
                    'label' => 'Нийт',
                    'count' => (int) $counts->sum(),
                    'group' => $firstGroup,
                    'group_label' => $firstGroup ? ($groups[$firstGroup]['label'] ?? '') : null,
                ];
            }
            foreach ($scopes as $value => $label) {
                $scopeTabs[] = [
                    'value' => $value,
                    'label' => $label,
                    'count' => (int) ($counts[$value] ?? 0),
                    'group' => $groupOf[$value]['key'] ?? null,
                    'group_label' => $groupOf[$value]['label'] ?? null,
                ];
            }

            // Өөр хуудас руу чиглүүлэх таб (жишээ нь салбарын үзүүлэлт).
            foreach ($config['scope_links'] ?? [] as $link) {
                $groupKey = $link['group'] ?? null;

                $scopeTabs[] = [
                    'value' => 'link:'.($link['route'] ?? ''),
                    'label' => $link['label'] ?? '',
                    'count' => null,
                    'href' => route($link['route']),
                    'group' => $groupKey,
                    'group_label' => $groupKey ? ($groups[$groupKey]['label'] ?? null) : null,
                ];
            }
        }

        /*
         * Д/д нь ихээсээ бага руу дугаарлагдана: хамгийн шинэ мөр хамгийн том
         * дугаартай. Тиймээс жагсаалтад ороогүй мөрийг ч тоолж эхлэл дугаарыг
         * гаргана.
         */
        $totalInScope = (clone $query)->toBase()->getCountForPagination();

        $rows = $query->limit(1000)->get()->map(fn (Model $row) => $this->serialize($row, $config, $module));

        $canManageScopes = $module === 'regulations' && ModuleAccess::canManage($request->user(), $module);

        return Inertia::render('Modules/ResourceIndex', [
            'scopeTabs' => $scopeTabs,
            'serverFilters' => $serverFilters,
            'activeScope' => $activeScope,
            'scopeField' => $scopes ? $scopeColumn : null,
            'scopeCategories' => $canManageScopes
                ? RegulationCategory::manageList($counts->all())
                : [],
            'canManageScopes' => $canManageScopes,
            'module' => $module,
            'title' => $config['title'],
            'description' => $config['description'] ?? '',
            'columns' => $config['columns'],
            'rowNumberLabel' => $config['row_number'] ?? null,
            'rowNumberStart' => $totalInScope,
            'canImportFile' => ($config['file_import'] ?? false)
                && ModuleAccess::canEdit($request->user(), $module),
            'canExportFile' => (bool) ($config['file_export'] ?? false),
            'hasAuditLog' => (bool) ($config['audit_log'] ?? false),
            // Хүснэгтийн нүдэн дээр шууд бөглөх боломжтой баганууд.
            'inlineFields' => $this->inlineDefinitions($config),
            'canAddBlankRow' => ($config['blank_row'] ?? false)
                && ModuleAccess::canEdit($request->user(), $module),
            'exportUrl' => ($config['file_export'] ?? false) ? route('modules.export', $module) : null,
            'fields' => $config['fields'],
            'directory' => $this->directoryFor($config),
            'rows' => $rows,
            // Хэвлэх зэрэг мөр дээрх үйлдлийг зөвхөн засах эрхтэй хэрэглэгчид харуулна.
            'rowActions' => ModuleAccess::canEdit($request->user(), $module)
                ? ($config['row_actions'] ?? [])
                : [],
            // Тусгай маягттай модуль (жишээ нь томилолтын удирдамж) — A4 хэлбэрээр бөглөнө.
            'formLayout' => $config['form_layout'] ?? null,
            'formMeta' => $this->formMeta($config, $activeScope, $module),
            // Гадаад эх сурвалж руу шууд очих холбоос (жишээ нь legalinfo.mn).
            'externalLink' => $config['external_link'] ?? null,
            'canManage' => ModuleAccess::canEdit($request->user(), $module),
            // Буцаах, дахих товчнуудын төлөв.
            'undoState' => ModuleAccess::canEdit($request->user(), $module)
                ? ModuleUndo::state($request->user(), $module)
                : ['can_undo' => false, 'can_redo' => false, 'undo_label' => '', 'redo_label' => ''],
            'storeUrl' => route('modules.store', $module),
            'destroyUrlTemplate' => url('/modules/'.$module).'/{id}',
        ]);
    }

    /**
     * A4 маягтаар бөглөх модулийн толгойн мэдээлэл.
     *
     * Идэвхтэй таб (батлах албан тушаалтан) солигдоход «БАТЛАВ» толгой,
     * гарын үсэг зурах хүний нэр хамт өөрчлөгдөнө.
     */
    private function formMeta(array $config, string $activeScope, string $module = ''): array
    {
        if (($config['form_layout'] ?? null) !== 'assignment_sheet') {
            /*
             * Маягтгүй бүртгэл ч нэрийн нүдэнд сонголт гаргана —
             * «edit_people» багана байвал утасны жагсаалтыг дамжуулна.
             */
            $columns = collect($this->allColumns($config));

            $meta = [];

            if ($columns->contains(fn (array $column) => ! empty($column['edit_people']))) {
                $meta['people'] = PhoneDirectoryEntry::peopleOptions();
            }

            /*
             * ҮЖ-ийн лавлах 2400 гаруй зүйлтэй тул бүгдийг нь хуудастай
             * хамт илгээхгүй — хайх хаягийг нь өгөөд, бичих үед нь татна.
             */
            if ($columns->contains(fn (array $column) => ! empty($column['edit_catalog']))) {
                $meta['case_catalog_url'] = route('modules.case-catalog', ['module' => $module]);
            }

            if ($columns->contains(fn (array $column) => ! empty($column['edit_index_unit']))) {
                $meta['index_units'] = ArchiveCaseIndex::options();
            }

            // Байнгын, түр хадгалах нэгжийн гарчгийг ХХНЖ-ээс сонгоно.
            if ($columns->contains(fn (array $column) => ! empty($column['edit_case_list']))) {
                $meta['case_list_url'] = route('modules.case-list', [
                    'module' => $module,
                    'scope' => $activeScope,
                ]);
            }

            return $meta;
        }

        return [
            'lines' => AssignmentSheet::lines($activeScope),
            'signer' => AssignmentSheet::signerName($activeScope),
            'leaders' => AssignmentSheet::leaders(),
            // Батлагч бүрийн албан тушаал, толгойн мөрүүд.
            'leader_options' => AssignmentSheet::leaderOptions($activeScope),
            // Үнэмлэх дээр гарах дугаар — энэ хэсгийн дараагийн Д/д.
            'number' => \App\Models\TravelAssignment::query()
                ->where('approver', $activeScope)
                ->count() + 1,
            /*
             * Томилолт хүлээж авах албан хаагчид.
             *
             * Үүрэг даалгавар дээрх «Хариуцах эзэн» сонгогчтой ижил
             * жагсаалт — хайх, ангиллаар шүүх боломжтой.
             */
            'people' => PhoneDirectoryEntry::peopleOptions(),
            'year' => now()->format('Y'),
            'budget_kinds' => AssignmentSheet::BUDGET_KINDS,
        ];
    }

    /**
     * Сонгосон мөрүүдийг Excel / Word / PDF файлаар татна.
     *
     * Мөр сонгоогүй бол идэвхтэй табын бүх бүртгэлийг татна.
     */
    public function export(
        Request $request,
        string $module,
        XlsxTableWriter $xlsx,
        DocxTableWriter $docx,
        PdfTableWriter $pdf,
    ): BinaryFileResponse {
        $config = $this->configFor($module);
        $this->authorizeModule($request, $module);

        abort_unless((bool) ($config['file_export'] ?? false), 404);

        $format = strtolower((string) $request->query('format', 'xlsx'));
        abort_unless(in_array($format, ['xlsx', 'docx', 'pdf'], true), 404);

        $modelClass = $config['model'];
        /** @var Model $modelClass */
        $query = $modelClass::query()->latest('id');

        if (method_exists($modelClass, 'user')) {
            $query->with('user:id,name,position');
        }

        $scopes = $config['scopes'] ?? [];
        $scopeColumn = $config['scope_column'] ?? 'scope';
        $scope = (string) $request->query('scope', 'all');

        if ($scopes && $scope !== 'all' && array_key_exists($scope, $scopes)) {
            $query->where($scopeColumn, $scope);
            $config = $this->applyScopeViewConfig($config, $scope);
        } else {
            $scope = 'all';
        }

        ModuleOwnScope::apply($query, $request->user(), $module);

        // Хүснэгтэд шүүж харсныгаа л татна.
        $this->applyServerFilters($request, $config, $query);

        // Сонгосон мөр байвал зөвхөн түүнийг татна.
        $ids = collect(explode(',', (string) $request->query('ids', '')))
            ->map(fn ($id) => (int) trim($id))
            ->filter()
            ->values();

        if ($ids->isNotEmpty()) {
            $query->whereIn('id', $ids->all());
        }

        $columns = $config['columns'];
        $numberLabel = $config['row_number'] ?? null;
        $records = $query->limit(2000)->get();

        // Д/д нь ихээсээ бага руу — хүснэгтэд харагдаж байгаатай ижил.
        $total = $records->count();

        $headings = array_merge(
            $numberLabel ? [$numberLabel] : [],
            array_map(fn (array $col) => (string) $col['label'], $columns),
        );

        $rows = $records->values()->map(function (Model $record, int $index) use ($columns, $config, $module, $numberLabel, $total) {
            $serialized = $this->serialize($record, $config, $module);

            $cells = array_map(
                fn (array $col) => (string) ($serialized[$col['key']] ?? '—'),
                $columns,
            );

            return $numberLabel ? array_merge([(string) ($total - $index)], $cells) : $cells;
        })->all();

        $title = $config['title'].($scope !== 'all' && isset($scopes[$scope]) ? ' — '.$scopes[$scope] : '');
        $tmp = tempnam(sys_get_temp_dir(), 'module_export_');

        if ($format === 'xlsx') {
            $path = $tmp.'.xlsx';
            $xlsx->write($path, $title, $headings, $rows);
            $mime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        } elseif ($format === 'docx') {
            $path = $tmp.'.docx';
            $widths = array_fill(0, count($headings), (int) floor(100 / max(1, count($headings))));

            // Word бичигч нь мөрийг {type, cells} хэлбэрээр хүлээдэг —
            // энгийн жагсаалт өгвөл нүдгүй мөр үүсч, файл нээгдэхгүй.
            $docxRows = array_map(
                fn (array $cells) => ['type' => 'data', 'cells' => $cells],
                $rows,
            );

            $docx->write($path, $title, $headings, $widths, $docxRows, [], landscape: true);
            $mime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
        } else {
            $path = $tmp.'.pdf';
            $pdf->write($path, $title, $headings, $rows, landscape: true);
            $mime = 'application/pdf';
        }

        @unlink($tmp);

        return response()
            ->download($path, $module.'.'.$format, ['Content-Type' => $mime])
            ->deleteFileAfterSend();
    }

    /**
     * Excel/Word файлыг уншиж, оруулахын өмнө урьдчилан харуулна.
     */
    public function importPreview(
        Request $request,
        string $module,
        TabularFileReader $reader,
        AssignmentRegisterImporter $importer,
        ModuleRowImporter $genericImporter,
    ): JsonResponse {
        $config = $this->configFor($module);

        abort_unless($config['file_import'] ?? false, 404);
        abort_unless(ModuleAccess::canEdit($request->user(), $module), 403);

        $request->validate([
            'file' => ['required', 'file', 'mimes:'.implode(',', TabularFileReader::EXTENSIONS), 'max:20480'],
        ], [], ['file' => 'файл']);

        $file = $request->file('file');
        $rows = $reader->rows($file->getRealPath(), $file->getClientOriginalExtension());

        if ($module === 'assignments') {
            $analysed = $importer->analyse($rows);
            $entries = $importer->build($analysed['rows'], $analysed['mapping']);
            $fields = AssignmentRegisterImporter::FIELDS;
        } else {
            $fields = collect($config['fields'])->pluck('label', 'name')->all();
            $analysed = $genericImporter->analyse($rows, $config['fields']);
            $entries = $genericImporter->build($analysed['rows'], $analysed['mapping'], $config['fields']);
        }

        return response()->json([
            'headers' => $analysed['headers'],
            'mapping' => $analysed['mapping'],
            'fields' => $fields,
            'rows' => array_slice($analysed['rows'], 0, 400),
            'entries' => $entries,
            'total' => count($entries),
        ]);
    }

    /**
     * Урьдчилан харсан мөрүүдийг идэвхтэй табд хадгална.
     */
    public function importStore(
        Request $request,
        string $module,
        AssignmentRegisterImporter $importer,
    ): RedirectResponse {
        $config = $this->configFor($module);

        abort_unless($config['file_import'] ?? false, 404);
        abort_unless(ModuleAccess::canEdit($request->user(), $module), 403);

        $scopes = $config['scopes'] ?? [];

        $data = $request->validate([
            'scope' => [$scopes ? 'required' : 'nullable', 'string'],
            'entries' => ['required', 'array', 'min:1'],
            'entries.*' => ['array'],
        ]);

        if ($scopes) {
            abort_unless(array_key_exists($data['scope'], $scopes), 422, 'Ийм хэсэг алга.');
        }

        $result = $module === 'assignments'
            ? $importer->store($data['scope'], $data['entries'])
            : $this->storeGenericImport($request, $config, $data['entries']);

        // Импортыг нэг бичлэгээр тэмдэглэнэ — мөр бүрээр биш.
        if ($result['created'] > 0) {
            AuditLog::record(
                modelType: $module,
                modelId: null,
                action: 'imported',
                scope: $data['scope'] ?? null,
                label: $scopes[$data['scope'] ?? ''] ?? $config['title'],
                summary: sprintf(
                    '%d мөр нэмэгдэж, %d мөр давхардсан тул алгасав.',
                    $result['created'],
                    $result['skipped'],
                ),
            );
        }

        $message = sprintf('%d мөр нэмэгдлээ.', $result['created']);

        if ($result['skipped'] > 0) {
            $message .= sprintf(' %d мөр давхардсан тул алгаслаа.', $result['skipped']);
        }

        // Алдаатай мөрийг нуухгүй — юу нь болоогүйг шууд харуулна.
        if (($result['failed'] ?? 0) > 0) {
            $message .= sprintf(' %d мөр алдаатай: %s', $result['failed'], implode(' | ', $result['errors']));
        }

        return redirect()
            ->route($module.'.index', $scopes ? ['scope' => $data['scope']] : [])
            ->with($result['created'] > 0 ? 'success' : 'warning', $message);
    }

    /**
     * Person_name-гүй (жишээ нь Төлөвлөгөө) модулиудын импорт — анхны
     * талбарын (жишээ нь «Гарчиг») утгаар давхардлыг шалгана.
     *
     * @param  list<array<string, mixed>>  $entries
     * @return array{created: int, skipped: int, failed: int, errors: list<string>}
     */
    private function storeGenericImport(Request $request, array $config, array $entries): array
    {
        $model = $config['model'];
        $primary = $config['fields'][0]['name'] ?? null;
        $normalize = fn (string $v) => mb_strtolower(trim($v));

        $existing = $primary
            ? $model::query()->pluck($primary)
                ->filter()
                ->map(fn ($v) => $normalize((string) $v))
                ->flip()
                ->all()
            : [];

        $created = 0;
        $skipped = 0;
        $failed = 0;
        $errors = [];

        foreach ($entries as $index => $entry) {
            $primaryValue = $primary ? trim((string) ($entry[$primary] ?? '')) : '';

            if ($primary && $primaryValue === '') {
                $skipped++;

                continue;
            }

            $key = $primary ? $normalize($primaryValue) : null;

            if ($key !== null && isset($existing[$key])) {
                $skipped++;

                continue;
            }

            $data = array_merge($config['defaults'] ?? [], array_filter($entry, fn ($v) => $v !== null));
            $data = $this->applyCreateHooks($request, $config, $data);

            try {
                $model::query()->create($data);
            } catch (\Throwable $e) {
                $failed++;

                if (count($errors) < 3) {
                    $errors[] = ($index + 1).'-р мөр: '.$e->getMessage();
                }

                continue;
            }

            if ($key !== null) {
                $existing[$key] = true;
            }

            $created++;
        }

        return ['created' => $created, 'skipped' => $skipped, 'failed' => $failed, 'errors' => $errors];
    }

    public function store(Request $request, string $module): RedirectResponse
    {
        $config = $this->configFor($module);
        abort_unless(ModuleAccess::canEdit($request->user(), $module), 403);

        // Хүснэгтэд хоосон мөр нэмээд нүдэн дээр нь бөглөх горим.
        if ($request->boolean('blank') && ($config['blank_row'] ?? false)) {
            return $this->storeBlankRow($request, $module, $config);
        }

        $config = $this->applyActiveScopeView($request, $config);

        $data = $this->validated($request, $config);
        $data = array_merge($config['defaults'] ?? [], $data);
        $data = $this->applyScopeToData($request, $config, $data);
        ModuleOwnScope::assertCanCreate($request->user(), $module, $data);
        $data = $this->applyCreateHooks($request, $config, $data);
        $data = $this->normalizeDecreeData($config, $data);
        $data = $this->applyCasePickers($config, $data, (string) ($data['scope'] ?? 'hhnj'));
        $data = $this->storeUploadedFiles($request, $config, $data);

        if (collect($config['fields'])->contains(fn (array $f) => ($f['name'] ?? '') === 'published_at')
            && empty($data['published_at'])) {
            $data['published_at'] = now();
        }

        $row = $config['model']::create($data);

        $this->log($module, $row, 'created', $config);

        $this->notifyRelatedEmployees($module, $row, $data);

        return back()->with('success', 'Амжилттай хадгаллаа.');
    }

    /**
     * Өөрчлөлтийн лог үлдээнэ.
     *
     * @param  array<string, mixed>|null  $changes
     */
    private function log(
        string $module,
        Model $row,
        string $action,
        array $config,
        ?string $summary = null,
        ?array $changes = null,
        ?array $snapshot = null,
    ): void {
        AuditLog::record(
            modelType: $module,
            modelId: $row->getKey(),
            action: $action,
            scope: (string) ($row->{$config['scope_column'] ?? 'scope'} ?? '') ?: null,
            label: $this->rowLabel($row),
            summary: $summary,
            changes: $changes,
            snapshot: $snapshot,
        );
    }

    /** Логт харагдах богино нэр. */
    private function rowLabel(Model $row): string
    {
        foreach (['person_name', 'title', 'name', 'destination'] as $key) {
            $value = trim((string) ($row->{$key} ?? ''));

            if ($value !== '') {
                return $value;
            }
        }

        return '#'.$row->getKey();
    }

    /**
     * Өөрчлөгдсөн талбаруудыг хуучин/шинэ утгаар нь тэмдэглэнэ.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, array{from: string, to: string}>
     */
    private function changedFields(Model $row, array $data, array $config): array
    {
        $labels = collect($config['fields'] ?? [])->pluck('label', 'name');
        $changes = [];

        foreach ($data as $name => $new) {
            $old = $row->getOriginal($name);

            $oldText = $old instanceof \DateTimeInterface ? $old->format('Y-m-d') : (string) ($old ?? '');
            $newText = $new instanceof \DateTimeInterface ? $new->format('Y-m-d') : (string) ($new ?? '');

            if ($oldText === $newText) {
                continue;
            }

            $changes[(string) ($labels[$name] ?? $name)] = [
                // Буцаахдаа аль баганыг сэргээхээ мэдэхийн тулд нэрийг нь үлдээнэ.
                'field' => $name,
                'from' => $oldText,
                'to' => $newText,
            ];
        }

        return $changes;
    }

    /**
     * Тухайн модулийн өөрчлөлтийн түүх.
     */
    public function logs(Request $request, string $module): JsonResponse
    {
        $config = $this->configFor($module);
        $this->authorizeModule($request, $module);

        $scope = (string) $request->query('scope', 'all');

        $rows = AuditLog::query()
            ->with('user:id,name')
            ->where('model_type', $module)
            ->when(
                $scope !== 'all' && array_key_exists($scope, $config['scopes'] ?? []),
                fn ($query) => $query->where('scope', $scope),
            )
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'action_label' => $log->actionLabel(),
                'label' => $log->label,
                'summary' => $log->summary,
                'changes' => $log->changes,
                'scope' => $config['scopes'][$log->scope] ?? $log->scope,
                'user' => $log->user?->name ?? 'Систем',
                'at' => optional($log->created_at)?->format('Y-m-d H:i'),
            ]);

        return response()->json(['rows' => $rows]);
    }

    /**
     * ҮЖ-ийн лавлахаас хайна.
     *
     * Лавлах нь 2400 гаруй зүйлтэй тул бүгдийг нь нэг дор илгээхгүй —
     * бичсэн үгээр нь шүүж, эхний 40-ийг буцаана.
     *
     * Эрх: тухайн модулийг харах эрхтэй, мөн ҮЖ-ээс сонгодог багана
     * тохируулсан модуль дээр л ажиллана.
     */
    public function caseCatalog(Request $request, string $module): JsonResponse
    {
        $config = $this->configFor($module);
        $this->authorizeModule($request, $module);

        $hasCatalog = collect($this->allColumns($config))
            ->contains(fn (array $column) => ! empty($column['edit_catalog']));

        abort_unless($hasCatalog, 404);

        $term = trim((string) $request->query('q', ''));

        $rows = ArchiveCaseCatalog::query()
            ->search($term)
            ->orderBy('sort_order')
            ->limit(40)
            ->get();

        return response()->json([
            'total' => ArchiveCaseCatalog::query()->search($term)->count(),
            'rows' => $rows->map(fn (ArchiveCaseCatalog $row) => [
                'value' => 'ҮЖ#'.$row->id,
                'code' => $row->code(),
                'title' => $row->title,
                'section' => $row->section,
                'paper' => $row->retention_paper,
                'digital' => $row->retention_digital,
                'note' => $row->note,
            ])->all(),
        ]);
    }

    /**
     * Сүүлийн үйлдлээ буцаана.
     *
     * Зөвхөн өөрийн хийсэн үйлдлийг, зөвхөн засах эрхтэй мөрөн дээр.
     */
    public function undo(Request $request, string $module): RedirectResponse
    {
        return $this->undoStep($request, $module, 'undo');
    }

    /** Буцаасан үйлдлээ дахин хийнэ. */
    public function redo(Request $request, string $module): RedirectResponse
    {
        return $this->undoStep($request, $module, 'redo');
    }

    private function undoStep(Request $request, string $module, string $step): RedirectResponse
    {
        $config = $this->configFor($module);
        abort_unless(ModuleAccess::canEdit($request->user(), $module), 403);

        $user = $request->user();

        $allows = fn (Model $row) => ModuleOwnScope::allows($user, $module, $row);

        $result = $step === 'undo'
            ? ModuleUndo::undo($user, $module, $config['model'], $allows)
            : ModuleUndo::redo($user, $module, $config['model'], $allows);

        if (! $result['ok']) {
            return back()->with('warning', $result['message']);
        }

        AuditLog::record(
            modelType: $module,
            modelId: null,
            action: 'restored',
            summary: $result['message'],
        );

        return back()->with('success', $result['message']);
    }

    /**
     * ХХНЖ-ийн хэргүүдээс хайна.
     *
     * Байнгын, түр хадгалах хадгаламжийн нэгжийг ХХНЖ дээр бүртгэсэн
     * хэргээс үүсгэдэг тул гарчгийг нь тэндээс сонгоно.
     *
     * Эрх: модулийг харах эрхтэй байхаас гадна «хамааралтай» эрхтэй
     * хүнд зөвхөн өөрийнх нь хариуцах хэргүүд харагдана.
     */
    public function caseList(Request $request, string $module): JsonResponse
    {
        $config = $this->configFor($module);
        $this->authorizeModule($request, $module);

        $hasPicker = collect($this->allColumns($config))
            ->contains(fn (array $column) => ! empty($column['edit_case_list']));

        abort_unless($hasPicker, 404);

        $term = trim((string) $request->query('q', ''));
        $scope = (string) $request->query('scope', '');

        $query = $config['model']::query()
            ->where('scope', 'hhnj')
            ->when($term !== '', fn ($q) => $q->where(function ($q) use ($term) {
                $q->where('title', 'like', '%'.$term.'%')
                    ->orWhere('index_code', 'like', $term.'%')
                    ->orWhere('retention', 'like', '%'.$term.'%');
            }));

        ModuleOwnScope::apply($query, $request->user(), $module);

        $rows = $query->orderBy('index_code')->get();

        /*
         * Табдаа тохирох хэргийг нь урьдчилж шүүнэ: байнгын хэсэгт
         * «байнга» хадгалах, түр хэсэгт хугацаатай хэрэг. «all=1»
         * бол бүгдийг нь харуулна.
         *
         * Том, жижиг үсгийг нь ялгахгүйн тулд (өгөгдөлд «Байнга»,
         * «байнга» хоёул бий) SQL биш PHP дээр шүүв — кирилл үсгийг
         * SQLite-ийн LIKE нь зөв харьцуулдаггүй.
         */
        if (! $request->boolean('all') && in_array($scope, ['bainga', 'tur'], true)) {
            $forever = fn ($row) => mb_stripos((string) $row->retention, 'байнга') !== false
                || mb_stripos((string) $row->retention_digital, 'байнга') !== false;

            $rows = $rows->filter(fn ($row) => $scope === 'bainga' ? $forever($row) : ! $forever($row));
        }

        $rows = $rows->take(40)->values();

        return response()->json([
            'total' => $rows->count(),
            'rows' => $rows->map(fn ($row) => [
                'value' => 'ХХНЖ#'.$row->getKey(),
                'code' => $row->index_code ?: '—',
                'title' => $row->title,
                'section' => $row->responsible,
                'paper' => $row->retention,
                'digital' => $row->retention_digital,
            ])->all(),
        ]);
    }

    /**
     * ХХНЖ-ээс сонгосон хэргийг гарчиг, хадгалах хугацаа болгон задална.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function applyCaseList(array $values, string $name, string $raw, array $config): array
    {
        if (! preg_match('/^ХХНЖ#(\d+)$/u', trim($raw), $m)) {
            return $values;
        }

        $case = $config['model']::query()->where('scope', 'hhnj')->find((int) $m[1]);

        if (! $case) {
            $values[$name] = null;

            return $values;
        }

        $values[$name] = $case->title;

        // «Жагсаалтын зүйлийн дугаар, хадгалах хугацаа» багана байвал нөхнө.
        if (filled($case->retention)) {
            $values['retention'] = $case->retention;
        }

        return $values;
    }

    /**
     * Шинэ мөр нэмэх цонхны ҮЖ, индексийн сонголтыг задална.
     *
     * Хүснэгтийн нүдтэй ижил дүрэм: ҮЖ-ээс сонгосон бол хадгалах
     * хугацаа нь хамт бичигдэнэ, нэгж сонгосон бол дугаар нь нэмэгдэнэ.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function applyCasePickers(array $config, array $data, string $scope): array
    {
        foreach ($config['fields'] ?? [] as $field) {
            $name = (string) ($field['name'] ?? '');
            $type = (string) ($field['type'] ?? '');

            if ($name === '' || ! array_key_exists($name, $data)) {
                continue;
            }

            if ($type === 'archive_case_catalog') {
                $data = $this->applyCaseCatalog($data, $name, (string) ($data[$name] ?? ''));
            }

            if ($type === 'archive_case_list') {
                $data = $this->applyCaseList($data, $name, (string) ($data[$name] ?? ''), $config);
            }

            if ($type === 'archive_index_unit' && ArchiveCaseIndex::isUnit((string) ($data[$name] ?? ''))) {
                $data[$name] = ArchiveCaseIndex::nextCode((string) $data[$name], $scope);
            }
        }

        return $data;
    }

    /**
     * ҮЖ-ээс сонгосон зүйлийг гарчиг, хадгалах хугацаа болгон задална.
     *
     * Сонголтын утга «ҮЖ#12» хэлбэртэй ирнэ. Таарахгүй бол (хэрэглэгч
     * гараараа бичсэн) юу ч өөрчлөхгүй — бичсэн нь хэвээр хадгалагдана.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function applyCaseCatalog(array $values, string $name, string $raw): array
    {
        $raw = trim($raw);

        if (preg_match('/^ҮЖ#(\d+)$/u', $raw, $m)) {
            $entry = ArchiveCaseCatalog::query()->find((int) $m[1]);
        } elseif ($raw !== '') {
            /*
             * Цонхонд гарчгийг нь бүтнээр нь бичсэн бол (сонгосон, эсвэл
             * жагсаалтаас хуулсан) мөн нь таарвал хугацааг нь нөхнө.
             */
            $entry = ArchiveCaseCatalog::query()
                ->where('title', $raw)
                ->orderBy('sort_order')
                ->first();

            if (! $entry) {
                return $values;
            }
        } else {
            return $values;
        }

        if (! $entry) {
            // Лавлахаас олдохгүй бол түлхүүрийг нүдэнд бичихгүй.
            $values[$name] = null;

            return $values;
        }

        $values[$name] = $entry->title;
        $values['retention'] = $entry->retention('paper');
        $values['retention_digital'] = $entry->retention('digital');

        return $values;
    }

    /**
     * Хүснэгтийн нүдэн дээр нэг талбарыг шууд солино.
     *
     * Бүтэн маягт нээхгүйгээр «Баталсан» гэх мэт нэг талбарыг сольж
     * болно. Зөвхөн тохиргоонд зөвшөөрсөн талбарыг хүлээн авна.
     */
    public function updateField(Request $request, string $module, int $id): RedirectResponse
    {
        $config = $this->configFor($module);
        abort_unless(ModuleAccess::canEdit($request->user(), $module), 403);

        $row = $config['model']::query()->whereKey($id)->firstOrFail();
        abort_unless(ModuleOwnScope::allows($request->user(), $module, $row), 403);

        /*
         * Таб бүр өөр баганатай байж болно — бүх табын баганыг нийлүүлж
         * шалгана, эс бөгөөс зөвхөн үндсэн табын нүд засагдана.
         */
        $columns = $this->allColumns($config);
        $allowed = collect($columns)->pluck('edit')->filter()->all();
        $name = (string) $request->input('field');

        abort_unless(in_array($name, $allowed, true), 422, 'Энэ талбарыг шууд засах боломжгүй.');

        // «Хэд хоног» нь хадгалагддаггүй — эхлэх огнооноос дуусахыг нь бодно.
        if ($name === 'days') {
            return $this->updateDayCount($request, $module, $row, $config);
        }

        $field = collect($this->allFields($config))->firstWhere('name', $name);
        abort_unless($field !== null, 404);

        /*
         * Нэг талбарыг хэд хэдэн таб өөр тохиргоотой зарлаж болно
         * (жишээ нь ХХНЖ-ийн гарчиг нь ҮЖ-ээс сонгогддог, бусад таб
         * дээр энгийн текст). Тиймээс бүгдийг нь нийлүүлж авна.
         */
        $column = collect($columns)
            ->where('edit', $name)
            ->reduce(fn (array $carry, array $column) => array_merge($carry, $column), []);

        $rules = ['nullable'];

        if (($field['type'] ?? '') === 'select') {
            $rules[] = Rule::in(array_keys($field['options'] ?? []));
        } elseif (($field['type'] ?? '') === 'date') {
            $rules[] = 'date';
        } elseif (($field['type'] ?? '') === 'number') {
            /*
             * Зөвхөн бүхэл тоо — хуудасны тоо, хүний тоо гэх мэт.
             * Шинэ мөр нэмэх цонх ч «integer» шалгадаг тул хоёр зам
             * нэг дүрэмтэй болно.
             */
            $rules[] = 'integer';
            $rules[] = 'min:0';
        } else {
            $rules[] = 'string';
            $rules[] = 'max:5000';
        }

        $data = $request->validate(['value' => $rules], [], ['value' => mb_strtolower($field['label'] ?? $name)]);

        $values = [$name => $data['value'] ?? null];

        /*
         * ҮЖ-ээс сонгосон гарчиг — хадгалах хугацаа нь хамт бичигдэнэ.
         *
         * Сонгоход «ҮЖ#12» гэсэн түлхүүр ирдэг. Хэрэглэгч гараараа
         * бичсэн бол энэ нөхцөл таарахгүй тул бичсэн нь шууд хадгалагдана.
         */
        if (! empty($column['edit_catalog'])) {
            $values = $this->applyCaseCatalog($values, $name, (string) ($data['value'] ?? ''));
        }

        /*
         * Байнгын, түр хадгалах нэгжийн гарчгийг ХХНЖ-ээс сонгосон бол
         * жагсаалтын зүйлийн дугаар, хадгалах хугацаа нь хамт орно.
         */
        if (! empty($column['edit_case_list'])) {
            $values = $this->applyCaseList($values, $name, (string) ($data['value'] ?? ''), $config);
        }

        /*
         * Хэргийн индекс — зөвхөн нэгжийн дугаар сонгосон бол («04»)
         * тухайн нэгжийн дараагийн сул дугаарыг нь нэмж тавина.
         */
        if (! empty($column['edit_index_unit']) && ArchiveCaseIndex::isUnit((string) ($data['value'] ?? ''))) {
            $values[$name] = ArchiveCaseIndex::nextCode(
                (string) $data['value'],
                (string) ($row->scope ?? 'hhnj'),
            );
        }

        /*
         * Албан тушаал нь нэрээсээ хамаарна.
         *
         * Нэрийг сонгоход утасны жагсаалтаас албан тушаалыг нь олж
         * тавина, нэрийг арилгахад албан тушаал нь ч арилна.
         */
        if (! empty($column['edit_sync_position'])) {
            $target = is_string($column['edit_sync_position'])
                ? $column['edit_sync_position']
                : 'position';

            $values[$target] = filled($values[$name])
                ? PhoneDirectoryEntry::positionFor((string) $values[$name])
                : null;
        }

        /*
         * Байгууллага, хэлтэс нь ч нэрээсээ хамаарна — утасны
         * жагсаалтад бүртгэлтэй байгууллагыг нь шууд тавина.
         */
        if (! empty($column['edit_sync_org'])) {
            $target = is_string($column['edit_sync_org'])
                ? $column['edit_sync_org']
                : 'org_name';

            $values[$target] = filled($values[$name])
                ? PhoneDirectoryEntry::orgFor((string) $values[$name])
                : null;
        }

        $changes = $this->changedFields($row, $values, $config);

        $row->update($values);

        if ($changes !== []) {
            $this->log($module, $row, 'updated', $config, changes: $changes);
        }

        return back()->with('success', 'Хадгаллаа.');
    }

    /**
     * Хоногоор дуусах огноог тохируулна.
     *
     * Эхлэх өдрийг оролцуулж тоолно: 1 хоног = эхлэх өдөр өөрөө.
     */
    private function updateDayCount(
        Request $request,
        string $module,
        Model $row,
        array $config,
    ): RedirectResponse {
        $data = $request->validate([
            'value' => ['nullable', 'integer', 'min:1', 'max:365'],
        ], [], ['value' => 'хоног']);

        $days = $data['value'] ?? null;

        if ($days === null) {
            $row->update(['end_date' => null]);

            return back()->with('success', 'Хадгаллаа.');
        }

        if (! $row->start_date) {
            return back()->withErrors([
                'value' => 'Эхлэх огноог нь эхлээд оруулна уу.',
            ]);
        }

        $end = $row->start_date->copy()->addDays($days - 1)->format('Y-m-d');

        $changes = $this->changedFields($row, ['end_date' => $end], $config);

        $row->update(['end_date' => $end]);

        if ($changes !== []) {
            $this->log($module, $row, 'updated', $config, changes: $changes);
        }

        return back()->with('success', 'Хадгаллаа.');
    }

    /**
     * Засах маягтад дүүргэх түүхий утгуудыг буцаана.
     *
     * Хүснэгтийн жагсаалт хэдэн зуун мөртэй байдаг тул эдгээрийг бүх мөрөнд
     * урьдчилж илгээхгүй — засах товч дарсан үед л татна.
     */
    public function editValues(Request $request, string $module, int $id): JsonResponse
    {
        $config = $this->configFor($module);
        abort_unless(ModuleAccess::canEdit($request->user(), $module), 403);

        $row = $config['model']::query()->whereKey($id)->firstOrFail();
        abort_unless(ModuleOwnScope::allows($request->user(), $module, $row), 403);

        $config = $this->applyActiveScopeView($request, $config);

        $values = [];

        foreach ($config['fields'] as $field) {
            $name = $field['name'];
            $type = $field['type'] ?? 'text';

            if ($type === 'file') {
                continue;
            }

            $value = $row->{$name} ?? null;

            $values[$name] = match ($type) {
                'checkbox' => (bool) $value,
                'date' => $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : (string) ($value ?? ''),
                'datetime' => $value instanceof \DateTimeInterface ? $value->format('Y-m-d\TH:i') : (string) ($value ?? ''),
                default => (string) ($value ?? ''),
            };
        }

        return response()->json(['values' => $values]);
    }

    /**
     * Бүртгэлтэй мөрийг засна.
     *
     * Шинээр нэмэх маягттай ижил талбаруудыг ашиглана. Файл шинээр
     * оруулаагүй бол хуучин файл хэвээр үлдэнэ.
     */
    public function update(Request $request, string $module, int $id): RedirectResponse
    {
        $config = $this->configFor($module);
        abort_unless(ModuleAccess::canEdit($request->user(), $module), 403);

        $row = $config['model']::query()->whereKey($id)->firstOrFail();
        abort_unless(ModuleOwnScope::allows($request->user(), $module, $row), 403);

        $config = $this->applyActiveScopeView($request, $config);

        $data = $this->validated($request, $config);
        $data = $this->normalizeDecreeData($config, $data);
        $data = $this->applyCasePickers($config, $data, (string) ($row->scope ?? 'hhnj'));
        $data = $this->storeUploadedFiles($request, $config, $data);

        $changes = $this->changedFields($row, $data, $config);

        $row->update($data);

        if ($changes !== []) {
            $this->log($module, $row, 'updated', $config, changes: $changes);
        }

        return back()->with('success', 'Хадгаллаа.');
    }

    /**
     * Хоосон мөр үүсгэнэ.
     *
     * Заавал бөглөх талбаруудыг шаардахгүй — хэрэглэгч хүснэгтэн дээрээ
     * нүд нүдээр нь бөглөнө.
     */
    private function storeBlankRow(Request $request, string $module, array $config): RedirectResponse
    {
        $config = $this->applyActiveScopeView($request, $config);

        $data = $this->applyScopeToData($request, $config, $config['defaults'] ?? []);

        /*
         * Хоосон утга хүлээж авдаггүй багана руу хоосон тэмдэгт тавина.
         *
         * «Гарчиг» гэх мэт багана NULL байж чадахгүй тул хоосон мөр
         * нэмэхэд алдаа заадаг байв. Хоосноор үүсгээд, нүдэн дээр нь
         * бөглөнө. NULL зөвшөөрдөг баганыг хөндөхгүй.
         */
        foreach ($this->requiredBlankValues($config) as $name => $value) {
            if (! array_key_exists($name, $data)) {
                $data[$name] = $value;
            }
        }

        $data = $this->applyCreateHooks($request, $config, $data);

        ModuleOwnScope::assertCanCreate($request->user(), $module, $data);

        $row = $config['model']::create($data);

        $this->log($module, $row, 'created', $config, summary: 'Хоосон мөр нэмэв.');

        return back()
            ->with('success', 'Мөр нэмлээ. Нүд бүр дээр нь дарж бөглөнө үү.')
            ->with('new_row', $row->getKey());
    }

    /**
     * Модулийн бүртгэлээс холбоотой албан хаагчдад push мэдэгдэнэ.
     *
     * @param  array<string, mixed>  $data
     */
    private function notifyRelatedEmployees(string $module, Model $row, array $data): void
    {
        $notifier = app(\App\Services\Push\EmployeePushNotifier::class);

        match ($module) {
            'assignments' => $notifier->notifyUsers(
                array_filter([(int) ($row->user_id ?? 0)]),
                [
                    'title' => 'Томилолт бүртгэгдлээ',
                    'body' => trim(($data['destination'] ?? '').' · '.($data['start_date'] ?? '')),
                    'url' => '/modules/assignments',
                    'tag' => 'assignment',
                ],
            ),
            'meetings' => $notifier->notifyUsers(
                array_filter([(int) ($row->created_by ?? 0)]),
                [
                    'title' => 'Хурлын тэмдэглэл',
                    'body' => (string) ($data['title'] ?? 'Шинэ хурал'),
                    'url' => '/modules/meetings',
                    'tag' => 'meeting',
                ],
            ),
            'plans' => $notifier->notifyUsers(
                array_filter([(int) ($row->created_by ?? 0)]),
                [
                    'title' => 'Төлөвлөгөө бүртгэгдлээ',
                    'body' => (string) ($data['title'] ?? 'Шинэ төлөвлөгөө'),
                    'url' => '/modules/plans',
                    'tag' => 'plan',
                ],
            ),
            default => null,
        };
    }

    public function destroy(Request $request, string $module, int $id): RedirectResponse
    {
        $config = $this->configFor($module);
        abort_unless(ModuleAccess::canEdit($request->user(), $module), 403);

        $row = $config['model']::query()->whereKey($id)->firstOrFail();
        abort_unless(ModuleOwnScope::allows($request->user(), $module, $row), 403);

        $this->log($module, $row, 'deleted', $config, snapshot: $row->getAttributes());

        $this->deleteStoredFile($row);
        $row->delete();

        return back()->with('success', 'Устгалаа.');
    }

    /**
     * Мөр дээр нь файл хавсаргах, солих, устгах.
     *
     * Хоосон мөр нэмээд нүдээр бөглөдөг бүртгэлд «Шинэ нэмэх» маягт
     * ашиглагддаггүй тул файлыг хүснэгтээс шууд оруулна.
     */
    public function uploadFile(Request $request, string $module, int $id): RedirectResponse
    {
        $config = $this->configFor($module);
        abort_unless(ModuleAccess::canEdit($request->user(), $module), 403);

        $field = collect($config['fields'] ?? [])
            ->first(fn (array $f) => ($f['type'] ?? '') === 'file');

        abort_if($field === null, 404);

        $row = $config['model']::query()->whereKey($id)->firstOrFail();
        abort_unless(ModuleOwnScope::allows($request->user(), $module, $row), 403);

        $pathKey = (string) ($field['store_as'] ?? 'file_path');
        $nameKey = (string) ($field['name_as'] ?? 'file_name');

        // Хавсралтыг хасах.
        if ($request->boolean('remove')) {
            $this->deleteStoredFile($row);
            $row->update([$pathKey => null, $nameKey => null]);
            $this->log($module, $row, 'updated', $config, summary: 'Хавсралт устгав.');

            return back()->with('success', 'Хавсралт устлаа.');
        }

        $request->validate([
            'file' => [
                'required',
                'file',
                'mimes:'.($field['mimes'] ?? 'pdf,doc,docx'),
                'max:'.(int) ($field['max_kb'] ?? 20480),
            ],
        ], [], ['file' => mb_strtolower((string) ($field['label'] ?? 'файл'))]);

        // Хуучин хавсралт байвал орлуулахын өмнө устгана.
        $this->deleteStoredFile($row);

        $file = $request->file('file');

        $row->update([
            $pathKey => $file->store((string) ($field['folder'] ?? 'uploads'), 'local'),
            $nameKey => $file->getClientOriginalName(),
        ]);

        $this->log($module, $row, 'updated', $config, summary: 'Хавсралт оруулав.');

        return back()->with('success', 'Файл хавсаргалаа.');
    }

    /**
     * Оруулсан файлыг браузерт шууд харуулна (PDF) эсвэл татна.
     */
    public function download(Request $request, string $module, int $id): StreamedResponse
    {
        $config = $this->configFor($module);
        $this->authorizeModule($request, $module);

        $row = $config['model']::query()->whereKey($id)->firstOrFail();
        abort_unless(ModuleOwnScope::allows($request->user(), $module, $row), 403);

        $disk = $this->fileDisk($row->file_path ?? null);
        abort_unless($disk, 404);

        $name = (string) ($row->file_name ?: basename((string) $row->file_path));
        $mime = Storage::disk($disk)->mimeType($row->file_path) ?: 'application/octet-stream';
        if ($this->isPdfName($name)) {
            $mime = 'application/pdf';
        }

        $ascii = preg_replace('/[^\x20-\x7E]/', '_', $name) ?: 'file';

        return Storage::disk($disk)->response($row->file_path, $name, [
            'Content-Type' => $mime,
            'Content-Disposition' => "inline; filename=\"{$ascii}\"; filename*=UTF-8''".rawurlencode($name),
        ]);
    }

    private function moduleFromRequest(Request $request): string
    {
        $path = trim($request->path(), '/');
        $module = str_contains($path, '/') ? substr($path, strrpos($path, '/') + 1) : $path;

        return $module;
    }

    private function configOrFail(string $module): array
    {
        $config = config("module_resources.{$module}");
        abort_unless(is_array($config), 404);

        return $config;
    }

    private function configFor(string $module): array
    {
        return $this->withDynamicOptions(
            $this->withDynamicScopes($module, $this->configOrFail($module))
        );
    }

    /**
     * Сонгох талбарын утгыг мэдээллийн сангаас бөглөнө.
     *
     * Тохиргооны файлд бичих боломжгүй (утасны жагсаалтаас хамаарсан)
     * сонголтуудыг эндээс нэмнэ.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function withDynamicOptions(array $config): array
    {
        foreach ($config['fields'] ?? [] as $index => $field) {
            $source = $field['options_from'] ?? null;

            if ($source === null) {
                continue;
            }

            $config['fields'][$index]['options'] = match ($source) {
                'assignment_leaders' => AssignmentSheet::leaders(),
                'heltes_departments' => $this->heltesDepartmentOptions(),
                default => [],
            };
        }

        return $config;
    }

    /**
     * Утасны жагсаалтын «Хэлтэс» ангиллын байгууллагуудын нэрс — хяналт
     * тавих хэлтэс сонгоход ашиглана.
     *
     * @return array<string, string>
     */
    private function heltesDepartmentOptions(): array
    {
        return PhoneDirectoryEntry::query()
            ->where('category', 'heltes')
            ->orderBy('org_order')
            ->distinct()
            ->pluck('org_name')
            ->filter()
            ->mapWithKeys(fn (string $name) => [$name => $name])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function withDynamicScopes(string $module, array $config): array
    {
        if (empty($config['dynamic_scopes']) || $module !== 'regulations') {
            return $config;
        }

        $config['scopes'] = RegulationCategory::scopeMap();

        return $config;
    }

    private function authorizeModule(Request $request, string $module): void
    {
        abort_unless(ModuleAccess::canView($request->user(), $module), 403);
    }

    private function validated(Request $request, array $config): array
    {
        $rules = [];
        foreach ($config['fields'] as $field) {
            $name = $field['name'];
            $rule = [];
            $rule[] = ! empty($field['required']) ? 'required' : 'nullable';

            $rule[] = match ($field['type'] ?? 'text') {
                'number' => 'integer',
                'date' => 'date',
                'datetime' => 'date',
                'checkbox' => 'boolean',
                'file' => 'file',
                'select' => Rule::in(array_keys($field['options'] ?? [])),
                'textarea', 'text', 'directory_org', 'directory_person' => 'string',
                default => 'string',
            };

            if (($field['type'] ?? '') === 'file') {
                $mimes = (string) ($field['mimes'] ?? 'pdf,doc,docx');
                $maxKb = (int) ($field['max_kb'] ?? 20480);
                $rule[] = 'extensions:'.$mimes;
                $rule[] = 'max:'.$maxKb;
            }

            $rules[$name] = $rule;
        }

        $data = $request->validate($rules);

        foreach ($config['fields'] as $field) {
            if (($field['type'] ?? '') === 'checkbox') {
                $data[$field['name']] = $request->boolean($field['name']);
            }
            if (($field['type'] ?? '') === 'file') {
                unset($data[$field['name']]);
            }
        }

        return $data;
    }

    /**
     * NULL зөвшөөрдөггүй, анхны утгагүй багануудад тавих хоосон утга.
     *
     * @return array<string, string|int>
     */
    private function requiredBlankValues(array $config): array
    {
        $model = new $config['model'];

        $columns = collect(Schema::connection($model->getConnectionName())
            ->getColumns($model->getTable()))
            ->keyBy('name');

        $out = [];

        foreach ($this->allFields($config) as $field) {
            $name = (string) ($field['name'] ?? '');
            $column = $columns[$name] ?? null;

            if ($name === '' || $column === null) {
                continue;
            }

            if (($column['nullable'] ?? true) || ($column['default'] ?? null) !== null) {
                continue;
            }

            $out[$name] = ($field['type'] ?? 'text') === 'number' ? 0 : '';
        }

        return $out;
    }

    /** Үндсэн болон табын бүх баганыг нэг жагсаалт болгоно. */
    /**
     * Сервер талд шүүгддэг багануудыг хэрэглэнэ.
     *
     * Жагсаалт нь сүүлийн 1000 мөрөөр хязгаарлагддаг тул хөтөч дээрх
     * хайлт нь ачаалагдсан хэсгийг л шүүнэ. Хэлтэс гэх мэт бүлэглэх
     * баганыг бүрэн шүүхийн тулд сервер дээр, хязгаарлахаас нь өмнө
     * шүүнэ.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Model>  $query
     * @return array<string, string> Багана бүрийн сонгосон утга
     */
    private function applyServerFilters(Request $request, array $config, $query): array
    {
        $filters = [];

        foreach ($config['columns'] ?? [] as $column) {
            if (empty($column['server_filter'])) {
                continue;
            }

            $key = (string) $column['key'];
            $value = trim((string) $request->query('f_'.$key, ''));
            $filters[$key] = $value;

            if ($value === '') {
                continue;
            }

            // «—» нь бөглөөгүй мөрүүдийг шүүнэ.
            $value === '—'
                ? $query->where(fn ($q) => $q->whereNull($key)->orWhere($key, ''))
                : $query->where($key, $value);
        }

        return $filters;
    }

    private function allColumns(array $config): array
    {
        $columns = $config['columns'] ?? [];

        foreach ($config['scope_views'] ?? [] as $view) {
            foreach ($view['columns'] ?? [] as $column) {
                $columns[] = $column;
            }
        }

        return $columns;
    }

    /** Үндсэн болон табын бүх талбарыг нэг жагсаалт болгоно. */
    private function allFields(array $config): array
    {
        $fields = $config['fields'] ?? [];

        foreach ($config['scope_views'] ?? [] as $view) {
            foreach ($view['fields'] ?? [] as $field) {
                $fields[] = $field;
            }
        }

        return $fields;
    }

    /** Тухайн табд тусгайлан тохируулсан багана/талбарыг хэрэглэнэ. */
    private function applyScopeViewConfig(array $config, string $scope): array
    {
        $view = $config['scope_views'][$scope] ?? null;

        if ($view) {
            $config['columns'] = $view['columns'] ?? $config['columns'];
            $config['fields'] = $view['fields'] ?? $config['fields'];
        }

        return $config;
    }

    private function applyActiveScopeView(Request $request, array $config): array
    {
        $scopes = $config['scopes'] ?? [];
        if (! $scopes || empty($config['scope_views'])) {
            return $config;
        }

        $hideAll = (bool) ($config['hide_all_scope'] ?? false);
        $defaultScope = (string) ($config['default_scope'] ?? array_key_first($scopes));
        $scope = (string) ($request->input($config['scope_column'] ?? 'scope')
            ?: $request->query('scope', $hideAll ? $defaultScope : ''));

        if ($scope === '' || $scope === 'all' || ! array_key_exists($scope, $scopes)) {
            return $config;
        }

        $view = $config['scope_views'][$scope] ?? null;
        if ($view) {
            $config['columns'] = $view['columns'] ?? $config['columns'];
            $config['fields'] = $view['fields'] ?? $config['fields'];
        }

        return $config;
    }

    private function applyScopeToData(Request $request, array $config, array $data): array
    {
        $scopes = $config['scopes'] ?? [];
        $scopeColumn = $config['scope_column'] ?? null;
        if (! $scopes || ! $scopeColumn) {
            return $data;
        }

        $scope = (string) ($data[$scopeColumn] ?? $request->input($scopeColumn) ?? $request->query('scope', ''));
        if ($scope === '' || $scope === 'all' || ! array_key_exists($scope, $scopes)) {
            $scope = (string) ($config['default_scope'] ?? array_key_first($scopes));
        }

        $data[$scopeColumn] = $scope;

        return $data;
    }

    /**
     * Бланк / захирамжийн бүртгэлийн заавал талбаруудыг бөглөнө.
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeDecreeData(array $config, array $data): array
    {
        if (($config['model'] ?? null) !== \App\Models\Decree::class) {
            return $data;
        }

        if (($data['category'] ?? '') === 'blank') {
            $data['kind'] = $data['kind'] ?? 'blank';
            $blank = trim((string) ($data['blank_number'] ?? ''));
            $data['title'] = filled($data['title'] ?? null)
                ? $data['title']
                : ($blank !== '' ? 'Бланк '.$blank : 'Бланк');
            $data['number'] = $data['number'] ?? null;
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function storeUploadedFiles(Request $request, array $config, array $data): array
    {
        foreach ($config['fields'] as $field) {
            if (($field['type'] ?? '') !== 'file') {
                continue;
            }

            $input = $field['name'];
            unset($data[$input]);

            if (! $request->hasFile($input)) {
                continue;
            }

            $file = $request->file($input);
            $folder = (string) ($field['folder'] ?? 'uploads');
            $pathKey = (string) ($field['store_as'] ?? 'file_path');
            $nameKey = (string) ($field['name_as'] ?? 'file_name');

            $data[$pathKey] = $file->store($folder, 'local');
            $data[$nameKey] = $file->getClientOriginalName();
        }

        return $data;
    }

    private function deleteStoredFile(Model $row): void
    {
        $path = $row->file_path ?? null;
        $disk = $this->fileDisk($path);
        if ($disk) {
            Storage::disk($disk)->delete($path);
        }
    }

    private function applyCreateHooks(Request $request, array $config, array $data): array
    {
        $user = $request->user();

        return match ($config['on_create'] ?? null) {
            'attach_user_department' => array_merge($data, [
                'user_id' => $user->id,
                'department_id' => $user->department_id,
            ]),
            'attach_department' => array_merge($data, [
                'department_id' => $user->department_id,
            ]),
            'attach_creator' => array_merge($data, [
                'created_by' => $user->id,
            ]),
            'attach_issuer' => array_merge($data, [
                'issued_by' => $user->id,
                'issued_on' => $data['issued_on'] ?? Carbon::today()->toDateString(),
            ]),
            'attach_creator_department' => array_merge($data, [
                'created_by' => $user->id,
                'department_id' => $data['department_id'] ?? $user->department_id,
            ]),
            default => $data,
        };
    }

    /**
     * Утасны жагсаалтад бүртгэлтэй байгууллага, хүмүүсийг сонголт болгож дамжуулна.
     *
     * @return array<int, array<string, mixed>>
     */
    private function directoryFor(array $config): array
    {
        $needed = collect($config['fields'] ?? [])
            ->contains(fn (array $f) => in_array($f['type'] ?? '', ['directory_org', 'directory_person'], true));

        if (! $needed) {
            return [];
        }

        return PhoneDirectoryEntry::query()
            ->orderBy('org_order')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['org_name', 'category', 'person_name', 'position'])
            ->groupBy('org_name')
            ->map(fn ($rows, $orgName) => [
                'org_name' => $orgName,
                // Чөлөөний хамрах хүрээгээр шүүхэд ашиглана.
                'category' => $rows->first()->category ?? 'baiguullaga',
                'people' => $rows->map(fn (PhoneDirectoryEntry $row) => [
                    'name' => $row->person_name,
                    'position' => $row->position,
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }

    private function serialize(Model $row, array $config, string $module): array
    {
        $out = ['id' => $row->getKey()];

        foreach ($config['columns'] as $col) {
            $key = $col['key'];
            $out[$key] = match (true) {
                $key === 'file_label', $key === 'file' => $row->file_name ?: (filled($row->file_path ?? null) ? basename($row->file_path) : '—'),
                $key === ($config['scope_column'] ?? 'scope') && ! empty($config['scopes'])
                    => $config['scopes'][$row->{$key}] ?? ($row->{$key} ?? '—'),
                // Сонгох талбарын түлхүүрийг монгол нэрээр нь харуулна.
                ! empty($col['from_options'])
                    => $this->selectOptions($config, $key)[$row->{$key} ?? ''] ?? ($row->{$key} ?? '—'),
                /*
                 * Огнооны багана — зөвхөн он сар өдөр.
                 *
                 * Загварт «date» гэж хөрвүүлсэн багана Carbon болж
                 * ирдэг тул шууд мөр болговол «00:00:00» нь хамт
                 * харагддаг байв.
                 */
                ! empty($col['date'])
                    => $row->{$key} instanceof \DateTimeInterface
                        ? $row->{$key}->format('Y-m-d')
                        : ((string) ($row->{$key} ?? '') ?: '—'),
                default => $this->serializeValue($row, $key),
            };
        }

        /*
         * Засах горимд бөглөх түүхий утгууд.
         *
         * Хүснэгтэд харагдах утга нь орчуулагдсан байдаг (жишээ нь
         * «Зөвшөөрсөн») тул сонголт, огнооны нүдэнд түүхий утга хэрэгтэй.
         */
        $edit = [];

        foreach ($config['columns'] as $col) {
            if (empty($col['edit'])) {
                continue;
            }

            if ($col['edit'] === 'days') {
                $count = $this->dayCount($row);

                $edit[$col['key']] = $count === '—' ? '' : $count;

                continue;
            }

            $value = $row->{$col['edit']} ?? null;

            $edit[$col['key']] = $value instanceof \DateTimeInterface
                ? $value->format('Y-m-d')
                : (string) ($value ?? '');
        }

        if ($edit !== []) {
            $out['edit_values'] = $edit;
        }

        return $this->appendFileMeta($out, $row, $module);
    }

    /**
     * Хүснэгтийн нүдэнд харагдах сонголтууд.
     *
     * Нүд нарийн тул баганад «богино» тэмдэглэгээ хийсэн бол утгыг нь
     * өөрийг нь шошго болгоно (жишээ нь «О.Батжаргал — Засаг дарга»
     * гэхийн оронд зөвхөн «О.Батжаргал»).
     *
     * @return array<string, string>
     */
    private function inlineOptions(array $config, string $name, array $column): array
    {
        $options = $this->selectOptions($config, $name);

        if (! empty($column['inline_short'])) {
            return collect($options)->keys()->mapWithKeys(fn ($key) => [$key => $key])->all();
        }

        return $options;
    }

    /**
     * Багана бүрийн засварлах тодорхойлолт.
     *
     * @return array<string, array{field: string, type: string, options: array<string, string>, people: bool}>
     */
    private function inlineDefinitions(array $config): array
    {
        $out = [];

        foreach ($config['columns'] ?? [] as $column) {
            $field = $column['edit'] ?? null;

            if ($field === null) {
                continue;
            }

            $options = $this->inlineOptions($config, $field, $column);

            $out[$column['key']] = [
                'field' => $field,
                'type' => $column['edit_type'] ?? ($options ? 'select' : 'text'),
                'options' => $options,
                'people' => (bool) ($column['edit_people'] ?? false),
                // ҮЖ-ийн лавлахаас сонгох нүд.
                'catalog' => (bool) ($column['edit_catalog'] ?? false),
                // Нэгжийн индексээс сонгох нүд.
                'index_unit' => (bool) ($column['edit_index_unit'] ?? false),
                // ХХНЖ-ийн хэргээс сонгох нүд.
                'case_list' => (bool) ($column['edit_case_list'] ?? false),
                // Эхлэх, дуусах огноо сонгох нүд.
                'period_range' => (bool) ($column['edit_period_range'] ?? false),
            ];
        }

        return $out;
    }

    /**
     * Тухайн нэртэй талбарын сонголтууд.
     *
     * @return array<string, string>
     */
    private function selectOptions(array $config, string $key): array
    {
        $field = collect($config['fields'] ?? [])->firstWhere('name', $key);

        return $field['options'] ?? [];
    }

    private function serializeValue(Model $row, string $key): string
    {
        return match ($key) {
            // Цаасан бүртгэлээс орсон мөрд системд эрхгүй хүн ч байж болно.
            'user_name' => ($row->person_name ?? null) ?: ($row->user->name ?? '—'),
            'user_position' => ($row->position ?? null) ?: ($row->user->position ?? '—'),
            // Сонгосон бол тэр нэр, эс бөгөөс табын батлах албан тушаалтан.
            'approved_by' => ($row->approved_by ?? null)
                ?: (AssignmentSheet::signerName($row->approver ?? null) ?: '—'),
            // Эхлэх, дуусах огноогоор хоногийг бодно (хоёулаа оруулсан үед).
            'day_count' => $this->dayCount($row),
            'person_label' => $row->person_name ?: ($row->user->name ?? '—'),
            'kind_label' => method_exists($row, 'kindLabel') ? $row->kindLabel() : ($row->kind ?? '—'),
            'for_new_hires' => $row->for_new_hires ? 'Тийм' : 'Үгүй',
            'published_at', 'held_at', 'start_date', 'end_date', 'issued_on', 'due_on' => optional($row->{$key})->format(
                str_contains($key, 'held') ? 'Y-m-d H:i' : 'Y-m-d'
            ) ?? '—',
            default => (string) ($row->{$key} ?? '—'),
        };
    }

    /** «Хэд хоног» — эхлэх ба дуусах өдрийг оролцуулж тоолно. */
    private function dayCount(Model $row): string
    {
        $start = $row->start_date ?? null;
        $end = $row->end_date ?? null;

        if (! $start || ! $end) {
            return '—';
        }

        return (string) ($start->diffInDays($end) + 1);
    }

    /**
     * @return array<string, mixed>
     */
    private function appendFileMeta(array $out, Model $row, string $module): array
    {
        if (! in_array('file_path', $row->getFillable(), true)) {
            return $out;
        }

        $path = $row->file_path ?? null;
        $name = (string) ($row->file_name ?: ($path ? basename((string) $path) : ''));
        $out['file_name'] = $name !== '' ? $name : null;
        $out['has_file'] = filled($path);
        $out['file_url'] = filled($path) ? route('modules.file', ['module' => $module, 'id' => $row->getKey()]) : null;
        $out['file_is_pdf'] = $this->isPdfName($name);

        return $out;
    }

    private function fileDisk(?string $path): ?string
    {
        if (! filled($path)) {
            return null;
        }

        foreach (['local', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return $disk;
            }
        }

        return null;
    }

    private function isPdfName(?string $name): bool
    {
        return str_ends_with(strtolower((string) $name), '.pdf');
    }
}
