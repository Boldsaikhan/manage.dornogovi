<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import TableScrollViewport from '@/Components/TableScrollViewport.vue';

const props = defineProps({
    rows: { type: Array, default: () => [] },
    total: { type: Number, default: 0 },
    tabs: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({ q: '', kind: 'all', from: '', to: '' }) },
    allowed: { type: Array, default: () => [] },
});

/** Серверээс ирсэн шүүлтийг хуулж, өөрчлөхөд нь буцааж илгээнэ. */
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

const clear = () => {
    form.q = '';
    form.from = '';
    form.to = '';
    apply({ kind: 'all' });
};

const hasFilters = computed(
    () => form.q !== '' || form.from !== '' || form.to !== '' || props.filters.kind !== 'all',
);

/** Хүснэгтэн доторх багана тус бүрийн хурдан шүүлт. */
const quick = reactive({ person: '', position: '', org: '', detail: '', status: '' });

const matches = (value, term) => {
    if (term === '') {
        return true;
    }

    return String(value ?? '').toLowerCase().includes(term.toLowerCase());
};

const visibleRows = computed(() => props.rows.filter((row) => matches(row.person_name, quick.person)
    && matches(row.position, quick.position)
    && matches(row.org_name, quick.org)
    && matches(row.detail, quick.detail)
    && matches(row.status, quick.status)));

/** Төрөл бүрийн өнгөн тэмдэг — хүснэгтээс нэг харцаар ялгахад. */
const kindClass = {
    annual_leave: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    assignment: 'bg-brand-navy-50 text-brand-navy-700 ring-brand-navy-200',
    leave: 'bg-brand-orange-100 text-brand-navy-800 ring-brand-orange-300',
};

const dash = (value) => (value === null || value === '' ? '—' : value);

const sheetEl = ref(null);
</script>

<template>
    <AuthenticatedLayout title="Цаг бүртгэл">
        <div class="ui-page">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <p class="max-w-3xl text-sm text-slate-500">
                    Ээлжийн амралт, томилолт, чөлөөний бүртгэлийг нэг дор харна.
                    Энд зөвхөн уншина — засварыг тухайн бүртгэлийн цэсээс хийнэ.
                </p>
            </div>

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
                        <label class="block">
                            <span class="ui-label">Нэр, газар, ажил</span>
                            <input v-model="form.q" type="search" class="ui-input w-64" placeholder="Хайх" />
                        </label>
                        <label class="block">
                            <span class="ui-label">Хугацаа — эхлэл</span>
                            <input v-model="form.from" type="date" class="ui-input w-44" />
                        </label>
                        <label class="block">
                            <span class="ui-label">Хугацаа — төгсгөл</span>
                            <input v-model="form.to" type="date" class="ui-input w-44" />
                        </label>
                        <button type="submit" class="ui-btn-primary">Хайх</button>
                        <button v-if="hasFilters" type="button" class="ui-btn-ghost" @click="clear">Цэвэрлэх</button>
                    </form>
                </div>

                <TableScrollViewport max-height="min(72vh, calc(100dvh - 14rem))">
                    <div ref="sheetEl" class="ui-register">
                        <table class="ui-register__table min-w-[72rem]">
                            <colgroup>
                                <col style="width: 3rem" />
                                <col style="width: 8rem" />
                                <col style="width: 11rem" />
                                <col style="width: 12rem" />
                                <col style="width: 10rem" />
                                <col style="width: 18rem" />
                                <col style="width: 7rem" />
                                <col style="width: 7rem" />
                                <col style="width: 5rem" />
                                <col style="width: 8rem" />
                            </colgroup>
                            <thead>
                                <tr>
                                    <th>Д/д</th>
                                    <th>Төрөл</th>
                                    <th>Овог, нэр</th>
                                    <th>Албан тушаал</th>
                                    <th>Байгууллага</th>
                                    <th>Хаана, ямар ажлаар</th>
                                    <th>Эхлэх</th>
                                    <th>Дуусах</th>
                                    <th>Хоног</th>
                                    <th>Төлөв</th>
                                </tr>
                                <tr class="ui-filters">
                                    <th />
                                    <th />
                                    <th><input v-model="quick.person" type="search" placeholder="Хайх" /></th>
                                    <th><input v-model="quick.position" type="search" placeholder="Хайх" /></th>
                                    <th><input v-model="quick.org" type="search" placeholder="Хайх" /></th>
                                    <th><input v-model="quick.detail" type="search" placeholder="Хайх" /></th>
                                    <th />
                                    <th />
                                    <th />
                                    <th><input v-model="quick.status" type="search" placeholder="Хайх" /></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(row, index) in visibleRows" :key="row.id">
                                    <td class="ui-register__cell--no">{{ index + 1 }}</td>
                                    <td class="px-1.5 py-1.5 text-center">
                                        <Link
                                            :href="row.url"
                                            class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1 ring-inset"
                                            :class="kindClass[row.kind]"
                                            :title="row.kind_label + ' — бүртгэл рүү очих'"
                                        >
                                            {{ row.kind_label }}
                                        </Link>
                                    </td>
                                    <td class="px-1.5 py-1.5 text-center text-xs font-medium text-slate-700">
                                        <span class="ui-clamp-1">{{ dash(row.person_name) }}</span>
                                    </td>
                                    <td class="px-1.5 py-1.5 text-center text-xs text-slate-600">
                                        <span class="ui-clamp-2">{{ dash(row.position) }}</span>
                                    </td>
                                    <td class="px-1.5 py-1.5 text-center text-xs text-slate-600">
                                        <span class="ui-clamp-2">{{ dash(row.org_name) }}</span>
                                    </td>
                                    <td class="px-1.5 py-1.5 text-left text-xs text-slate-600">
                                        <span class="ui-clamp-2">{{ dash(row.detail) }}</span>
                                    </td>
                                    <td class="px-1.5 py-1.5 text-center text-xs tabular-nums text-slate-600">{{ dash(row.start_date) }}</td>
                                    <td class="px-1.5 py-1.5 text-center text-xs tabular-nums text-slate-600">{{ dash(row.end_date) }}</td>
                                    <td class="px-1.5 py-1.5 text-center text-xs tabular-nums text-slate-600">{{ dash(row.days) }}</td>
                                    <td class="px-1.5 py-1.5 text-center text-xs text-slate-600">{{ dash(row.status) }}</td>
                                </tr>
                                <tr v-if="visibleRows.length === 0">
                                    <td colspan="10" class="ui-register__empty">
                                        <template v-if="hasFilters">Хайлтад тохирох бүртгэл олдсонгүй.</template>
                                        <template v-else>Бүртгэл алга.</template>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </TableScrollViewport>

                <p class="text-xs text-slate-400">
                    Нийт {{ total }} бүртгэл. Хүснэгтэд {{ visibleRows.length }} мөр харагдаж байна.
                </p>
            </template>
        </div>
    </AuthenticatedLayout>
</template>
