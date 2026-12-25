<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Modal from '@/Components/Modal.vue';
import InputError from '@/Components/InputError.vue';
import AssignmentSheetForm from '@/Components/AssignmentSheetForm.vue';
import CaseCatalogPicker from '@/Components/CaseCatalogPicker.vue';
import PeriodRangeCell from '@/Components/PeriodRangeCell.vue';
import SheetCell from '@/Components/SheetCell.vue';
import TableScrollViewport from '@/Components/TableScrollViewport.vue';
import YmdDateInput from '@/Components/YmdDateInput.vue';
import { cellMatchesFilter, EMPTY_FILTER_HINT, EMPTY_FILTER_PLACEHOLDER } from '@/utils/columnFilter';
import { formatYmdDisplay } from '@/utils/ymdDate';

const props = defineProps({
    module: String,
    title: String,
    description: String,
    columns: Array,
    // Хоосон биш бол зүүн талд дугаарласан багана гарна.
    rowNumberLabel: { type: String, default: null },
    // Д/д ихээсээ бага руу — эхний мөрийн дугаар.
    rowNumberStart: { type: Number, default: 0 },
    canImportFile: { type: Boolean, default: false },
    canExportFile: { type: Boolean, default: false },
    hasAuditLog: { type: Boolean, default: false },
    // Буцаах, дахих товчны төлөв: { can_undo, can_redo, undo_label, redo_label }
    undoState: { type: Object, default: () => ({}) },
    // Нүд бүрийн засварлах тодорхойлолт: { баганы түлхүүр: { field, type, options, people } }
    inlineFields: { type: Object, default: () => ({}) },
    canAddBlankRow: { type: Boolean, default: false },
    exportUrl: { type: String, default: null },
    fields: Array,
    rows: Array,
    canManage: Boolean,
    canManageScopes: { type: Boolean, default: false },
    scopeCategories: { type: Array, default: () => [] },
    storeUrl: String,
    scopeTabs: { type: Array, default: () => [] },
    // Сервер дээр шүүгддэг багана: { багана: сонгосон утга }.
    serverFilters: { type: Object, default: () => ({}) },
    externalLink: { type: Object, default: null },
    activeScope: { type: String, default: 'all' },
    scopeField: { type: String, default: null },
    directory: { type: Array, default: () => [] },
    rowActions: { type: Array, default: () => [] },
    // Тусгай маягт (A4 хэлбэрээр бөглөх) — жишээ нь томилолтын удирдамж.
    formLayout: { type: String, default: null },
    formMeta: { type: Object, default: () => ({}) },
});

const isSheetForm = computed(() => props.formLayout === 'assignment_sheet');

/* ── Багана тус бүрийн хайлт ─────────────────────────────────────────
 *
 * Захирамж, тушаалын хүснэгттэй ижил — толгойн доор багана бүрд хайх
 * нүд байрлана.
 */

const filters = reactive({});

props.columns.forEach((col) => (filters[col.key] = ''));

const hasFilters = computed(() => Object.values(filters).some((v) => String(v).trim() !== ''));

const clearFilters = () => Object.keys(filters).forEach((key) => (filters[key] = ''));

// Сервер талд «бөглөөгүй мөр» гэдгийг заах тэмдэг.
const SERVER_EMPTY = '—';

// Таб солигдоход хайлт цэвэрлэгдэнэ.
watch(() => props.activeScope, () => clearFilters());

/** Том/жижиг үсэг, ө/о, ү/у зэргийн зөрүүг үл тооно. */
const searchKey = (value) => String(value ?? '')
    .toLowerCase()
    .replace(/ө/g, 'о')
    .replace(/ү/g, 'у')
    .replace(/ё/g, 'е')
    .replace(/й/g, 'и');

const dateColumns = computed(() => props.columns.filter((c) => c.date).map((c) => c.key));

const matchesFilters = (row) => Object.entries(filters).every(([key, needle]) => (
    cellMatchesFilter(row[key], needle, {
        digits: dateColumns.value.includes(key),
        normalize: searchKey,
    })
));

/*
 * Толгой самбарын хайлтаас ирсэн үг.
 *
 * Багана болгонд тусад нь бичихийн оронд бүх баганыг нэг дор шүүнэ —
 * ингэснээр хаягаар дамжуулсан хайлт шууд үр дүнгээ харуулна.
 */
const page = usePage();
const jumpTerm = ref('');
const jumpRowId = ref(null);

const readJump = () => {
    try {
        const params = new URL(window.location.href).searchParams;
        jumpTerm.value = String(params.get('q') ?? '').trim();
        const row = Number(params.get('row'));
        jumpRowId.value = Number.isFinite(row) && row > 0 ? row : null;
    } catch {
        jumpTerm.value = '';
        jumpRowId.value = null;
    }
};

readJump();
watch(() => page.url, () => readJump());

const matchesJump = (row) => props.columns.some((col) => cellMatchesFilter(
    row[col.key],
    jumpTerm.value,
    { digits: dateColumns.value.includes(col.key), normalize: searchKey },
));

/*
 * Сервер талын шүүлт.
 *
 * Жагсаалт нь хамгийн сүүлийн 1000 мөрөөр хязгаарлагддаг тул хэлтэс
 * гэх мэт бүлэглэх баганыг хөтөч дээр шүүвэл эртний мөрүүд нь
 * орхигдоно. Тиймээс хаягийн мөрөөр дамжуулж сервер дээр шүүнэ.
 */
const serverFilterKeys = computed(() => Object.keys(props.serverFilters ?? {}));

const isServerFiltered = computed(() => Object.values(props.serverFilters ?? {}).some(
    (value) => String(value ?? '').trim() !== '',
));

/** Сервер талын бүх шүүлтийг хаягаас хасна. */
const clearServerFilters = () => {
    const url = new URL(window.location.href);

    serverFilterKeys.value.forEach((key) => url.searchParams.delete(`f_${key}`));
    router.get(`${url.pathname}${url.search}`, {}, { preserveScroll: true, preserveState: false });
};

const clearAllFilters = () => {
    clearFilters();

    if (isServerFiltered.value) {
        clearServerFilters();
    }
};

const setServerFilter = (key, value) => {
    const url = new URL(window.location.href);

    String(value ?? '').trim() === ''
        ? url.searchParams.delete(`f_${key}`)
        : url.searchParams.set(`f_${key}`, value);

    router.get(`${url.pathname}${url.search}`, {}, { preserveScroll: true, preserveState: false });
};

const clearJump = () => {
    jumpTerm.value = '';
    jumpRowId.value = null;

    try {
        const url = new URL(window.location.href);
        url.searchParams.delete('q');
        url.searchParams.delete('row');
        window.history.replaceState({}, '', url);
    } catch {
        // Хаягийг засаж чадсангүй — шүүлт нь аль хэдийн арилсан.
    }
};

const visibleRows = computed(() => {
    let rows = hasFilters.value ? props.rows.filter(matchesFilters) : props.rows;

    if (jumpTerm.value !== '') {
        rows = rows.filter(matchesJump);
    }

    return rows;
});

/*
 * Нэг дор бүх мөрийг зурахгүй — доош гүйлгэхэд нэмж зурна.
 */
const RENDER_STEP = 60;

const renderLimit = ref(RENDER_STEP);

const renderedRows = computed(() => visibleRows.value.slice(0, renderLimit.value));

const hasMoreRows = computed(() => visibleRows.value.length > renderedRows.value.length);

const sheetColumnCount = computed(
    () => props.columns.length
        + (props.canExportFile ? 1 : 0)
        + (props.rowNumberLabel ? 1 : 0)
        + (props.canManage || props.rowActions.length ? 1 : 0),
);

const growRenderLimit = () => {
    if (hasMoreRows.value) {
        renderLimit.value += RENDER_STEP;
    }
};

watch(() => [props.activeScope, hasFilters.value, visibleRows.value.length], () => {
    renderLimit.value = RENDER_STEP;
});

/**
 * Толгойн мөрүүдийг наалдуулах.
 *
 * Мөрийн өндөр нь дэлгэцийн өргөнөөс хамаарч өөрчлөгддөг тул байрлалыг
 * CSS-д тогтмолоор бичихгүй — бодит өндрийг нь хэмжиж дараалуулна.
 */
const sheetEl = ref(null);

const syncStickyHead = () => {
    const head = sheetEl.value?.querySelector('thead');

    if (! head) return;

    /*
     * Байрлалыг эхний мөрийн ирмэгээс хэмжинэ — өндрүүдийг нэмж бодвол
     * rowspan-тай нүд завсар үүсгэж, доогуурх мөр нэвт харагддаг.
     */
    const base = head.rows[0].getBoundingClientRect().top;

    Array.from(head.rows).forEach((row, index) => {
        const top = row.getBoundingClientRect().top - base;
        // 1 пикселээр давхарлана — хүрээ хуваалцсанаас үүсэх завсрыг арилгана.
        const offset = index === 0 ? 0 : Math.max(0, Math.round(top) - index);

        Array.from(row.cells).forEach((cell) => {
            cell.style.position = 'sticky';
            cell.style.top = `${offset}px`;
            /*
             * 20-оос доош — толгойн самбар (header, z-20) дээр нь байх
             * ёстой. Үгүй бол мэдэгдэл, хэрэглэгчийн цэс зэрэг нь наалдсан
             * хүснэгтийн толгойн ард нуугдана. CSS-тэй (14, 13, 12…) ижил.
             */
            cell.style.zIndex = String(14 - index);
        });
    });
};

