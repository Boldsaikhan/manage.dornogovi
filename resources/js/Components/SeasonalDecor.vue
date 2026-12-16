<script setup>
import { computed } from 'vue';

/**
 * Шинэ жилийн төрхийн давхарга.
 *
 * Зөвхөн чимэглэл — `pointer-events: none` тул доорх хуудсанд
 * хулганы ямар ч үйлдэл саад болохгүй.
 */
const props = defineProps({
    snow: { type: Boolean, default: false },
    lights: { type: Boolean, default: false },
    greeting: { type: String, default: '' },
    flakes: { type: Number, default: 36 },
});

/** Цасан ширхэг бүрийн хэмжээ, хурд, байрлалыг нэг л удаа тогтооно. */
const snowflakes = computed(() => Array.from({ length: props.flakes }, (_, i) => {
    const seed = (i * 2654435761) % 1000 / 1000;
    const other = (i * 40503) % 997 / 997;

    return {
        key: i,
        style: {
            left: `${(seed * 100).toFixed(2)}%`,
            fontSize: `${(0.5 + other * 0.85).toFixed(2)}rem`,
            animationDuration: `${(9 + seed * 11).toFixed(1)}s`,
            animationDelay: `-${(other * 18).toFixed(1)}s`,
            '--ui-season-drift': `${(other * 8 - 4).toFixed(1)}rem`,
        },
    };
}));

const bulbs = computed(() => Array.from({ length: 24 }, (_, i) => ({
    key: i,
    style: { animationDelay: `-${(i * 0.21).toFixed(2)}s` },
})));
</script>

<template>
    <div class="ui-season" aria-hidden="true">
        <div v-if="lights" class="ui-season__lights">
            <span v-for="bulb in bulbs" :key="bulb.key" class="ui-season__bulb" :style="bulb.style" />
        </div>

        <span
            v-for="flake in snowflakes"
            v-show="snow"
            :key="flake.key"
            class="ui-season__flake"
            :style="flake.style"
        />

        <div v-if="greeting" class="ui-season__greeting">
            <span class="ui-season__greeting-mark">🎄</span>
            <span>{{ greeting }}</span>
        </div>
    </div>
</template>
