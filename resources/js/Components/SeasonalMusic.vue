<script setup>
/**
 * Шинэ жилийн дуу.
 *
 * YouTube-ийн нуусан тоглуулагч. Inertia-гийн хуудас солилт DOM-ыг
 * дахин үүсгэдэггүй тул цэс солиход дуу тасрахгүй үргэлжилнэ.
 *
 * Хөтөч дуутай автомат тоглуулалтыг хориглодог. Тиймээс эхлээд
 * чимээгүйгээр эхлүүлж, хэрэглэгч хуудсанд нэг удаа товшмогц дууг нь
 * нээнэ — энэ нь хөтчийн дүрмийг зөрчихгүйгээр «ороод л эхлэх»-д
 * хамгийн ойр арга.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    /** YouTube бичлэгийн дугаар. Хоосон бол юу ч тоглохгүй. */
    video: { type: String, default: '' },
});

const frame = ref(null);
const unlocked = ref(false);

const src = computed(() => {
    if (! props.video) {
        return '';
    }

    const params = new URLSearchParams({
        autoplay: '1',
        // Чимээгүйгээр эхлэх нь хөтчийн хоригт өртөхгүй.
        mute: '1',
        loop: '1',
        playlist: props.video,
        controls: '0',
        disablekb: '1',
        playsinline: '1',
        enablejsapi: '1',
        origin: window.location.origin,
    });

    return `https://www.youtube-nocookie.com/embed/${props.video}?${params}`;
});

/** Тоглуулагч руу тушаал илгээнэ. */
const command = (func) => {
    frame.value?.contentWindow?.postMessage(
        JSON.stringify({ event: 'command', func, args: [] }),
        '*',
    );
};

/** Хэрэглэгч товшмогц дууг нээнэ. */
const unlock = () => {
    if (unlocked.value || ! props.video) {
        return;
    }

    unlocked.value = true;
    command('unMute');
    command('playVideo');
    detach();
};

const events = ['pointerdown', 'keydown'];

const detach = () => {
    events.forEach((name) => window.removeEventListener(name, unlock));
};

onMounted(() => {
    events.forEach((name) => window.addEventListener(name, unlock, { passive: true }));
});

onBeforeUnmount(detach);

// Админ дууг унтраавал сонсогдохоо болино.
watch(() => props.video, (value) => {
    if (! value) {
        unlocked.value = false;
        events.forEach((name) => window.addEventListener(name, unlock, { passive: true }));
    }
});
</script>

<template>
    <!--
        Нуух боловч display: none болгохгүй — зарим хөтөч огт нуусан
        хүрээний тоглуулалтыг зогсоодог.
    -->
    <iframe
        v-if="src"
        ref="frame"
        class="ui-season-music"
        :src="src"
        title="Шинэ жилийн дуу"
        allow="autoplay; encrypted-media"
        frameborder="0"
        aria-hidden="true"
        tabindex="-1"
    />
</template>
