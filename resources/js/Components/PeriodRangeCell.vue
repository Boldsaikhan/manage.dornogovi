<script setup>
import { computed, ref, watch } from 'vue';
import YmdDateInput from '@/Components/YmdDateInput.vue';
import { formatYmdDisplay, parseYmd } from '@/utils/ymdDate';

/**
 * «Он цагийн хязгаар» — эхлэх, дуусах огноог хоёр хуанлиар оруулна.
 *
 * Хадгалахдаа «2024.01.05 — 2024.12.28» гэж нэг мөр болгоно. Нэг л
 * огноо оруулсан бол түүнийг нь ганцаар нь бичнэ.
 */
const props = defineProps({
    modelValue: { type: [String, Number], default: '' },
    editable: { type: Boolean, default: true },
    emptyLabel: { type: String, default: '—' },
});

const emit = defineEmits(['commit']);

const DASH = ' — ';

const editing = ref(false);
const start = ref('');
const end = ref('');

/** «2024.01.05 — 2024.12.28» гэсэн мөрийг хоёр огноо болгоно. */
const split = (value) => {
    const raw = String(value ?? '').trim();

    if (raw === '') { return ['', '']; }

    const parts = raw.split(/\s*[—–\-−]{1,2}\s*|\s+хүртэл\s+/).filter((p) => p.trim() !== '');

    // Нэг огноо нь өөрөө зураастай (2024-01-05) тул эхлээд бүтнээр нь үзнэ.
    if (parseYmd(raw)) { return [parseYmd(raw), '']; }

    if (parts.length >= 2) {
        const a = parseYmd(parts.slice(0, parts.length - 1).join('-'));
        const b = parseYmd(parts[parts.length - 1]);

        if (a && b) { return [a, b]; }
    }

    // Зураасаар нь хуваагаад хоёр талыг нь тусад нь уншина.
    const half = raw.split(/\s+[—–]\s+|\s+-\s+/);

    if (half.length === 2) {
        return [parseYmd(half[0]) ?? '', parseYmd(half[1]) ?? ''];
    }

    return ['', ''];
};

const syncFromModel = () => {
    const [a, b] = split(props.modelValue);
    start.value = a;
    end.value = b;
};

watch(() => props.modelValue, syncFromModel, { immediate: true });

const display = computed(() => {
    const text = String(props.modelValue ?? '').trim();

    return text === '' ? props.emptyLabel : text;
});

const open = () => {
    if (! props.editable) { return; }
    syncFromModel();
    editing.value = true;
};

const commit = () => {
    editing.value = false;

    const a = formatYmdDisplay(start.value);
    const b = formatYmdDisplay(end.value);

    let next = '';

    if (a && b) { next = a + DASH + b; } else if (a || b) { next = a || b; }

    if (next !== String(props.modelValue ?? '').trim()) {
        emit('commit', next);
    }
};
</script>

<template>
    <div v-if="editing" class="flex flex-wrap items-center justify-center gap-1" @click.stop>
        <YmdDateInput v-model="start" compact @commit="(v) => (start = v)" />
        <span class="text-xs font-semibold text-slate-400">—</span>
        <YmdDateInput v-model="end" compact @commit="(v) => (end = v)" />
        <button type="button" class="ui-icon-btn shrink-0" title="Болсон" @click="commit">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                <path d="m5 13 4 4L19 7" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
        </button>
    </div>
    <button
        v-else
        type="button"
        class="ui-sheet-display w-full text-center"
        :title="editable ? 'Эхлэх, дуусах огноог сонгох' : ''"
        @click.stop="open"
    >
        {{ display }}
    </button>
</template>