const scheduleStickySync = () => nextTick(() => requestAnimationFrame(syncStickyHead));

watch(() => [props.rows.length, props.activeScope, hasFilters.value], scheduleStickySync);

/* ── Мөр сонгож татах ───────────────────────────────────────────────── */

const selectedIds = ref([]);

const isSelected = (id) => selectedIds.value.includes(id);

const toggleRow = (id) => {
    selectedIds.value = isSelected(id)
        ? selectedIds.value.filter((value) => value !== id)
        : [...selectedIds.value, id];
};

const allSelected = computed(
    () => props.rows.length > 0 && selectedIds.value.length === props.rows.length,
);

const toggleAll = () => {
    selectedIds.value = allSelected.value ? [] : props.rows.map((row) => row.id);
};

// Таб солигдоход сонголт хоосорно.
watch(() => props.activeScope, () => { selectedIds.value = []; });
watch(() => props.rows, () => {
    const ids = new Set(props.rows.map((row) => row.id));
    selectedIds.value = selectedIds.value.filter((id) => ids.has(id));
});

/*
 * Өөрчлөлтийн түүх — хэн, хэзээ, юуг сольсныг харуулна.
 */
const showLogs = ref(false);

/*
 * Буцаах, дахих.
 *
 * Сервер нь зөвхөн тухайн хэрэглэгчийн сүүлийн үйлдлийг буцаана.
 */
const undoBusy = ref(false);

/*
 * Буцаалтын хариуг харуулна.
 *
 * Энэ хуудас урьд нь ямар ч мэдэгдэл харуулдаггүй байв — буцаах
 * товч юу хийснийг хэлэхгүй бол хэрэглэгч мэдэхгүй.
 */
const flashNote = computed(() => {
    const flash = usePage().props.flash ?? {};

    if (flash.warning) { return { text: flash.warning, tone: 'warn' }; }
    if (flash.success) { return { text: flash.success, tone: 'ok' }; }

    return null;
});

const stepHistory = (name) => {
    if (undoBusy.value) { return; }

    undoBusy.value = true;

    router.post(route(`modules.${name}`, props.module), {}, {
        preserveScroll: true,
        onFinish: () => { undoBusy.value = false; },
    });
};

/*
 * Дэлгэц томсгох — хүснэгтийн хэсгийг бүтэн дэлгэцээр харуулна.
 * Хажуугийн цэс, толгой далдарч бүртгэл илүү олон мөр багтана.
 */
const pageRef = ref(null);
const isFullscreen = ref(false);

const syncFullscreen = () => {
    isFullscreen.value = !! document.fullscreenElement;
};

const toggleFullscreen = () => {
    if (document.fullscreenElement) {
        document.exitFullscreen?.();

        return;
    }

    pageRef.value?.requestFullscreen?.();
};

onMounted(() => document.addEventListener('fullscreenchange', syncFullscreen));
onBeforeUnmount(() => document.removeEventListener('fullscreenchange', syncFullscreen));
const logsBusy = ref(false);
const logRows = ref([]);

const openLogs = async () => {
    showLogs.value = true;
    logsBusy.value = true;

    try {
        const { data } = await window.axios.get(
            route('modules.logs', { module: props.module, scope: props.activeScope }),
        );
        logRows.value = data.rows ?? [];
    } catch (error) {
        logRows.value = [];
    } finally {
        logsBusy.value = false;
    }
};

const changeList = (changes) => Object.entries(changes ?? {});

// Үйлдэл бүрийг өнгөөр нь ялгана — захирамжийн түүхтэй ижил.
const logTone = (action) => ({
    created: 'bg-emerald-50 text-emerald-700',
    imported: 'bg-sky-50 text-sky-700',
    updated: 'bg-amber-50 text-amber-700',
    deleted: 'bg-rose-50 text-rose-700',
}[action] ?? 'bg-slate-100 text-slate-600');

const downloadOpen = ref(false);

const downloadFormats = [
    { format: 'xlsx', label: 'Excel (.xlsx)' },
    { format: 'docx', label: 'Word (.docx)' },
    { format: 'pdf', label: 'PDF' },
];

const download = (format) => {
    if (! props.exportUrl) {
        return;
    }

    const url = new URL(props.exportUrl, window.location.origin);
    url.searchParams.set('format', format);
    url.searchParams.set('scope', props.activeScope);

    // Сонгоогүй бол идэвхтэй табын бүх мөрийг татна.
    if (selectedIds.value.length) {
        url.searchParams.set('ids', selectedIds.value.join(','));
    }

    downloadOpen.value = false;
    window.location.href = url.toString();
};

// Д/д — хамгийн шинэ мөр хамгийн том дугаартай.
const rowNumber = (row) => {
    const position = props.rows.indexOf(row);

    return Math.max(1, (props.rowNumberStart || props.rows.length) - Math.max(0, position));
};

const showScopePanel = ref(false);
const showNewScope = ref(false);
const newScopeForm = useForm({ label: '' });
const scopeEdits = reactive({});

const syncScopeEdits = () => {
    props.scopeCategories.forEach((category) => {
        scopeEdits[category.id] = {
            label: category.label,
            sort_order: category.sort_order,
        };
    });
};

watch(
    () => props.scopeCategories,
    () => syncScopeEdits(),
    { immediate: true, deep: true },
);

const submitNewScope = () => {
    newScopeForm.post(route('regulations.categories.store'), {
        preserveScroll: true,
        onSuccess: () => {
            newScopeForm.reset();
            showNewScope.value = false;
        },
    });
};

const saveScope = (category) => {
    const draft = scopeEdits[category.id];
    if (!draft) return;

    router.patch(route('regulations.categories.update', category.id), {
        label: draft.label,
        sort_order: draft.sort_order,
    }, { preserveScroll: true });
};

const destroyScope = (category) => {
    if (!confirm(`«${category.label}» табыг устгах уу?`)) return;

    router.delete(route('regulations.categories.destroy', category.id), { preserveScroll: true });
};

const showForm = ref(false);
const formState = reactive({});

props.fields.forEach((f) => {
    formState[f.name] = f.type === 'checkbox' ? false : (f.type === 'file' ? null : '');
});

if (props.scopeField && props.activeScope !== 'all') {
    formState[props.scopeField] = props.activeScope;
}

const form = useForm({ ...formState });

const hasFileField = computed(() => props.fields.some((f) => f.type === 'file'));

const previewId = ref(null);

watch(
    () => props.rows,
    (rows) => {
        if (previewId.value && ! rows.some((r) => r.id === previewId.value && r.file_is_pdf)) {
            previewId.value = null;
        }
    },
    { deep: true },
);

const previewRow = computed(() => props.rows.find((r) => r.id === previewId.value) ?? null);

const openPreview = (row) => {
    if (row?.file_url && row.file_is_pdf) {
        previewId.value = row.id;

        return;
    }

    if (row?.file_url) {
        window.open(row.file_url, '_blank', 'noopener');
    }
};

const closePreview = () => {
    previewId.value = null;
};

const onPreviewKey = (event) => {
    if (event.key === 'Escape') {
        closePreview();
    }
};

onMounted(() => {
    document.addEventListener('keydown', onPreviewKey);

    scheduleStickySync();
    // Фонт хожуу ачаалагдвал толгойн өндөр өөрчлөгддөг тул дахин нэг хэмжинэ.
    setTimeout(syncStickyHead, 400);
    window.addEventListener('resize', syncStickyHead);
});

onBeforeUnmount(() => {
    document.removeEventListener('keydown', onPreviewKey);
    window.removeEventListener('resize', syncStickyHead);
    document.body.style.overflow = '';
});

watch(previewId, (id) => {
    document.body.style.overflow = id ? 'hidden' : '';
});

const isFileColumn = (col) => col.type === 'file' || col.key === 'file' || col.key === 'file_label';
const fieldNames = computed(() => props.fields.map((f) => f.name));
const hasField = (name) => fieldNames.value.includes(name);

// Утасны жагсаалтын байгууллага, хүмүүс — хамрах хүрээгээр шүүнэ.
const directoryFor = (field) => {
    const scopeField = field?.scope_field;
    const scope = scopeField ? form[scopeField] : null;

    if (!scope) return props.directory;

    return props.directory.filter((d) => d.category === scope);
};

const orgOptions = (field) => directoryFor(field).map((d) => d.org_name);

const peopleFor = (orgName) => {
    if (!orgName) return props.directory.flatMap((d) => d.people);

    return props.directory.find((d) => d.org_name === orgName)?.people ?? [];
};

