<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Dropdown from '@/Components/Dropdown.vue';
import Modal from '@/Components/Modal.vue';
import TableScrollViewport from '@/Components/TableScrollViewport.vue';
import { useStickyTableHead } from '@/composables/useStickyTableHead';

const props = defineProps({
    people: { type: Array, default: () => [] },
    calendar: { type: Array, default: () => [] },
    total: { type: Number, default: 0 },
    tabs: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({ q: '', kind: 'all', scope: 'baiguullaga', from: '', to: '' }) },
    allowed: { type: Array, default: () => [] },
    scopes: { type: Object, default: () => ({}) },
});

/** Толгойг наалдуулна — гурван мөрт гарчгийн өндрийг JS бодитоор хэмжинэ. */
const registerEl = ref(null);
const { schedule: scheduleStickySync } = useStickyTableHead(() => registerEl.value);

const form = reactive({
    q: props.filters.q || '',
    from: props.filters.from || '',
    to: props.filters.to || '',
});

watch(() => props.filters, (next) => {
    form.q = next.q || '';
    form.from = next.from || '';
    form.to = next.to || '';
});

// Хуанлийн багана өөрчлөгдвөл толгойн өндөр, өргөн хоёулаа шинэчлэгдэнэ.
watch(() => [props.calendar.length, props.people.length], () => scheduleStickySync());

