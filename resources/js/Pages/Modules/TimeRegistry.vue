<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Dropdown from '@/Components/Dropdown.vue';
import Modal from '@/Components/Modal.vue';
import TableScrollViewport from '@/Components/TableScrollViewport.vue';

const props = defineProps({
    people: { type: Array, default: () => [] },
    calendar: { type: Array, default: () => [] },
    total: { type: Number, default: 0 },
    tabs: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({ q: '', kind: 'all', from: '', to: '' }) },
    allowed: { type: Array, default: () => [] },
    codes: { type: Object, default: () => ({}) },
});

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
const quick = reactive({ person: '', position: '', org: '' });

const matches = (value, term) => term === ''
    || String(value ?? '').toLowerCase().includes(term.toLowerCase());

const visiblePeople = computed(() => props.people.filter((row) => matches(row.person_name, quick.person)
    && matches(row.position, quick.position)
    && matches(row.org_name, quick.org)));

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
const downloadKinds = computed(() => props.allowed.map((kind) => ({ kind, label: kindLabels[kind] })));

const download = (kind) => {
    const params = new URLSearchParams({
        kind,
        from: props.filters.from || '',
        to: props.filters.to || '',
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
    <AuthenticatedLayout title="Цаг бүртгэл">
        <div class="ui-page">
            <div v-if="allowed.length === 0" class="ui-card-pad text-sm text-slate-500">
                Ээлжийн амралт, томилолт, чөлөөний аль нэгийг харах эрх байхгүй байна.
            </div>

            <template v-else>
                <div class="ui-card-pad space-y-3">
                    <div class="flex flex-wrap gap-2">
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
                    </div>

                    <form class="flex flex-wrap items-end gap-2" @submit.prevent="apply()">
                        <button type="button" class="ui-icon-btn" title="Өмнөх сар" @click="shiftMonth(-1)">‹</button>
                        <label class="block">
                            <span class="ui-label">Эхлэл</span>
                            <input v-model="form.from" type="date" class="ui-input w-44" />
                        </label>
                        <label class="block">
                            <span class="ui-label">Төгсгөл</span>
                            <input v-model="form.to" type="date" class="ui-input w-44" />
                        </label>
                        <button type="button" class="ui-icon-btn" title="Дараах сар" @click="shiftMonth(1)">›</button>
                        <label class="block">
                            <span class="ui-label">Нэр, газар, ажил</span>
                            <input v-model="form.q" type="search" class="ui-input w-56" placeholder="Хайх" />
                        </label>
                        <button type="submit" class="ui-btn-primary">Хайх</button>
                        <button v-if="hasFilters" type="button" class="ui-btn-ghost" @click="clear">Цэвэрлэх</button>
                    </form>

                    <div class="flex flex-wrap items-center gap-3 text-xs text-slate-500">
                        <span>Тэмдэглэгээ:</span>
                        <span v-for="(code, kind) in codes" :key="kind" class="inline-flex items-center gap-1">
                            <span class="inline-flex h-5 w-5 items-center justify-center rounded text-[11px] font-semibold" :class="kindClass[kind]">{{ code }}</span>
                            {{ kindLabels[kind] }}
                        </span>

                        <Dropdown align="right" width="56" class="ml-auto">
                            <template #trigger>
                                <button type="button" class="ui-icon-btn" title="Excel татах">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M12 3v12m0 0l-4-4m4 4l4-4M4 17v2a2 2 0 002 2h12a2 2 0 002-2v-2" />
                                    </svg>
                                </button>
                            </template>
                            <template #content>
                                <p class="px-4 pt-3 text-[11px] font-semibold uppercase tracking-wide text-slate-400">
                                    {{ selected.length > 0 ? `Сонгосон ${selected.length} хүн` : 'Бүх албан хаагч' }}
                                </p>
                                <button
                                    v-for="item in downloadKinds"
                                    :key="item.kind"
                                    type="button"
                                    class="block w-full px-4 py-2 text-left text-sm text-slate-700 transition hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-700"
                                    @click="download(item.kind)"
                                >
                                    {{ item.label }}
                                </button>
                            </template>
                        </Dropdown>
                    </div>
                </div>

                <TableScrollViewport max-height="min(72vh, calc(100dvh - 16rem))">
                    <div class="ui-register">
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
                                    <th rowspan="2" style="width: 3rem">№</th>
                                    <th rowspan="2" style="width: 11rem">Овог, нэр</th>
                                    <th rowspan="2" style="width: 12rem">Албан тушаал</th>
                                    <th rowspan="2" style="width: 10rem">Байгууллага</th>
                                    <th
                                        v-for="day in calendar"
                                        :key="day.date"
                                        class="!px-0"
                                        style="width: 1.9rem"
                                        :class="day.weekend ? 'text-rose-500' : ''"
                                    >
                                        {{ day.label }}
                                    </th>
                                    <th rowspan="2" style="width: 4.5rem">Амралт</th>
                                    <th rowspan="2" style="width: 4.5rem">Томилолт</th>
                                    <th rowspan="2" style="width: 4.5rem">Чөлөө</th>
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
                                    <th><input v-model="quick.person" type="search" placeholder="Хайх" /></th>
                                    <th><input v-model="quick.position" type="search" placeholder="Хайх" /></th>
                                    <th><input v-model="quick.org" type="search" placeholder="Хайх" /></th>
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
                                    <td class="ui-register__cell--no">{{ index + 1 }}</td>
                                    <td class="px-1.5 py-1.5 text-center text-xs">
                                        <button
                                            type="button"
                                            class="font-medium text-brand-navy-700 hover:underline"
                                            title="Дэлгэрэнгүйг харах"
                                            @click="openPerson(person)"
                                        >
                                            {{ person.person_name }}
                                        </button>
                                    </td>
                                    <td class="px-1.5 py-1.5 text-center text-xs text-slate-600">
                                        <span class="ui-clamp-2">{{ dash(person.position) }}</span>
                                    </td>
                                    <td class="px-1.5 py-1.5 text-center text-xs text-slate-600">
                                        <span class="ui-clamp-2">{{ dash(person.org_name) }}</span>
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
                                    <td class="px-1 py-1.5 text-center text-xs tabular-nums text-slate-600">{{ person.totals.annual_leave || '' }}</td>
                                    <td class="px-1 py-1.5 text-center text-xs tabular-nums text-slate-600">{{ person.totals.assignment || '' }}</td>
                                    <td class="px-1 py-1.5 text-center text-xs tabular-nums text-slate-600">{{ person.totals.leave || '' }}</td>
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
                        <h2 class="ui-title">Цаг бүртгэлийн мэдээлэл</h2>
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
                            <dt class="w-32 shrink-0 text-slate-500">Байгууллага</dt>
                            <dd class="font-medium text-slate-700">{{ dash(opened.org_name) }}</dd>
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