// Хамрах хүрээ солигдоход тухайн хүрээнд байхгүй байгууллагыг цэвэрлэнэ.
watch(
    () => (props.scopeField ? form[props.scopeField] : null),
    () => {
        const orgField = props.fields.find((f) => f.type === 'directory_org');
        if (!orgField) return;

        const names = orgOptions(orgField);
        if (form[orgField.name] && !names.includes(form[orgField.name])) {
            form[orgField.name] = '';
            if (hasField('person_name')) form.person_name = '';
        }
    },
);

const personOptions = (field) => peopleFor(field.depends_on ? form[field.depends_on] : null);

// Байгууллага солигдоход өмнөх хүн тухайн байгууллагад байхгүй бол цэвэрлэнэ.
watch(
    () => (hasField('org_name') ? form.org_name : null),
    (org) => {
        if (!hasField('person_name')) return;
        const names = peopleFor(org).map((p) => p.name);
        if (form.person_name && !names.includes(form.person_name)) {
            form.person_name = '';
        }
    },
);

// Огноо ↔ хоногийн харилцан тооцоо (эхлэх/дуусах өдрийг оруулж тооцно).
const dayMs = 24 * 60 * 60 * 1000;
const syncing = ref(false);

const toDate = (value) => {
    if (!value) return null;
    // UTC-ээр тооцно — цагийн бүсээс болж огноо гулсахаас сэргийлнэ.
    const d = new Date(`${value}T00:00:00Z`);

    return Number.isNaN(d.getTime()) ? null : d;
};

const toInput = (date) => date.toISOString().slice(0, 10);

const hasDateFields = computed(() => hasField('start_date') && hasField('end_date') && hasField('days'));

const recalcDays = () => {
    if (!hasDateFields.value || syncing.value) return;
    const start = toDate(form.start_date);
    const end = toDate(form.end_date);
    if (!start || !end || end < start) return;

    syncing.value = true;
    form.days = Math.round((end - start) / dayMs) + 1;
    syncing.value = false;
};

const recalcEndDate = () => {
    if (!hasDateFields.value || syncing.value) return;
    const start = toDate(form.start_date);
    const days = parseInt(form.days, 10);
    if (!start || !days || days < 1) return;

    syncing.value = true;
    form.end_date = toInput(new Date(start.getTime() + (days - 1) * dayMs));
    syncing.value = false;
};

const onFieldInput = (field) => {
    if (!hasDateFields.value) return;
    if (field.name === 'start_date') {
        // Эхлэх огноо солигдоход хоног мэдэгдэж байвал дуусахыг, эсрэг тохиолдолд хоногийг бодно.
        form.days ? recalcEndDate() : recalcDays();

        return;
    }
    if (field.name === 'end_date') recalcDays();
    if (field.name === 'days') recalcEndDate();
};

const activeScopeLabel = computed(
    () => props.scopeTabs.find((t) => t.value === props.activeScope)?.label ?? '',
);

const resetFormDefaults = () => {
    form.reset();
    form.clearErrors();
    if (props.scopeField && props.activeScope !== 'all') {
        form[props.scopeField] = props.activeScope;
    }
};

const openForm = () => {
    resetFormDefaults();
    // Он цагийн хязгаарын хуанлиуд ч хоосорно.
    Object.values(periodParts).forEach((part) => { part.start = ''; part.end = ''; });
    showForm.value = true;
};


/*
 * Мөр дээрээ файл хавсаргах — хоосон мөр нэмдэг бүртгэлд «Шинэ нэмэх»
 * маягт ашиглагддаггүй тул хүснэгтээс шууд оруулна.
 */
const rowFileInput = ref(null);
const uploadingRow = ref(null);
const uploadTargetId = ref(null);

const pickRowFile = (id) => {
    uploadTargetId.value = id;
    rowFileInput.value?.click();
};

const onRowFileChange = (event) => {
    const file = event.target.files?.[0];
    const id = uploadTargetId.value;

    event.target.value = '';

    if (! file || ! id) return;

    uploadingRow.value = id;

    router.post(route('modules.file.upload', { module: props.module, id }), { file }, {
        forceFormData: true,
        preserveScroll: true,
        onFinish: () => { uploadingRow.value = null; },
    });
};

const removeRowFile = (id) => {
    if (! confirm('Хавсаргасан файлыг устгах уу?')) return;

    router.post(route('modules.file.upload', { module: props.module, id }), { remove: true }, {
        preserveScroll: true,
    });
};

/*
 * Хүснэгтийн нүдэн дээр шууд солих — засах горим асаалттай үед л.
 */
const inlineFor = (key) => props.inlineFields[key] ?? null;

const inlineOptions = (key) => Object.entries(inlineFor(key)?.options ?? {});

/** Засах нүдэнд харуулах түүхий утга (орчуулагдсан шошго биш). */
const editValue = (row, key) => row.edit_values?.[key] ?? '';

/*
 * Мөр бүр өөрийн засах товчтой.
 *
 * Товч дарсан мөр нь засагдана — бусад мөр нь уншихад тайван
 * хэвээр үлдэнэ. Толгойн харандаа бүх мөрийг нэгэн зэрэг нээнэ.
 */
const editingRows = ref([]);

const rowEditing = (row) => props.canManage && editingRows.value.includes(row.id);

const toggleRowEdit = (row) => {
    const at = editingRows.value.indexOf(row.id);

    if (at === -1) {
        editingRows.value = [...editingRows.value, row.id];

        return;
    }

    editingRows.value = editingRows.value.filter((id) => id !== row.id);
};

const isInlineCell = (row, key) => rowEditing(row) && !! inlineFor(key);

/*
 * ҮЖ-ийн сонголт — аль мөрийн аль нүдэнд сонгож байгааг цээжилнэ.
 * «form» нь шинэ мөр нэмэх цонхны талбар.
 */
const catalogTarget = ref(null);

const openCatalog = (target) => {
    const url = target.kind === 'case_list'
        ? props.formMeta?.case_list_url
        : props.formMeta?.case_catalog_url;

    if (! url) { return; }

    catalogTarget.value = { ...target, url };
};

const pickCatalog = (entry) => {
    const target = catalogTarget.value;
    catalogTarget.value = null;

    if (! target || ! entry?.value) { return; }

    if (target.form) {
        /*
         * Цонхонд гарчгийг нь уншигдахаар бичнэ. Хадгалахад сервер
         * яг ийм гарчигтай зүйлийг лавлахаас олоод хугацааг нь нөхнө.
         */
        form[target.field] = entry.title;

        return;
    }

    saveInline(target.row, target.key, entry.value);
};

/*
 * Цонхны «Он цагийн хязгаар» — эхлэх, дуусах огноог тусад нь барина.
 * Хоёулангийнх нь утгыг нэг мөр болгож талбарт бичнэ.
 */
const periodParts = reactive({});

const ensurePeriodParts = () => {
    props.fields
        .filter((field) => field.type === 'period_range')
        .forEach((field) => {
            if (! periodParts[field.name]) {
                periodParts[field.name] = { start: '', end: '' };
            }
        });
};

ensurePeriodParts();
watch(() => props.fields, ensurePeriodParts, { deep: true });

const syncPeriod = (name) => {
    const parts = periodParts[name] ?? { start: '', end: '' };
    const start = formatYmdDisplay(parts.start);
    const end = formatYmdDisplay(parts.end);

    form[name] = start && end ? `${start} — ${end}` : (start || end || '');
};

/** Нэгжийн индексийн сонголт: [{ value, label, hint }] */
const indexUnits = computed(() => props.formMeta?.index_units ?? []);

const saveInline = (row, key, value) => {
    const field = inlineFor(key)?.field;

    if (! field) return;

    router.post(
        route('modules.field', { module: props.module, id: row.id }),
        { field, value },
        // preserveState — засах горим, шүүлт зэрэг унтрахаас сэргийлнэ.
        { preserveScroll: true, preserveState: true },
    );
};

/**
 * Хүснэгтийн төгсгөлд хоосон мөр нэмнэ.
 *
 * Тусдаа маягт нээхгүй — мөр шууд үүсээд нүд бүр дээр нь бөглөнө.
 * Дэлгэрэнгүй (удирдамж, үнэмлэх) мэдээллийг харандаагаар нээж бөглөнө.
 */
const addingRow = ref(false);

const addBlankRow = () => {
    if (addingRow.value) return;

    addingRow.value = true;

    router.post(
        props.storeUrl,
        { blank: true, [props.scopeField || 'scope']: props.activeScope },
        {
            preserveScroll: true,
            onSuccess: (page) => {
                clearFilters();

                // Шинэ мөр нь шууд засагдах горимд нээгдэнэ.
                const id = page?.props?.flash?.new_row;

                if (id) {
                    editingRows.value = [...editingRows.value, id];
                }
            },
            onFinish: () => (addingRow.value = false),
        },
    );
};

const closeForm = () => {
    showForm.value = false;
};

const switchScope = (value) => {
    router.get(
        `/modules/${props.module}`,
        value === 'all' ? {} : { scope: value },
        { preserveState: false, preserveScroll: true },
    );
};

