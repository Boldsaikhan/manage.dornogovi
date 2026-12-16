<script setup>
/** Ирмэгийн чимэглэлийн төрлийг зурагаар илэрхийлнэ. */
defineProps({
    name: { type: String, required: true },
});
</script>

<template>
    <svg
        class="h-5 w-5"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.7"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
    >
        <!-- Чимэглэлгүй -->
        <template v-if="name === 'none'">
            <circle cx="12" cy="12" r="8" />
            <path d="M6.5 6.5 17.5 17.5" />
        </template>

        <!-- Гэрлэн чимэглэл — утас дээрх гэрлүүд -->
        <template v-else-if="name === 'lights'">
            <path d="M3 7c3 3 6 3 9 0s6-3 9 0" />
            <circle cx="6" cy="12" r="2" fill="currentColor" stroke="none" />
            <circle cx="12" cy="13.5" r="2" fill="currentColor" stroke="none" />
            <circle cx="18" cy="12" r="2" fill="currentColor" stroke="none" />
        </template>

        <!-- Гацуурын чимэглэл — өлгөөтэй бөмбөлгүүд -->
        <template v-else-if="name === 'garland'">
            <path d="M3 5h18" />
            <path d="M7 5v4M12 5v6M17 5v4" />
            <circle cx="7" cy="11.5" r="2.5" />
            <circle cx="12" cy="13.5" r="2.5" />
            <circle cx="17" cy="11.5" r="2.5" />
        </template>

        <!-- Гацуурын мөчир -->
        <template v-else-if="name === 'branches'">
            <path d="M12 3 7 10h10L12 3Z" />
            <path d="M12 8 5.5 17h13L12 8Z" />
            <path d="M12 17v4" />
        </template>

        <!-- Гялалзах одод -->
        <template v-else>
            <path d="M12 3.5 13.6 9l5.4 1.6-5.4 1.6L12 17.5l-1.6-5.3L5 10.6 10.4 9 12 3.5Z" />
            <path d="M18.5 16.5 19 18.4l1.9.6-1.9.6-.5 1.9-.5-1.9-1.9-.6 1.9-.6.5-1.9Z" />
        </template>
    </svg>
</template>