const apply = (patch = {}) => {
    router.get(route('time-registry.index'), { ...props.filters, ...form, ...patch }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

/** Сар урагш, хойш — хуанлийг нэг товчоор шилжүүлнэ. */
const shiftMonth = (step) => {
    const base = new Date(`${props.filters.from || new Date().toISOString().slice(0, 10)}T00:00:00`);
    const start = new Date(base.getFullYear(), base.getMonth() + step, 1);
    const end = new Date(base.getFullYear(), base.getMonth() + step + 1, 0);
    const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

    form.from = iso(start);
    form.to = iso(end);
    apply();
};

const clear = () => {
    form.q = '';
    apply({ kind: 'all' });
};

const hasFilters = computed(() => form.q !== '' || props.filters.kind !== 'all');

/** Хүснэгтэн доторх хурдан шүүлт — сервер рүү явахгүй. */
const quick = reactive({ unit: '', position: '', person: '' });

const matches = (value, term) => term === ''
    || String(value ?? '').toLowerCase().includes(term.toLowerCase());

const visiblePeople = computed(() => props.people.filter((row) => matches(row.unit, quick.unit)
    && matches(row.position, quick.position)
    && matches(row.person_name, quick.person)));

/** Төрөл бүрийн өнгө — хуанлийн нүд болон тэмдэглэгээнд. */
const kindClass = {
    annual_leave: 'bg-emerald-100 text-emerald-800',
    assignment: 'bg-brand-navy-100 text-brand-navy-800',
    leave: 'bg-brand-orange-100 text-brand-navy-900',
};

const kindLabels = {
    annual_leave: 'Ээлжийн амралт',
    assignment: 'Томилолт',
    leave: 'Чөлөө',
};

const dash = (value) => (value === null || value === '' ? '—' : value);

/** Мөр сонгох — сонгосон бол зөвхөн тэднийх татагдана. */
const selected = ref([]);

const isSelected = (key) => selected.value.includes(key);

const toggleRow = (key) => {
    selected.value = isSelected(key)
        ? selected.value.filter((item) => item !== key)
        : [...selected.value, key];
};

const allSelected = computed(
    () => visiblePeople.value.length > 0 && visiblePeople.value.every((row) => isSelected(row.key)),
);

const toggleAll = () => {
    selected.value = allSelected.value ? [] : visiblePeople.value.map((row) => row.key);
};

/** Татах — зөвхөн харах эрхтэй төрлүүд сонголтод гарна. */
const downloadKinds = computed(() => [
    { kind: 'all', label: 'Бүгд' },
    ...props.allowed.map((kind) => ({ kind, label: kindLabels[kind] })),
]);

/** Татахад юу хамрагдахыг цэсний толгойд бичнэ. */
const scopeLabel = computed(() => props.scopes[props.filters.scope] || 'Бүх байгууллага');

/** Татах хугацаа — хуудсынхаас тусдаа, жилээр ч сонгож болно. */
const period = reactive({ from: props.filters.from || '', to: props.filters.to || '' });

watch(() => props.filters, (next) => {
    period.from = next.from || '';
    period.to = next.to || '';
});

const useYear = () => {
    const year = Number((period.from || props.filters.from || '').slice(0, 4))
        || new Date().getFullYear();

    period.from = `${year}-01-01`;
    period.to = `${year}-12-31`;
};

const usePageRange = () => {
    period.from = props.filters.from || '';
    period.to = props.filters.to || '';
};

const download = (kind) => {
    const params = new URLSearchParams({
        kind,
        scope: props.filters.scope || 'baiguullaga',
        from: period.from || props.filters.from || '',
        to: period.to || props.filters.to || '',
        q: props.filters.q || '',
    });

    if (selected.value.length > 0) {
        params.set('people', selected.value.join(','));
    }

    window.location.href = `${route('time-registry.export')}?${params.toString()}`;
};

/** Дэлгэрэнгүй цонх. */
const opened = ref(null);

const openPerson = (person) => {
    opened.value = person;
};

const closePerson = () => {
    opened.value = null;
};

/** Цонхонд өдөр тус бүрийн мөр — бүртгэлээ огноогоор нь эрэмбэлнэ. */
const openedRecords = computed(() => {
    if (!opened.value) {
        return [];
    }

    return [...opened.value.records].sort((a, b) => String(a.start_date ?? '').localeCompare(String(b.start_date ?? '')));
});

const openedTotal = computed(() => {
    if (!opened.value) {
        return 0;
    }

    return Object.values(opened.value.totals).reduce((sum, value) => sum + value, 0);
});
</script>

<template>
    <AuthenticatedLayout title="Цаг ашиглалт">
        <div class="ui-page">
            <div v-if="allowed.length === 0" class="ui-card-pad text-sm text-slate-500">
                Ээлжийн амралт, томилолт, чөлөөний аль нэгийг харах эрх байхгүй байна.
            </div>

            <template v-else>
                <form class="ui-card-pad flex flex-wrap items-center gap-2" @submit.prevent="apply()">
                    <!-- Хугацаа: сар урагш, хойш шилжүүлэх сумтай -->
                    <button type="button" class="ui-icon-btn" title="Өмнөх сар" @click="shiftMonth(-1)">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M15 18l-6-6 6-6" />
                        </svg>
                    </button>
                    <svg class="h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 012 2v14a2 2 0 01-2 2H5a2 2 0 01-2-2V6a2 2 0 012-2z" />
                    </svg>
                    <input v-model="form.from" type="date" class="ui-input w-36 !py-1 text-xs" title="Эхлэх огноо" />
                    <span class="text-slate-400">–</span>
                    <input v-model="form.to" type="date" class="ui-input w-36 !py-1 text-xs" title="Дуусах огноо" />
                    <button type="button" class="ui-icon-btn" title="Дараах сар" @click="shiftMonth(1)">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M9 18l6-6-6-6" />
                        </svg>
                    </button>

                    <!-- Хайлт: Enter дарахад шүүнэ -->
                    <div class="relative">
                        <svg class="pointer-events-none absolute left-2 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M11 19a8 8 0 100-16 8 8 0 000 16zM21 21l-4.3-4.3" />
                        </svg>
                        <input
                            v-model="form.q"
                            type="search"
                            class="ui-input w-48 !py-1 !pl-8 text-xs"
                            placeholder="Нэр, газар, ажил"
                            title="Нэр, очих газар, ажлаар хайна"
                        />
                    </div>
                    <button type="submit" class="ui-icon-btn" title="Хайх">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M11 19a8 8 0 100-16 8 8 0 000 16zM21 21l-4.3-4.3" />
                        </svg>
                    </button>
                    <button v-if="hasFilters" type="button" class="ui-icon-btn" title="Хайлтыг цэвэрлэх" @click="clear">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M6 6l12 12M18 6L6 18" />
                        </svg>
                    </button>

                    <!-- Байгууллагын хүрээ — өгөгдмөл нь АЗДТГ -->
                    <select
                        :value="filters.scope"
                        class="ui-input w-28 !py-1 text-xs"
                        title="Байгууллагын хүрээ"
                        @change="apply({ scope: $event.target.value })"
                    >
                        <option v-for="(label, value) in scopes" :key="value" :value="value">{{ label }}</option>
                        <option value="all">Бүгд</option>
                    </select>

                    <span class="mx-1 h-6 w-px bg-slate-200 dark:bg-slate-700" />

                    <!-- Төрлөөр шүүх -->
                    <button
                        v-for="tab in tabs"
                        :key="tab.value"
                        type="button"
                        class="ui-btn-ghost !py-1 text-xs"
                        :class="filters.kind === tab.value ? 'bg-brand-orange-100 text-brand-navy-900' : ''"
                        @click="apply({ kind: tab.value })"
                    >
                        {{ tab.label }}
                        <span class="ml-1 tabular-nums text-slate-400">{{ tab.count }}</span>
                    </button>

                    <Dropdown align="right" width="72" class="ml-auto">
                        <template #trigger>
                            <button type="button" class="ui-icon-btn" title="Excel татах">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M12 3v12m0 0l-4-4m4 4l4-4M4 17v2a2 2 0 002 2h12a2 2 0 002-2v-2" />
                                </svg>
                            </button>
                        </template>
                        <template #content>
                            <p class="px-4 pt-3 text-[11px] font-semibold uppercase tracking-wide text-slate-400">
                                {{ selected.length > 0 ? `Сонгосон ${selected.length} хүн` : `${scopeLabel} — бүх албан хаагч` }}
                            </p>

                            <!--
                                Татах хугацаа — хуудсынхаас өөр байж болно.
                                Цэс нь дотроо дарахад хаагддаг тул огноо сонгох
                                хэсгийн товшилтыг цааш нь дамжуулахгүй.
                            -->
                            <div
                                class="space-y-1.5 border-b border-slate-200 px-4 pb-3 pt-2 dark:border-slate-700"
                                @click.stop
                            >
                                <div class="flex items-center gap-1">
                                    <input v-model="period.from" type="date" class="ui-input w-full !py-1 text-xs" title="Татах хугацааны эхлэл" />
                                    <span class="text-slate-400">–</span>
                                    <input v-model="period.to" type="date" class="ui-input w-full !py-1 text-xs" title="Татах хугацааны төгсгөл" />
                                </div>
                                <div class="flex gap-1">
                                    <button type="button" class="ui-btn-ghost !py-0.5 text-[11px]" @click="useYear">Бүтэн жил</button>
                                    <button type="button" class="ui-btn-ghost !py-0.5 text-[11px]" @click="usePageRange">Хуудсынхаар</button>
                                </div>
                            </div>
                            <button
                                v-for="item in downloadKinds"
                                :key="item.kind"
                                type="button"
                                class="block w-full px-4 py-2 text-left text-sm text-slate-700 transition hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-700"
                                :class="item.kind === 'all' ? 'border-b border-slate-200 font-semibold dark:border-slate-700' : ''"
                                @click="download(item.kind)"
                            >
                                {{ item.label }}
                            </button>
                        </template>
                    </Dropdown>
                </form>


                <TableScrollViewport max-height="min(72vh, calc(100dvh - 16rem))">
                    <div ref="registerEl" class="ui-register">
                        <table class="ui-register__table">
                            <thead>
                                <tr>
                                    <th rowspan="2" style="width: 2.25rem">
                                        <input
                                            type="checkbox"
                                            class="h-3.5 w-3.5 rounded border-slate-300 text-brand-navy-600 focus:ring-brand-navy-500"
                                            :checked="allSelected"
                                            title="Бүгдийг сонгох"
                                            @change="toggleAll"
                                        />
                                    </th>
                                    <th rowspan="2" style="width: 2.75rem">№</th>
                                    <th rowspan="2" style="width: 9.5rem">Хэлтэс</th>
                                    <th rowspan="2" style="width: 10.5rem">Албан тушаал</th>
                                    <th rowspan="2" style="width: 9rem">Нэр</th>
                                    <th
                                        v-for="day in calendar"
                                        :key="day.date"
                                        class="!px-0"
                                        style="width: 1.65rem"
                                        :class="day.weekend ? 'text-rose-500' : ''"
                                    >
                                        {{ day.label }}
                                    </th>
                                    <th rowspan="2" style="width: 3.5rem">Амралт</th>
                                    <th rowspan="2" style="width: 3.5rem">Томилолт</th>
                                    <th rowspan="2" style="width: 3.5rem">Чөлөө</th>
                                </tr>
                                <tr>
                                    <th
                                        v-for="day in calendar"
                                        :key="day.date"
                                        class="!px-0 !py-0.5 text-[10px] font-normal"
                                        :class="day.weekend ? 'text-rose-500' : 'text-slate-400'"
                                    >
                                        {{ day.weekday }}
                                    </th>
                                </tr>
                                <tr class="ui-filters">
                                    <th />
                                    <th />
                                    <th><input v-model="quick.unit" type="search" placeholder="Хайх" /></th>
                                    <th><input v-model="quick.position" type="search" placeholder="Хайх" /></th>
                                    <th><input v-model="quick.person" type="search" placeholder="Хайх" /></th>
                                    <th :colspan="calendar.length" />
                                    <th />
                                    <th />
                                    <th />
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(person, index) in visiblePeople" :key="person.key">
                                    <td class="text-center">
                                        <input
                                            type="checkbox"
                                            class="h-4 w-4 rounded border-slate-300 text-brand-navy-600 focus:ring-brand-navy-500"
                                            :checked="isSelected(person.key)"
                                            @change="toggleRow(person.key)"
                                        />
                                    </td>
                                    <!-- Дугаарлалт ихээсээ бага руу. -->
                                    <td class="ui-register__cell--no">{{ visiblePeople.length - index }}</td>
                                    <td class="px-1 py-1 text-center text-xs text-slate-600">
                                        <span class="ui-clamp-2">{{ dash(person.unit) }}</span>
                                    </td>
                                    <td class="px-1 py-1 text-center text-xs text-slate-600">
                                        <span class="ui-clamp-2">{{ dash(person.position) }}</span>
                                    </td>
                                    <td class="px-1 py-1 text-center text-xs">
                                        <button
                                            type="button"
                                            class="font-medium text-brand-navy-700 hover:underline"
                                            title="Дэлгэрэнгүйг харах"
                                            @click="openPerson(person)"
                                        >
                                            {{ person.person_name }}
                                        </button>
                                    </td>
                                    <td
                                        v-for="day in calendar"
                                        :key="day.date"
                                        class="!px-0 !py-0.5 text-center"
                                        :class="day.weekend && !person.days[day.date] ? 'bg-slate-50' : ''"
                                    >
                                        <span
                                            v-if="person.days[day.date]"
                                            class="inline-flex h-5 w-full items-center justify-center text-[11px] font-semibold"
                                            :class="kindClass[person.days[day.date].kind]"
                                            :title="`${day.date} — ${person.days[day.date].label}${person.days[day.date].detail ? ' — ' + person.days[day.date].detail : ''}`"
                                        >
                                            {{ person.days[day.date].code }}
                                        </span>
                                    </td>
                                    <td class="px-0.5 py-1 text-center text-xs tabular-nums text-slate-600">{{ person.totals.annual_leave || '' }}</td>
                                    <td class="px-0.5 py-1 text-center text-xs tabular-nums text-slate-600">{{ person.totals.assignment || '' }}</td>
                                    <td class="px-0.5 py-1 text-center text-xs tabular-nums text-slate-600">{{ person.totals.leave || '' }}</td>
                                </tr>
                                <tr v-if="visiblePeople.length === 0">
                                    <td :colspan="calendar.length + 8" class="ui-register__empty">
                                        Энэ хугацаанд бүртгэл алга.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </TableScrollViewport>

                <p class="text-xs text-slate-400">
                    {{ visiblePeople.length }} албан хаагч, нийт {{ total }} бүртгэл.
                </p>
            </template>
        </div>

        <!-- Нэг хүний дэлгэрэнгүй -->
        <Modal :show="opened !== null" max-width="4xl" @close="closePerson">
            <div v-if="opened" class="space-y-4 p-6">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="ui-title">Цаг ашиглалтын мэдээлэл</h2>
                        <p class="ui-subtitle">Хугацаа: {{ filters.from }} — {{ filters.to }}</p>
                    </div>
                    <button type="button" class="ui-icon-btn" title="Хаах" @click="closePerson">✕</button>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <dl class="space-y-1 text-sm">
                        <div class="flex gap-2">
                            <dt class="w-32 shrink-0 text-slate-500">Нэр</dt>
                            <dd class="font-semibold text-slate-800">{{ opened.person_name }}</dd>
                        </div>
                        <div class="flex gap-2">
                            <dt class="w-32 shrink-0 text-slate-500">Албан тушаал</dt>
                            <dd class="font-medium text-slate-700">{{ dash(opened.position) }}</dd>
                        </div>
                        <div class="flex gap-2">
                            <dt class="w-32 shrink-0 text-slate-500">Хэлтэс</dt>
                            <dd class="font-medium text-slate-700">{{ dash(opened.unit) }}</dd>
                        </div>
                    </dl>
                    <dl class="space-y-1 text-sm">
                        <div class="flex gap-2">
                            <dt class="w-40 shrink-0 text-slate-500">Ээлжийн амралт</dt>
                            <dd class="font-semibold tabular-nums text-slate-800">{{ opened.totals.annual_leave }} хоног</dd>
                        </div>
                        <div class="flex gap-2">
                            <dt class="w-40 shrink-0 text-slate-500">Томилолт</dt>
                            <dd class="font-semibold tabular-nums text-slate-800">{{ opened.totals.assignment }} хоног</dd>
                        </div>
                        <div class="flex gap-2">
                            <dt class="w-40 shrink-0 text-slate-500">Чөлөө</dt>
                            <dd class="font-semibold tabular-nums text-slate-800">{{ opened.totals.leave }} хоног</dd>
                        </div>
                        <div class="flex gap-2">
                            <dt class="w-40 shrink-0 text-slate-500">Ажил дээрээ байгаагүй</dt>
                            <dd class="font-semibold tabular-nums text-slate-800">{{ openedTotal }} хоног</dd>
                        </div>
                    </dl>
                </div>

                <div class="ui-table-wrap">
                    <table class="ui-table">
                        <thead>
                            <tr>
                                <th>№</th>
                                <th>Төрөл</th>
                                <th>Эхлэх</th>
                                <th>Дуусах</th>
                                <th>Хоног</th>
                                <th>Хаана, ямар ажлаар</th>
                                <th>Төлөв</th>
                                <th />
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(record, index) in openedRecords" :key="record.id">
                                <td class="text-center tabular-nums">{{ index + 1 }}</td>
                                <td class="text-center">
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="kindClass[record.kind]">
                                        {{ record.kind_label }}
                                    </span>
                                </td>
                                <td class="text-center tabular-nums">{{ dash(record.start_date) }}</td>
                                <td class="text-center tabular-nums">{{ dash(record.end_date) }}</td>
                                <td class="text-center tabular-nums">{{ dash(record.days) }}</td>
                                <td>{{ dash(record.detail) }}</td>
                                <td class="text-center">{{ dash(record.status) }}</td>
                                <td class="text-center">
                                    <Link :href="record.url" class="text-xs text-brand-navy-600 hover:underline">Бүртгэл</Link>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