/**
 * Excel/Word файлаас бүртгэл оруулах.
 *
 * Эхлээд файлыг уншиж, багануудыг таньж урьдчилан харуулна. «Оруулах»
 * дарсны дараа л хадгална.
 */
const importInput = ref(null);
const importBusy = ref(false);
const importData = ref(null);

const pickImportFile = () => importInput.value?.click();

const onImportFile = async (event) => {
    const file = event.target.files?.[0];
    event.target.value = '';

    if (! file) return;

    importBusy.value = true;

    try {
        const form = new FormData();
        form.append('file', file);

        const { data } = await window.axios.post(
            route('modules.import.preview', { module: props.module }),
            form,
        );

        importData.value = { ...data, file_name: file.name };
    } catch (err) {
        alert(
            err?.response?.data?.errors?.file?.[0]
            || err?.response?.data?.message
            || 'Файлыг уншиж чадсангүй.',
        );
    } finally {
        importBusy.value = false;
    }
};

/** Багана дахин тааруулахад мөрүүд шинэчлэгдэнэ. */
const remapImport = () => {
    if (! importData.value) return;

    const { rows, mapping } = importData.value;
    // Эхний талбар (жишээ нь «Овог нэр», «Гарчиг») хоосон бол мөрийг орхино.
    const primaryField = Object.keys(importData.value.fields)[0];

    importData.value.entries = rows
        .map((row) => {
            const entry = {};

            Object.keys(importData.value.fields).forEach((field) => {
                const index = mapping[field];
                entry[field] = index === null || index === undefined ? null : (row[index] ?? null);
            });

            return entry;
        })
        .filter((entry) => ! primaryField || String(entry[primaryField] ?? '').trim() !== '');
};

const importSample = computed(() => (importData.value?.entries ?? []).slice(0, 8));

const closeImport = () => (importData.value = null);

const confirmImport = () => {
    if (! importData.value || importBusy.value) return;

    importBusy.value = true;

    router.post(route('modules.import.store', { module: props.module }), {
        scope: props.scopeField ? props.activeScope : null,
        entries: importData.value.entries,
    }, {
        preserveScroll: true,
        onSuccess: () => closeImport(),
        onFinish: () => { importBusy.value = false; },
    });
};

const canImport = computed(() => props.canImportFile
    && (! props.scopeField || (props.activeScope && props.activeScope !== 'all')));

const submit = () => {
    form.transform(() => {
        const data = { ...form.data() };
        if (props.scopeField && props.activeScope && props.activeScope !== 'all') {
            data[props.scopeField] = props.activeScope;
        }
        return data;
    }).post(props.storeUrl, {
        preserveScroll: true,
        forceFormData: hasFileField.value,
        onSuccess: () => {
            closeForm();
            resetFormDefaults();
        },
    });
};

// Мөр бүрийн нэмэлт үйлдэл (жишээ нь чөлөөний хуудас хэвлэх).
const actionUrl = (action, id) => action.url.replace('{id}', id);

const destroyRow = (id) => {
    if (!confirm('Устгах уу?')) return;
    router.delete(`/modules/${props.module}/${id}`, { preserveScroll: true });
};
</script>

