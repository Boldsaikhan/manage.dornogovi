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
    trim: { type: String, default: 'none' },
    greeting: { type: String, default: '' },
    flakes: { type: Number, default: 28 },
});

/** Цасан ширхэг бүрийн хэмжээ, хурд, байрлалыг нэг л удаа тогтооно. */
const snowflakes = computed(() => Array.from({ length: props.flakes }, (_, i) => {
    const seed = (i * 2654435761) % 1000 / 1000;
    const other = (i * 40503) % 997 / 997;

    return {
        key: i,
        style: {
            left: `${(seed * 100).toFixed(2)}%`,
            fontSize: `${(0.5 + other * 0.8).toFixed(2)}rem`,
            // Удаан буух тусам тайван харагдана.
            animationDuration: `${(20 + seed * 16).toFixed(1)}s`,
            animationDelay: `-${(other * 36).toFixed(1)}s`,
            '--ui-season-drift': `${(other * 8 - 4).toFixed(1)}rem`,
        },
    };
}));

/** Ирмэгийн чимэглэлийн нэгж тоо — төрөл бүрт өөр. */
const COUNTS = { lights: 24, garland: 14, branches: 10, stars: 18 };

const pieces = computed(() => {
    const count = COUNTS[props.trim] || 0;

    return Array.from({ length: count }, (_, i) => ({
        key: i,
        style: {
            animationDelay: `-${(i * 0.23).toFixed(2)}s`,
            // Гацуурын бөмбөлгүүд өөр өөр урттай утсанд өлгөөтэй.
            '--ui-season-drop': `${(0.6 + ((i * 37) % 11) / 11 * 1.1).toFixed(2)}rem`,
        },
    }));
});
</script>

<template>
    <div class="ui-season" aria-hidden="true">
        <!-- Дээд ирмэгийн чимэглэл — нэг л төрөл харагдана. -->
        <div v-if="pieces.length" class="ui-season__trim" :class="`ui-season__trim--${trim}`">
            <span
                v-for="piece in pieces"
                :key="piece.key"
                class="ui-season__piece"
                :style="piece.style"
            />
        </div>

        <span
            v-for="flake in snowflakes"
            v-show="snow"
            :key="`f${flake.key}`"
            class="ui-season__flake"
            :style="flake.style"
        />

        <!-- Дээд ирмэгээс хоёр утсаар дүүжлэгдсэн мэндчилгээний самбар. -->
        <div v-if="greeting" class="ui-season__greeting">
            <span class="ui-season__cords" />
            <span class="ui-season__board">
                <span class="ui-season__greeting-mark">🎄</span>
                <span>{{ greeting }}</span>
            </span>
        </div>
    </div>
</template>
