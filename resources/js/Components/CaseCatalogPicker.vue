<script setup>
import { nextTick, ref, watch } from 'vue';
import Modal from '@/Components/Modal.vue';

/**
 * Үлгэрчилсэн жагсаалтаас (ҮЖ) хэргийн гарчиг сонгох цонх.
 *
 * Лавлах нь 2400 гаруй зүйлтэй тул бүгдийг нь урьдчилж татахгүй —
 * бичсэн үгээр нь сервер дээр хайж, эхний 40-ийг харуулна.
 */
const props = defineProps({
    show: { type: Boolean, default: false },
    url: { type: String, default: '' },
});

const emit = defineEmits(['close', 'pick']);

const term = ref('');
const rows = ref([]);
const total = ref(0);
const loading = ref(false);
const failed = ref(false);
const boxRef = ref(null);

let timer = null;
let latest = 0;

const load = async () => {
    if (! props.url) { return; }

    const mine = ++latest;
    loading.value = true;
    failed.value = false;

    try {
        const res = await fetch(`${props.url}?q=${encodeURIComponent(term.value)}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });

        if (! res.ok) { throw new Error('failed'); }

        const data = await res.json();

        // Хожуу буцаж ирсэн хуучин хариуг хүлээж авахгүй.
        if (mine !== latest) { return; }

        rows.value = data.rows ?? [];
        total.value = data.total ?? 0;
    } catch {
        if (mine === latest) { rows.value = []; total.value = 0; failed.value = true; }
    } finally {
        if (mine === latest) { loading.value = false; }
    }
};

watch(term, () => {
    clearTimeout(timer);
    timer = setTimeout(load, 220);
});

watch(() => props.show, async (open) => {
    if (! open) { return; }
    term.value = '';
    rows.value = [];
    await load();
    await nextTick();
    boxRef.value?.focus();
});

const choose = (row) => {
    emit('pick', row);
    emit('close');
};
</script>

<template>
    <Modal :show="show" max-width="4xl" @close="$emit('close')">
        <div class="ui-card-pad space-y-3">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h3 class="ui-title">Үлгэрчилсэн жагсаалтаас сонгох</h3>
                    <p class="ui-subtitle">Сонгоход хадгалах хугацаа нь өөрөө бичигдэнэ.</p>
                </div>
                <button type="button" class="ui-icon-btn" title="Хаах" @click="$emit('close')">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path d="M6 6l12 12M18 6 6 18" stroke-linecap="round" />
                    </svg>
                </button>
            </div>

            <input
                ref="boxRef"
                v-model="term"
                type="search"
                class="ui-input"
                placeholder="Гарчиг, зүйлийн дугаараар хайх…"
            >

            <p class="text-xs text-slate-500 dark:text-slate-400">
                <template v-if="loading">Хайж байна…</template>
                <template v-else-if="failed">Лавлахыг татаж чадсангүй. Дахин оролдоно уу.</template>
                <template v-else-if="total > rows.length">{{ total }} зүйл олдлоо — эхний {{ rows.length }} нь.</template>
                <template v-else>{{ total }} зүйл.</template>
            </p>

            <div class="max-h-[26rem] overflow-y-auto rounded-xl border border-slate-200 dark:border-slate-700">
                <button
                    v-for="row in rows"
                    :key="row.value"
                    type="button"
                    class="flex w-full items-start gap-3 border-b border-slate-100 px-3 py-2.5 text-left transition last:border-0 hover:bg-brand-navy-50 dark:border-slate-800 dark:hover:bg-slate-800"
                    @click="choose(row)"
                >
                    <span class="mt-0.5 shrink-0 rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-bold text-slate-600 dark:bg-slate-700 dark:text-slate-200">
                        {{ row.code || '—' }}
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm text-slate-800 dark:text-slate-100">{{ row.title }}</span>
                        <span class="mt-1 flex flex-wrap items-center gap-1.5">
                            <span v-if="row.paper" class="rounded bg-emerald-50 px-1.5 py-0.5 text-[11px] text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-200">
                                Цаас: {{ row.paper }}
                            </span>
                            <span v-if="row.digital" class="rounded bg-sky-50 px-1.5 py-0.5 text-[11px] text-sky-700 dark:bg-sky-900/40 dark:text-sky-200">
                                Цахим: {{ row.digital }}
                            </span>
                            <span v-if="row.section" class="text-[11px] text-slate-400">{{ row.section }}</span>
                        </span>
                    </span>
                </button>

                <p v-if="! rows.length && ! loading" class="px-3 py-8 text-center text-xs text-slate-400">
                    Тохирох зүйл олдсонгүй.
                </p>
            </div>
        </div>
    </Modal>
</template>