<template>
    <AuthenticatedLayout :title="title">
        <div ref="pageRef" class="ui-page" :class="{ 'ui-page--fullscreen': isFullscreen }">
            <div
                v-if="flashNote"
                class="rounded-lg border px-4 py-2 text-sm"
                :class="flashNote.tone === 'warn'
                    ? 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100'
                    : 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200'"
            >
                {{ flashNote.text }}
            </div>
            <!-- Толгой самбарын хайлтаас ирсэн бол юу хайснаа харуулна. -->
            <div v-if="jumpTerm" class="ui-jump-chip">
                <span class="truncate">«{{ jumpTerm }}» хайлтаар шүүгдсэн</span>
                <button type="button" class="ui-jump-chip__clear" @click="clearJump">
                    Бүгдийг харах
                </button>
            </div>

            <!-- Таб ба үйлдлүүд нэг мөрөнд -->
            <div class="flex items-center gap-2 rounded-2xl border border-slate-200 bg-white p-1.5 shadow-soft">
                <nav v-if="scopeTabs.length" class="flex min-w-0 flex-1 items-center gap-1.5 overflow-x-auto [-ms-overflow-style:none] [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                <template v-for="(tab, index) in scopeTabs" :key="tab.value">
                    <!-- Бүлгийн нэр — шинэ бүлэг эхлэх бүрд -->
                    <span
                        v-if="tab.group && tab.group !== scopeTabs[index - 1]?.group && (tab.group_label || index > 0)"
                        class="flex shrink-0 items-center gap-1.5 pl-1 text-[11px] font-bold uppercase tracking-wide text-slate-400"
                    >
                        <span v-if="index > 0" class="mr-1 h-5 w-px bg-slate-200" />
                        {{ tab.group_label }}
                    </span>

                    <Link
                        v-if="tab.href"
                        :href="tab.href"
                        class="shrink-0 whitespace-nowrap rounded-xl px-3.5 py-2 text-sm font-semibold text-slate-600 transition hover:bg-slate-50"
                    >
                        {{ tab.label }}
                    </Link>
                    <button
                        v-else
                        type="button"
                        class="shrink-0 whitespace-nowrap rounded-xl px-3.5 py-2 text-sm font-semibold transition"
                        :class="
                            tab.value === activeScope
                                ? 'bg-brand-navy-600 text-white shadow-md shadow-brand-navy-600/20'
                                : 'text-slate-600 hover:bg-slate-50'
                        "
                        @click="switchScope(tab.value)"
                    >
                        {{ tab.label }}
                        <span class="ml-1 text-xs opacity-70">{{ tab.count }}</span>
                    </button>
                </template>
                <button
                    v-if="canManageScopes"
                    type="button"
                    class="shrink-0 whitespace-nowrap rounded-xl border border-dashed border-brand-navy-300 px-3 py-2 text-sm font-semibold text-brand-navy-600 transition hover:bg-brand-navy-50"
                    @click="showNewScope = !showNewScope"
                >
                    + Таб нэмэх
                </button>
                <button
                    v-if="canManageScopes"
                    type="button"
                    class="shrink-0 whitespace-nowrap rounded-xl px-3 py-2 text-sm font-semibold text-slate-500 transition hover:bg-slate-50"
                    @click="showScopePanel = !showScopePanel"
                >
                    {{ showScopePanel ? 'Таб засах хаах' : 'Таб засах' }}
                </button>
                </nav>
                <span v-if="! scopeTabs.length" class="flex-1" />

                <div class="flex shrink-0 items-center gap-1 border-l border-slate-200 pl-2">
                    <a
                        v-if="externalLink"
                        :href="externalLink.url"
                        target="_blank"
                        rel="noopener"
                        class="ui-icon-btn"
                        :title="externalLink.title || externalLink.label"
                        :aria-label="externalLink.label"
                    >
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M14 4h6v6M20 4l-8 8M18 14v4a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4" />
                        </svg>
                    </a>
                    <button
                        v-if="canImport"
                        type="button"
                        class="ui-icon-btn"
                        :disabled="importBusy"
                        :title="importBusy && ! importData ? 'Уншиж байна…' : 'Excel эсвэл Word файлаас бүртгэл оруулах'"
                        aria-label="Файлаас оруулах"
                        @click="pickImportFile"
                    >
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0L8 8m4-4 4 4M4 18v1a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-1" />
                        </svg>
                    </button>

                    <button
                        v-if="canManage"
                        type="button"
                        class="ui-icon-btn"
                        :disabled="! undoState.can_undo || undoBusy"
                        :title="undoState.can_undo
                            ? `Буцаах: ${undoState.undo_label}`
                            : 'Буцаах үйлдэл алга'"
                        aria-label="Буцаах"
                        @click="stepHistory('undo')"
                    >
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 10H5V6m.6 4.6A7 7 0 1 1 5 14" />
                        </svg>
                    </button>

                    <button
                        v-if="canManage"
                        type="button"
                        class="ui-icon-btn"
                        :disabled="! undoState.can_redo || undoBusy"
                        :title="undoState.can_redo
                            ? `Дахин хийх: ${undoState.redo_label}`
                            : 'Дахин хийх үйлдэл алга'"
                        aria-label="Дахих"
                        @click="stepHistory('redo')"
                    >
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 10h4V6m-4.6 4.6A7 7 0 1 0 19 14" />
                        </svg>
                    </button>

                    <button
                        type="button"
                        class="ui-icon-btn"
                        :title="isFullscreen ? 'Дэлгэцийг жижиг болгох' : 'Дэлгэц дүүрэн харах'"
                        aria-label="Дэлгэц дүүрэн"
                        @click="toggleFullscreen"
                    >
                        <svg v-if="! isFullscreen" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 9V4h5M20 9V4h-5M4 15v5h5m11-5v5h-5" />
                        </svg>
                        <svg v-else class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 4v5H4m11-5v5h5M9 20v-5H4m11 5v-5h5" />
                        </svg>
                    </button>

                    <button
                        v-if="hasAuditLog"
                        type="button"
                        class="ui-icon-btn"
                        title="Түүх — хэн, хэзээ, юуг өөрчилсөн"
                        aria-label="Түүх"
                        @click="openLogs"
                    >
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 7v5l3 2M3.5 12a8.5 8.5 0 1 0 2.2-5.7M3 4v4h4" />
                        </svg>
                    </button>

                    <div v-if="canExportFile" class="relative">
                        <button
                            type="button"
                            class="ui-icon-btn relative"
                            :title="selectedIds.length ? 'Сонгосон мөрийг татах' : 'Энэ табын бүх бүртгэлийг татах'"
                            aria-label="Татах"
                            @click="downloadOpen = ! downloadOpen"
                        >
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v12m0 0-4-4m4 4 4-4M4 18v1a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-1" />
                            </svg>
                            <span
                                v-if="selectedIds.length"
                                class="absolute -right-1 -top-1 inline-flex h-4 min-w-[1rem] items-center justify-center rounded-full bg-brand-navy-600 px-1 text-[10px] font-bold text-white"
                            >
                                {{ selectedIds.length }}
                            </span>
                        </button>
                        <!-- Гадна дарахад цэс хаагдана. -->
                        <div v-if="downloadOpen" class="fixed inset-0 z-40" @click="downloadOpen = false" />
                        <div
                            v-if="downloadOpen"
                            class="absolute right-0 z-50 mt-1 w-44 overflow-hidden rounded-xl border border-slate-200 bg-white py-1 shadow-lg"
                        >
                            <p class="px-3 py-1.5 text-[11px] text-slate-400">
                                {{ selectedIds.length ? `${selectedIds.length} сонгосон мөр` : 'Бүх бүртгэл' }}
                            </p>
                            <button
                                v-for="option in downloadFormats"
                                :key="option.format"
                                type="button"
                                class="block w-full px-3 py-2 text-left text-sm text-slate-700 hover:bg-slate-50"
                                @click="download(option.format)"
                            >
                                {{ option.label }}
                            </button>
                        </div>
                    </div>

                    <button
                        v-if="canAddBlankRow"
                        type="button"
                        class="ui-icon-btn bg-brand-orange-500 text-white hover:bg-brand-orange-600"
                        :disabled="addingRow"
                        :title="addingRow ? 'Нэмж байна…' : 'Хүснэгтэд мөр нэмээд нүд бүр дээр нь бөглөнө'"
                        aria-label="Нэмэх"
                        @click="addBlankRow"
                    >
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" d="M12 5v14M5 12h14" />
                        </svg>
                    </button>
                    <button
                        v-else-if="canManage"
                        type="button"
                        class="ui-icon-btn bg-brand-orange-500 text-white hover:bg-brand-orange-600"
                        title="Шинэ бүртгэл нэмэх"
                        aria-label="Нэмэх"
                        @click="openForm"
                    >
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" d="M12 5v14M5 12h14" />
                        </svg>
                    </button>
                </div>
            </div>

            <section
                v-if="canManageScopes && showNewScope"
                class="rounded-2xl border border-brand-navy-200 bg-white p-4 shadow-soft sm:p-5"
            >
                <div class="mb-3 flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-semibold text-slate-800">Шинэ таб нэмэх</h3>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Жишээ нь: «Дотоод журам», «Хөдөлмөрийн тухай хууль» гэх мэт ангилал үүсгэнэ.
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg px-2 py-1 text-xs font-medium text-slate-500 hover:bg-slate-100"
                        @click="showNewScope = false"
                    >
                        Хаах
                    </button>
                </div>
                <form class="flex flex-col gap-3 sm:flex-row" @submit.prevent="submitNewScope">
                    <input
                        v-model="newScopeForm.label"
                        type="text"
                        class="ui-input flex-1"
                        placeholder="Табын нэр"
                        required
                    />
                    <button type="submit" class="ui-btn-accent whitespace-nowrap" :disabled="newScopeForm.processing">
                        {{ newScopeForm.processing ? 'Нэмэж байна…' : 'Нэмэх' }}
                    </button>
                </form>
                <p v-if="newScopeForm.errors.label" class="mt-2 text-xs text-red-600">{{ newScopeForm.errors.label }}</p>
            </section>

            <section
                v-if="canManageScopes && showScopePanel"
                class="rounded-2xl border border-slate-200 bg-white p-4 shadow-soft sm:p-5"
            >
                <h3 class="text-sm font-semibold text-slate-800">Табууд засах</h3>
                <p class="mt-0.5 text-xs text-slate-500">Нэр, дарааллыг өөрчилж хадгална. Бүртгэлтэй табыг устгахгүй.</p>
                <div class="mt-4 space-y-3">
                    <div
                        v-for="category in scopeCategories"
                        :key="category.id"
                        v-if="scopeEdits[category.id]"
                        class="grid gap-2 rounded-xl border border-slate-100 bg-slate-50/60 p-3 sm:grid-cols-[1fr_6rem_auto_auto]"
                    >
                        <input
                            v-model="scopeEdits[category.id].label"
                            type="text"
                            class="ui-input"
                            placeholder="Табын нэр"
                        />
                        <input
                            v-model.number="scopeEdits[category.id].sort_order"
                            type="number"
                            min="0"
                            max="9999"
                            class="ui-input"
                            placeholder="Дараалал"
                        />
                        <button type="button" class="ui-btn-primary !py-2 text-xs" @click="saveScope(category)">
                            Хадгалах
                        </button>
                        <button
                            type="button"
                            class="ui-btn-danger !py-2 text-xs"
                            :disabled="category.count > 0"
                            :title="category.count > 0 ? `${category.count} бүртгэлтэй` : 'Устгах'"
                            @click="destroyScope(category)"
                        >
                            Устгах
                        </button>
                    </div>
                </div>
            </section>

            <TableScrollViewport @near-bottom="growRenderLimit">
                <div ref="sheetEl" class="ui-register">
                <!-- Дэлгэцэнд багтана; нарийн дэлгэц дээр л хөндлөн гүйнэ. -->
                <table class="ui-register__table min-w-[56rem]">
                    <colgroup>
                        <col v-if="canExportFile" style="width: 3%" />
                        <col v-if="rowNumberLabel" style="width: 4%" />
                        <col v-for="col in columns" :key="col.key" :style="col.width ? { width: col.width } : {}" />
                        <col v-if="canManage || rowActions.length" style="width: 8%" />
                    </colgroup>
                    <thead>
                        <tr>
                            <th v-if="canExportFile">
                                <input
                                    type="checkbox"
                                    class="h-3.5 w-3.5 rounded border-slate-300 text-brand-navy-600 focus:ring-brand-navy-500"
                                    :checked="allSelected"
                                    title="Бүгдийг сонгох"
                                    @change="toggleAll"
                                />
                            </th>
                            <th v-if="rowNumberLabel">{{ rowNumberLabel }}</th>
                            <th v-for="col in columns" :key="col.key">{{ col.label }}</th>
                            <th v-if="canManage || rowActions.length" />
                        </tr>
                        <!-- Багана тус бүрд хайх мөр -->
                        <tr class="ui-filters">
                            <th v-if="canExportFile" />
                            <th v-if="rowNumberLabel">
                                <button
                                    v-if="hasFilters || isServerFiltered"
                                    type="button"
                                    class="w-full text-[10px] font-semibold text-brand-orange-600 hover:underline"
                                    title="Хайлтыг цэвэрлэх"
                                    @click="clearAllFilters"
                                >
                                    Цэвэрлэх
                                </button>
                                <span v-else class="text-[10px] text-slate-300">Хайх</span>
                            </th>
                            <th v-for="col in columns" :key="col.key">
                                <!-- Сервер дээр шүүгддэг багана — бүх мөрийг хамарна -->
                                <select
                                    v-if="serverFilterKeys.includes(col.key)"
                                    :value="serverFilters[col.key] ?? ''"
                                    class="w-full"
                                    :aria-label="col.label + ' шүүх'"
                                    :title="col.label + '-ээр шүүнэ — бүх мөрийг хамарна'"
                                    @change="setServerFilter(col.key, $event.target.value)"
                                >
                                    <option value="">Бүгд</option>
                                    <option
                                        v-for="(label, value) in (inlineFields[col.key]?.options ?? {})"
                                        :key="value"
                                        :value="value"
                                    >
                                        {{ label }}
                                    </option>
                                    <option :value="SERVER_EMPTY">Бөглөөгүй</option>
                                </select>
                                <input
                                    v-else
                                    v-model="filters[col.key]"
                                    type="search"
                                    :placeholder="col.date ? '2026.09 / −' : EMPTY_FILTER_PLACEHOLDER"
                                    :title="EMPTY_FILTER_HINT"
                                    :aria-label="col.label + ' хайх'"
                                />
                            </th>
                            <th v-if="canManage || rowActions.length" />
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in renderedRows"
                            :key="row.id"
                            :class="[
                                row.file_url ? 'cursor-pointer hover:bg-slate-50' : '',
                                row.id === previewId && row.file_is_pdf ? 'bg-brand-navy-50/60' : '',
                                row.id === jumpRowId ? 'ui-jump-target' : '',
                            ]"
                            @click="openPreview(row)"
                        >
                            <td v-if="canExportFile" class="text-center" @click.stop>
                                <input
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-slate-300 text-brand-navy-600 focus:ring-brand-navy-500"
                                    :checked="isSelected(row.id)"
                                    @change="toggleRow(row.id)"
                                />
                            </td>
                            <td v-if="rowNumberLabel" class="ui-register__cell--no">
                                {{ rowNumber(row) }}
                            </td>
                            <td
                                v-for="col in columns"
                                :key="col.key"
                                :class="[
                                    col.single_line ? 'overflow-hidden whitespace-nowrap' : '',
                                    col.align === 'left' ? 'text-left' : '',
                                ]"
                            >
                                <!-- Эх сурвалжийн холбоос — зөвхөн icon. -->
                                <template v-if="col.type === 'link' && ! (rowEditing(row) && col.edit)">
                                    <a
                                        v-if="row[col.key]"
                                        :href="row[col.key]"
                                        target="_blank"
                                        rel="noopener"
                                        class="ui-icon-btn mx-auto text-brand-navy-700"
                                        :title="row[col.key]"
                                        @click.stop
                                    >
                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M14 4h6v6M20 4l-8 8M18 14v4a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4" />
                                        </svg>
                                    </a>
                                    <span v-else class="text-slate-300">—</span>
                                </template>
                                <template v-else-if="isFileColumn(col)">
                                    <button
                                        v-if="row.file_url && row.file_is_pdf"
                                        type="button"
                                        :class="col.icon_only
                                            ? 'ui-icon-btn mx-auto text-brand-navy-700'
                                            : 'inline-flex max-w-xs items-center gap-1.5 text-left text-sm font-medium text-brand-navy-700 hover:underline'"
                                        :title="row.file_name || 'Файлыг харах'"
                                        @click.stop="openPreview(row)"
                                    >
                                        <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M7 3h6l5 5v13a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z" />
                                            <path stroke-linecap="round" d="M13 3v5h5" />
                                        </svg>
                                        <span v-if="! col.icon_only" class="ui-clamp-2">{{ row.file_name || row[col.key] }}</span>
                                    </button>
                                    <a
                                        v-else-if="row.file_url"
                                        :href="row.file_url"
                                        target="_blank"
                                        rel="noopener"
                                        :class="col.icon_only
                                            ? 'ui-icon-btn mx-auto text-brand-navy-700'
                                            : 'inline-flex max-w-xs items-center gap-1.5 text-sm font-medium text-brand-navy-700 hover:underline'"
                                        :title="row.file_name || 'Файлыг татах'"
                                        @click.stop
                                    >
                                        <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2M8 12l4 4 4-4M12 4v12" />
                                        </svg>
                                        <span v-if="! col.icon_only" class="ui-clamp-2">{{ row.file_name || row[col.key] }}</span>
                                    </a>
                                    <span v-else-if="! (col.upload && rowEditing(row))" class="text-slate-400">—</span>

                                    <!-- Засах горимд мөр дээрээ файл хавсаргана. -->
                                    <span v-if="col.upload && rowEditing(row)" class="mt-1 flex items-center gap-1">
                                        <button
                                            type="button"
                                            class="ui-icon-btn"
                                            :disabled="uploadingRow === row.id"
                                            :title="row.file_url ? 'Файлыг солих' : 'Файл хавсаргах'"
                                            :aria-label="row.file_url ? 'Файлыг солих' : 'Файл хавсаргах'"
                                            @click.stop="pickRowFile(row.id)"
                                        >
                                            <svg
                                                v-if="uploadingRow === row.id"
                                                class="h-4 w-4 animate-spin"
                                                fill="none"
                                                stroke="currentColor"
                                                stroke-width="2"
                                                viewBox="0 0 24 24"
                                            >
                                                <path d="M12 3a9 9 0 1 0 9 9" stroke-linecap="round" />
                                            </svg>
                                            <!-- Цаасны хавчаар — файл хавсаргах. -->
                                            <svg v-else class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                <path
                                                    stroke-linecap="round"
                                                    stroke-linejoin="round"
                                                    d="M21 12.5 12.5 21a5 5 0 0 1-7-7l8-8a3.5 3.5 0 1 1 5 5l-8 8a2 2 0 0 1-3-3l7.5-7.5"
                                                />
                                            </svg>
                                        </button>
                                        <button
                                            v-if="row.file_url"
                                            type="button"
                                            class="ui-icon-btn ui-icon-btn--danger"
                                            title="Хавсралтыг устгах"
                                            aria-label="Хавсралтыг устгах"
                                            @click.stop="removeRowFile(row.id)"
                                        >
                                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                <path d="M6 7h12M9 7V5h6v2m-7 0 1 12h6l1-12" stroke-linecap="round" stroke-linejoin="round" />
                                            </svg>
                                        </button>
                                    </span>
                                </template>
                                <template v-else-if="isInlineCell(row, col.key)">
                                    <select
                                        v-if="inlineFor(col.key).type === 'select'"
                                        class="ui-input !py-1 !text-xs"
                                        :value="editValue(row, col.key)"
                                        @click.stop
                                        @change="saveInline(row, col.key, $event.target.value)"
                                    >
                                        <option value="">— сонгох —</option>
                                        <option v-for="[value, label] in inlineOptions(col.key)" :key="value" :value="value">
                                            {{ label }}
                                        </option>
                                    </select>
                                    <PeriodRangeCell
                                        v-else-if="inlineFor(col.key).period_range"
                                        :model-value="editValue(row, col.key)"
                                        empty-label="—"
                                        @commit="(v) => saveInline(row, col.key, v)"
                                    />
                                    <SheetCell
                                        v-else-if="inlineFor(col.key).index_unit"
                                        :model-value="editValue(row, col.key)"
                                        :options="indexUnits"
                                        :simple="true"
                                        :creatable="true"
                                        align="center"
                                        placeholder="Нэгж сонгох эсвэл бичих"
                                        empty-label="—"
                                        @commit="(v) => saveInline(row, col.key, v)"
                                    />
                                    <span
                                        v-else-if="inlineFor(col.key).catalog || inlineFor(col.key).case_list"
                                        class="flex items-start gap-1"
                                    >
                                        <SheetCell
                                            class="min-w-0 flex-1"
                                            :model-value="editValue(row, col.key)"
                                            :multiline="true"
                                            align="left"
                                            empty-label="—"
                                            @commit="(v) => saveInline(row, col.key, v)"
                                        />
                                        <button
                                            type="button"
                                            class="ui-icon-btn shrink-0"
                                            :title="inlineFor(col.key).case_list
                                                ? 'Хөтлөх хэргийн нэрийн жагсаалтаас сонгох'
                                                : 'Үлгэрчилсэн жагсаалтаас сонгох'"
                                            @click.stop="openCatalog({
                                                row,
                                                key: col.key,
                                                kind: inlineFor(col.key).case_list ? 'case_list' : 'catalog',
                                            })"
                                        >
                                            <span class="text-[10px] font-bold">
                                                {{ inlineFor(col.key).case_list ? 'ХХНЖ' : 'ҮЖ' }}
                                            </span>
                                        </button>
                                    </span>
                                    <SheetCell
                                        v-else
                                        :model-value="editValue(row, col.key)"
                                        :type="inlineFor(col.key).type === 'date' ? 'date'
                                            : (inlineFor(col.key).type === 'number' ? 'number' : 'text')"
                                        :options="inlineFor(col.key).people ? (formMeta.people ?? null) : null"
                                        :align="col.align === 'left' ? 'left' : 'center'"
                                        :placeholder="inlineFor(col.key).people ? 'Нэр сонгох…' : ''"
                                        empty-label="—"
                                        @commit="(v) => saveInline(row, col.key, v)"
                                    />
                                </template>
                                <span
                                    v-else
                                    :class="col.single_line ? 'ui-clamp-1' : 'ui-clamp-2'"
                                    :title="row[col.key] != null && row[col.key] !== '' ? String(row[col.key]) : ''"
                                >{{ row[col.key] != null && row[col.key] !== '' ? row[col.key] : '—' }}</span>
                            </td>
                            <td v-if="canManage || rowActions.length" class="whitespace-nowrap text-right" @click.stop>
                                <div class="flex items-center justify-end gap-1">
                                    <a
                                        v-for="action in rowActions"
                                        :key="action.label"
                                        :href="actionUrl(action, row.id)"
                                        :target="action.target || '_self'"
                                        class="ui-icon-btn"
                                        :title="action.label"
                                        :aria-label="action.label"
                                    >
                                        <!-- Хэвлэх -->
                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M7 8V4h10v4M7 18H5a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-2M7 15h10v5H7z" />
                                        </svg>
                                    </a>
                                    <button
                                        v-if="canManage"
                                        type="button"
                                        class="ui-icon-btn"
                                        :class="rowEditing(row) ? 'bg-brand-navy-600 text-white' : ''"
                                        :title="rowEditing(row) ? 'Энэ мөрийн засварыг хаах' : 'Энэ мөрийг засах'"
                                        :aria-label="rowEditing(row) ? 'Засварыг хаах' : 'Засах'"
                                        @click="toggleRowEdit(row)"
                                    >
                                        <svg v-if="rowEditing(row)" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path d="m5 13 4 4L19 7" stroke-linecap="round" stroke-linejoin="round" />
                                        </svg>
                                        <svg v-else class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 20h4l10-10a2.1 2.1 0 1 0-3-3L5 17v3z" />
                                        </svg>
                                    </button>
                                    <template v-if="rowEditing(row)">
                                        <button
                                            type="button"
                                            class="ui-icon-btn ui-icon-btn--danger"
                                            title="Устгах"
                                            aria-label="Устгах"
                                            @click="destroyRow(row.id)"
                                        >
                                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2m-9 0 1 12a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1l1-12M10 11v6M14 11v6" />
                                            </svg>
                                        </button>
                                    </template>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!visibleRows.length">
                            <td :colspan="sheetColumnCount" class="ui-register__empty">
                                <template v-if="hasFilters">Хайлтад тохирох бүртгэл олдсонгүй.</template>
                                <template v-else>
                                    {{ activeScopeLabel && activeScope !== 'all' ? activeScopeLabel + ' — бүртгэл алга.' : 'Одоогоор бүртгэл алга.' }}
                                </template>
                            </td>
                        </tr>
                        <tr v-else-if="hasMoreRows">
                            <td :colspan="sheetColumnCount" class="ui-register__empty">
                                <button type="button" class="text-brand-navy-600 hover:underline" @click="growRenderLimit">
                                    Үлдсэн {{ visibleRows.length - renderedRows.length }} мөрийг харах
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                </div>
            </TableScrollViewport>

            <p v-if="rows.length" class="text-xs text-slate-500">
                <template v-if="jumpTerm">
                    «{{ jumpTerm }}» хайлтад {{ visibleRows.length }} мөр тохирлоо ({{ rows.length }} мөрөөс).
                </template>
                <template v-else-if="hasFilters">
                    Хайлтад {{ visibleRows.length }} мөр тохирлоо ({{ rows.length }} мөрөөс).
                </template>
                <template v-else>Нийт {{ rows.length }} мөр.</template>
            </p>

            <Teleport to="body">
                <!-- PDF нь дэлгэцийн голд, жижиг цонхоор нээгдэнэ. -->
                <div
                    v-if="previewRow?.file_is_pdf && previewRow.file_url"
                    class="fixed inset-0 z-[80] flex items-center justify-center bg-slate-900/50 p-4"
                    role="dialog"
                    aria-modal="true"
                    @click.self="closePreview"
                >
                    <div class="flex h-[85vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
                    <div class="flex shrink-0 flex-wrap items-center gap-2 border-b border-slate-200 bg-white px-3 py-2.5 sm:px-4">
                        <div class="min-w-0 flex-1">
                            <h3 class="truncate text-sm font-semibold text-brand-navy-900">
                                {{ previewRow.title || previewRow.file_name }}
                            </h3>
                            <p class="truncate text-xs text-slate-500">{{ previewRow.file_name }}</p>
                        </div>
                        <a
                            :href="previewRow.file_url"
                            target="_blank"
                            rel="noopener"
                            class="ui-btn-ghost !py-1.5 text-xs"
                        >
                            Шинэ цонхонд нээх
                        </a>
                        <button
                            type="button"
                            class="ui-btn-primary !py-1.5 text-xs"
                            @click="closePreview"
                        >
                            Хаах
                        </button>
                    </div>
                    <iframe
                        :src="previewRow.file_url + '#view=FitH'"
                        class="min-h-0 w-full flex-1 bg-slate-200"
                        :title="previewRow.file_name || 'PDF'"
                    />
                    </div>
                </div>
            </Teleport>
        </div>

        <input
            ref="importInput"
            type="file"
            accept=".xlsx,.xlsm,.docx,.docm,.pdf"
            class="hidden"
            @change="onImportFile"
        />

        <!-- Мөрд хавсаргах файл. -->
        <input
            ref="rowFileInput"
            type="file"
            accept=".pdf,.doc,.docx"
            class="hidden"
            @change="onRowFileChange"
        />

        <Modal :show="!! importData" max-width="7xl" @close="closeImport">
            <div v-if="importData" class="p-5">
                <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="text-base font-semibold text-brand-navy-900">Файлаас оруулах</h3>
                        <p class="mt-0.5 text-sm text-slate-500">
                            <b>{{ importData.file_name }}</b> — {{ importData.total }} мөр олдлоо.
                            «{{ activeScopeLabel }}» хэсэгт орно. Багана зөв тааарсан эсэхийг шалгана уу.
                        </p>
                    </div>
                    <button type="button" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100" @click="closeImport">✕</button>
                </div>

                <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div v-for="(label, field) in importData.fields" :key="'map-' + field">
                        <label class="ui-label">{{ label }}</label>
                        <select
                            v-model="importData.mapping[field]"
                            class="ui-input !py-1.5 text-sm"
                            @change="remapImport"
                        >
                            <option :value="null">— оруулахгүй —</option>
                            <option
                                v-for="(header, index) in importData.headers"
                                :key="'h-' + field + '-' + index"
                                :value="index"
                            >
                                {{ index + 1 }}. {{ header || '(нэргүй багана)' }}
                            </option>
                        </select>
                    </div>
                </div>

                <div class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full min-w-[900px] text-left text-xs">
                        <thead class="bg-slate-50 text-slate-500">
                            <tr>
                                <th v-for="(label, field) in importData.fields" :key="'ph-' + field" class="px-2 py-1.5 font-semibold">
                                    {{ label }}
                                </th>
                                <th class="px-2 py-1.5 font-semibold">Дуусах</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(entry, i) in importSample" :key="'pr-' + i" class="border-t border-slate-100">
                                <td v-for="(label, field) in importData.fields" :key="'pc-' + field + i" class="px-2 py-1.5 text-slate-700">
                                    {{ entry[field] ?? '' }}
                                </td>
                                <td class="px-2 py-1.5 text-slate-500">{{ entry.end_date ?? '' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <p class="mt-2 text-xs text-slate-500">
                    Эхний {{ importSample.length }} мөрийг үзүүлэв. Огноог «5.21» гэх мэт сар.өдөр
                    хэлбэрээр таньж, хоногоор нь дуусах огноог бодно. Ижил хүн, ижил огноо, ижил
                    газартай мөр аль хэдийн байвал алгасна.
                </p>

                <div class="mt-5 flex justify-end gap-2 border-t border-slate-100 pt-4">
                    <button type="button" class="ui-btn-ghost" @click="closeImport">Болих</button>
                    <button
                        type="button"
                        class="ui-btn-primary"
                        :disabled="importBusy || ! importData.total"
                        @click="confirmImport"
                    >
                        {{ importBusy ? 'Оруулж байна…' : `Оруулах (${importData.total})` }}
                    </button>
                </div>
            </div>
        </Modal>

        <!-- Өөрчлөлтийн түүх -->
        <Modal :show="showLogs" max-width="4xl" @close="showLogs = false">
            <div class="p-5">
                <div class="mb-4 flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-base font-semibold text-brand-navy-900">Өөрчлөлтийн түүх</h3>
                        <p class="mt-0.5 text-sm text-slate-500">
                            {{ activeScopeLabel && activeScope !== 'all' ? activeScopeLabel : title }}
                            — сүүлийн 200 бичлэг.
                        </p>
                    </div>
                    <button type="button" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100" @click="showLogs = false">✕</button>
                </div>

                <p v-if="logsBusy" class="py-8 text-center text-sm text-slate-400">Уншиж байна…</p>
                <p v-else-if="! logRows.length" class="py-8 text-center text-sm text-slate-400">
                    Одоогоор бичлэг алга. Энэ түүх нь шинэчлэлт хийгдсэнээс хойших өөрчлөлтийг харуулна.
                </p>
                <div v-else class="max-h-[65vh] overflow-y-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="sticky top-0 bg-slate-50 text-slate-500">
                            <tr>
                                <th class="px-2 py-1.5 font-semibold">Огноо</th>
                                <th class="px-2 py-1.5 font-semibold">Үйлдэл</th>
                                <th class="px-2 py-1.5 font-semibold">Мөр</th>
                                <th class="px-2 py-1.5 font-semibold">Юу өөрчлөгдсөн</th>
                                <th class="px-2 py-1.5 font-semibold">Хэн</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in logRows" :key="item.id" class="border-t border-slate-100 align-top">
                                <td class="whitespace-nowrap px-2 py-1.5 tabular-nums text-slate-500">{{ item.at }}</td>
                                <td class="px-2 py-1.5">
                                    <span class="rounded-full px-2 py-0.5 font-semibold" :class="logTone(item.action)">
                                        {{ item.action_label }}
                                    </span>
                                </td>
                                <td class="px-2 py-1.5 text-slate-700">{{ item.label || '—' }}</td>
                                <td class="px-2 py-1.5 text-slate-600">
                                    <span v-if="item.summary">{{ item.summary }}</span>
                                    <ul v-else-if="changeList(item.changes).length" class="space-y-0.5">
                                        <li v-for="[field, change] in changeList(item.changes)" :key="field">
                                            <span class="font-medium text-slate-700">{{ field }}:</span>
                                            <span class="text-slate-400 line-through">{{ change.from || '—' }}</span>
                                            →
                                            <span class="text-brand-navy-700">{{ change.to || '—' }}</span>
                                        </li>
                                    </ul>
                                    <span v-else class="text-slate-400">—</span>
                                </td>
                                <td class="whitespace-nowrap px-2 py-1.5 text-slate-700">{{ item.user }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </Modal>

        <Modal :show="showForm && canManage" :max-width="isSheetForm ? '7xl' : '2xl'" @close="closeForm">
            <form :class="isSheetForm ? 'p-4 sm:p-6' : 'p-6'" @submit.prevent="submit">
                <div class="mb-5 flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-base font-semibold text-brand-navy-900">
                            {{ isSheetForm ? 'Томилолтын удирдамж' : 'Шинэ бүртгэл' }}
                        </h3>
                        <p class="mt-0.5 text-sm text-slate-500">
                            <template v-if="isSheetForm">
                                {{ activeScopeLabel && activeScope !== 'all' ? activeScopeLabel + ' батална' : 'Батлах албан тушаалтныг табаас сонгоно' }}
                                — хэвлэгдэх маягтын дагуу бөглөнө үү.
                            </template>
                            <template v-else>
                                {{ activeScopeLabel && activeScope !== 'all' ? activeScopeLabel : title }} — мэдээллээ оруулна уу.
                            </template>
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                        aria-label="Хаах"
                        @click="closeForm"
                    >
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path d="M6 6l12 12M18 6L6 18" stroke-linecap="round" />
                        </svg>
                    </button>
                </div>

                <div class="max-h-[70vh] overflow-y-auto pr-1">
                <AssignmentSheetForm v-if="isSheetForm" :form="form" :meta="formMeta" />

                <div v-else class="grid gap-4 md:grid-cols-2">
                    <div
                        v-for="field in fields"
                        :key="field.name"
                        :class="field.type === 'textarea' || field.type === 'file' ? 'md:col-span-2' : ''"
                    >
                        <label v-if="field.type !== 'checkbox'" class="ui-label">{{ field.label }}</label>
                        <select
                            v-if="field.type === 'select'"
                            v-model="form[field.name]"
                            class="ui-input"
                            :required="field.required"
                        >
                            <option value="">—</option>
                            <option
                                v-for="(label, value) in field.options"
                                :key="value"
                                :value="value"
                            >
                                {{ label }}
                            </option>
                        </select>
                        <select
                            v-else-if="field.type === 'directory_org' && orgOptions(field).length"
                            v-model="form[field.name]"
                            class="ui-input"
                            :required="field.required"
                        >
                            <option value="">—</option>
                            <option v-for="name in orgOptions(field)" :key="name" :value="name">{{ name }}</option>
                        </select>
                        <select
                            v-else-if="field.type === 'directory_person' && personOptions(field).length"
                            v-model="form[field.name]"
                            class="ui-input"
                            :required="field.required"
                        >
                            <option value="">—</option>
                            <option
                                v-for="person in personOptions(field)"
                                :key="person.name + (person.position || '')"
                                :value="person.name"
                            >
                                {{ person.name }}{{ person.position ? ' — ' + person.position : '' }}
                            </option>
                        </select>
                        <input
                            v-else-if="field.type === 'directory_org' || field.type === 'directory_person'"
                            v-model="form[field.name]"
                            type="text"
                            class="ui-input"
                            :required="field.required"
                            :placeholder="directory.length
                                ? 'Энэ хамрах хүрээнд бүртгэлгүй — гараар бичнэ'
                                : 'Утасны жагсаалт хоосон байна'"
                        />
                        <div
                            v-else-if="field.type === 'archive_case_catalog' || field.type === 'archive_case_list'"
                            class="flex items-start gap-2"
                        >
                            <textarea
                                v-model="form[field.name]"
                                rows="2"
                                class="ui-input"
                            />
                            <button
                                type="button"
                                class="ui-btn-ghost shrink-0 whitespace-nowrap"
                                @click="openCatalog({
                                    form: true,
                                    field: field.name,
                                    kind: field.type === 'archive_case_list' ? 'case_list' : 'catalog',
                                })"
                            >
                                {{ field.type === 'archive_case_list' ? 'ХХНЖ-ээс сонгох' : 'ҮЖ-ээс сонгох' }}
                            </button>
                        </div>
                        <select
                            v-else-if="field.type === 'archive_index_unit'"
                            v-model="form[field.name]"
                            class="ui-input"
                        >
                            <option value="">— нэгж сонгох —</option>
                            <option v-for="unit in indexUnits" :key="unit.value" :value="unit.value">
                                {{ unit.value }} — {{ unit.hint }}
                            </option>
                        </select>
                        <div v-else-if="field.type === 'period_range'" class="flex flex-wrap items-center gap-2">
                            <YmdDateInput v-model="periodParts[field.name].start" @commit="() => syncPeriod(field.name)" />
                            <span class="text-sm font-semibold text-slate-400">—</span>
                            <YmdDateInput v-model="periodParts[field.name].end" @commit="() => syncPeriod(field.name)" />
                        </div>
                        <textarea
                            v-else-if="field.type === 'textarea'"
                            v-model="form[field.name]"
                            rows="3"
                            class="ui-input"
                        />
                        <div v-else-if="field.type === 'file'">
                            <input
                                type="file"
                                class="ui-input file:mr-3 file:rounded-lg file:border-0 file:bg-brand-navy-50 file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-brand-navy-800"
                                :required="field.required"
                                :accept="field.accept || '.pdf,.doc,.docx'"
                                @change="form[field.name] = $event.target.files?.[0] || null"
                            />
                            <p class="mt-1 text-xs text-slate-500">
                                Word (.doc, .docx) эсвэл PDF. PDF шууд хуудсан дээр харагдана. Хэмжээ 20MB хүртэл.
                            </p>
                        </div>
                        <label
                            v-else-if="field.type === 'checkbox'"
                            class="flex items-center gap-2 text-sm font-medium text-slate-700"
                        >
                            <input
                                v-model="form[field.name]"
                                type="checkbox"
                                class="rounded border-slate-300 text-brand-navy-600 focus:ring-brand-navy-600"
                            />
                            {{ field.label }}
                        </label>
                        <YmdDateInput
                            v-else-if="field.type === 'date'"
                            v-model="form[field.name]"
                            @update:model-value="onFieldInput(field)"
                            @commit="onFieldInput(field)"
                        />
                        <input
                            v-else
                            v-model="form[field.name]"
                            :type="field.type === 'number' ? 'number' : field.type === 'datetime' ? 'datetime-local' : field.type"
                            class="ui-input"
                            :required="field.required"
                            :min="field.type === 'number' && field.name === 'days' ? 1 : undefined"
                            @change="onFieldInput(field)"
                        />
                        <p
                            v-if="hasDateFields && field.name === 'days'"
                            class="mt-1 text-xs text-slate-500"
                        >
                            Эхлэх, дуусах огноог оруулбал хоног автоматаар бодогдоно. Хоногийг өөрчилвөл дуусах огноо шинэчлэгдэнэ.
                        </p>
                        <InputError :message="form.errors[field.name]" class="mt-1" />
                    </div>
                </div>
                </div>

                <div class="mt-6 flex justify-end gap-2 border-t border-slate-100 pt-4">
                    <button type="button" class="ui-btn-ghost" @click="closeForm">Болих</button>
                    <button type="submit" class="ui-btn-primary" :disabled="form.processing">
                        {{ form.processing ? 'Хадгалж байна…' : 'Хадгалах' }}
                    </button>
                </div>
            </form>
        </Modal>
        <CaseCatalogPicker
        :show="!! catalogTarget"
        :url="catalogTarget?.url ?? ''"
        :filterable="catalogTarget?.kind === 'case_list'"
        :heading="catalogTarget?.kind === 'case_list'
            ? 'Хөтлөх хэргийн нэрийн жагсаалтаас сонгох'
            : 'Үлгэрчилсэн жагсаалтаас сонгох'"
        :hint="catalogTarget?.kind === 'case_list'
            ? 'Сонгосон хэргийн гарчиг, хадгалах хугацаа нь хамт бичигдэнэ.'
            : 'Сонгоход хадгалах хугацаа нь өөрөө бичигдэнэ.'"
        :search-label="catalogTarget?.kind === 'case_list'
            ? 'Гарчиг, хэргийн индексээр хайх…'
            : 'Гарчиг, зүйлийн дугаараар хайх…'"
        @close="catalogTarget = null"
        @pick="pickCatalog"
    />
</AuthenticatedLayout>
</template>
