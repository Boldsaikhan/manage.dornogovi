<script setup>
/**
 * Хэсэг ачаалж байгааг харуулах давхарга.
 *
 * Зөвхөн агуулгын хэсгийг (main) бүрхэнэ — хажуугийн цэс, дээд самбар
 * тод хэвээрээ үлдэх тул «энэ хэсэг нь ачаалж байна» гэдэг нь
 * ойлгомжтой болно. Цаад тал нь бүдгэрч, голд нь лого амьдарна.
 */
import StateEmblem from '@/Components/StateEmblem.vue';

defineProps({
    label: { type: String, default: 'Ачаалж байна…' },
});
</script>

<template>
    <div class="ui-section-loader" role="status" aria-live="polite">
        <div class="ui-section-loader__box">
            <span class="ui-section-loader__mark">
                <span class="ui-section-loader__ring" aria-hidden="true" />
                <StateEmblem class="h-12 w-12" />
            </span>
            <span class="ui-section-loader__label">{{ label }}</span>
        </div>
    </div>
</template>
