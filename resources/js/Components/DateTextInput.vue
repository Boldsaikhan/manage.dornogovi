<script setup>
/**
 * Огноог гараар бичиж оруулах нүд.
 *
 * Хөтчийн `<input type="date">` нь он, сар, өдрийг тус тусад нь сонгуулдаг
 * тул бүртгэл хөтлөхөд удаан байв. Энд зүгээр л тоогоо дараалан бичихэд
 * зураас нь өөрөө тавигдана: 20261028 → 2026-10-28.
 *
 * Цэг, ташуу зураас, зайгаар бичсэн, хуулж тавьсан огноог ч хүлээж авна.
 */
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { registerSheetEditorFlusher } from '@/composables/sheetEditorFlush';

const props = defineProps({
    modelValue: { type: String, default: '' },
    editable: { type: Boolean, default: true },
});

const emit = defineEmits(['update:modelValue', 'commit']);

const text = ref('');
const inputRef = ref(null);
let blurTimer = null;
let editing = false;

/** Зөвхөн тоог нь авч, 8 орноор тасална. */
const digitsOf = (value) => String(value ?? '').replace(/\D+/g, '').slice(0, 8);

/** 20261028 → 2026-10-28 (дутуу бичсэн ч байж болно). */
const withDashes = (digits) => {
    if (digits.length <= 4) {
        return digits;
    }

    if (digits.length <= 6) {
        return `${digits.slice(0, 4)}-${digits.slice(4)}`;
    }

    return `${digits.slice(0, 4)}-${digits.slice(4, 6)}-${digits.slice(6)}`;
};

/** Бүтэн бөгөөд хуанлид байдаг огноо бол Y-m-d, эс бөгөөс null. */
const normalize = (value) => {
    const digits = digitsOf(value);

    if (digits.length !== 8) {
        return null;
    }

    const year = Number(digits.slice(0, 4));
    const month = Number(digits.slice(4, 6));
    const day = Number(digits.slice(6));
    const date = new Date(Date.UTC(year, month - 1, day));

    // 2026-02-31 гэх мэт байхгүй огноог хөтөч чимээгүй шилжүүлдэг.
    const real = date.getUTCFullYear() === year
        && date.getUTCMonth() === month - 1
        && date.getUTCDate() === day;

    return real ? withDashes(digits) : null;
};

const syncFromModel = () => {
    // Бичиж байхад гаднаас нь бичвэрийг солихгүй.
    if (editing) {
        return;
    }

    text.value = withDashes(digitsOf(props.modelValue));
};

watch(() => props.modelValue, syncFromModel, { immediate: true });

const pushValue = (commit = false) => {
    const normalized = normalize(text.value);

    /*
     * Дутуу эсвэл байхгүй огноог хадгалахгүй. Нүдийг хоосолсон бол
     * хоосноор нь хадгална — утга устгах арга хэрэгтэй.
     */
    if (normalized === null && digitsOf(text.value) !== '') {
        syncFromModel();

        return;
    }

    const value = normalized ?? '';
    emit('update:modelValue', value);

    if (commit) {
        emit('commit', value);
    }
};

const onInput = (event) => {
    text.value = withDashes(digitsOf(event.target.value));
    event.target.value = text.value;
};

const clearBlurTimer = () => {
    if (blurTimer) {
        clearTimeout(blurTimer);
        blurTimer = null;
    }
};

const onFocus = () => {
    editing = true;
    clearBlurTimer();
};

const onBlur = () => {
    clearBlurTimer();
    blurTimer = setTimeout(() => {
        if (document.activeElement === inputRef.value) {
            return;
        }

        editing = false;
        pushValue(true);
    }, 120);
};

const onKeydown = (event) => {
    if (event.key === 'Enter') {
        event.preventDefault();
        editing = false;
        pushValue(true);
        inputRef.value?.blur();
    }
};

let unregisterFlusher = null;

onMounted(() => {
    unregisterFlusher = registerSheetEditorFlusher(() => {
        if (editing) {
            clearBlurTimer();
            editing = false;
            pushValue(true);
        }
    });
});

onBeforeUnmount(() => {
    unregisterFlusher?.();
    unregisterFlusher = null;
    clearBlurTimer();

    // Мөр хаахад blur timer амжихгүй — өөрчлөлтийг алдахгүйн тулд хадгална.
    if (editing) {
        editing = false;
        pushValue(true);
    }
});
</script>

<template>
    <input
        ref="inputRef"
        :value="text"
        type="text"
        inputmode="numeric"
        autocomplete="off"
        spellcheck="false"
        maxlength="10"
        class="ui-input w-full min-w-0 !px-1 !py-1 text-center text-xs tabular-nums tracking-tight"
        placeholder="2026-10-28"
        :disabled="!editable"
        :title="editable ? 'Он, сар, өдрийг дараалан бичнэ: 20261028' : undefined"
        aria-label="Огноо"
        @input="onInput"
        @focus="onFocus"
        @blur="onBlur"
        @keydown="onKeydown"
    >
</template>
