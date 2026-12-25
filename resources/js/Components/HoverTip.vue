<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * Тайлбарыг элементийн дээр, зай хүрэхгүй бол доор нь харуулна.
 *
 * Хөтчийн өөрийн `title` тайлбар хулганы доор, хойшлоод гардаг бөгөөд
 * байрлалыг нь тохируулах боломжгүй. Тиймээс `title`-ыг түр аваад
 * өөрсдийн тайлбарыг элементийн дээр гаргана — markup өөрчлөхгүйгээр
 * системийн бүх товчинд үйлчилнэ.
 */
const text = ref('');
const style = ref({});
const tip = ref(null);

/** Тайлбарыг нь түр авсан элемент. */
let holder = null;
let holderTitle = '';

/** Дэлгэцийн ирмэгээс үлдээх зай. */
const GAP = 8;

/**
 * Тайлбарыг элементийн дээр, багтахгүй бол ДООР нь байрлуулна.
 *
 * ⚠️ Урьд нь үргэлж дээр нь тавьдаг байв. Толгойн мөрийн icon-ууд
 *    дэлгэцийн хамгийн дээд талд байдаг тул тайлбар нь дэлгэцээс
 *    гараад огт харагддаггүй байлаа. Одоо зай хүрэхгүй бол доош нь
 *    эргүүлж, хажуу тийш нь ч багтаана.
 */
const place = async (el) => {
    // Хэмжээг нь мэдэхийн тулд эхлээд үл харагдахаар зурна.
    style.value = { position: 'fixed', left: '0px', top: '0px', opacity: 0, zIndex: 300 };

    await nextTick();

    const box = tip.value;

    if (! box || ! holder) {
        return;
    }

    const rect = el.getBoundingClientRect();
    const width = box.offsetWidth;
    const height = box.offsetHeight;

    // Хэвтээ: төвлөрүүлээд хоёр ирмэгт багтаана.
    let left = rect.left + rect.width / 2;
    const half = width / 2;

    left = Math.max(half + GAP, Math.min(left, window.innerWidth - half - GAP));

    // Босоо: дээр нь зай байвал дээр, үгүй бол доор.
    let top = rect.top - height - GAP;

    if (top < GAP) {
        top = rect.bottom + GAP;
    }

    top = Math.max(GAP, Math.min(top, window.innerHeight - height - GAP));

    style.value = {
        position: 'fixed',
        left: `${left}px`,
        top: `${top}px`,
        transform: 'translateX(-50%)',
        zIndex: 300,
    };
};

const hide = () => {
    if (holder && holderTitle) {
        holder.setAttribute('title', holderTitle);
    }

    holder = null;
    holderTitle = '';
    text.value = '';
};

const onOver = (event) => {
    const target = event.target instanceof Element
        ? event.target.closest('[title]')
        : null;

    if (! target) {
        if (holder) hide();

        return;
    }

    if (target === holder) {
        return;
    }

    hide();

    const title = (target.getAttribute('title') || '').trim();

    if (title === '') {
        return;
    }

    holder = target;
    holderTitle = title;
    target.removeAttribute('title');
    text.value = title;
    place(target);
};

const onLeave = (event) => {
    if (! holder) {
        return;
    }

    const next = event.relatedTarget;

    if (next instanceof Node && holder.contains(next)) {
        return;
    }

    hide();
};

onMounted(() => {
    document.addEventListener('mouseover', onOver, true);
    document.addEventListener('mouseout', onLeave, true);
    window.addEventListener('scroll', hide, true);
    window.addEventListener('blur', hide);
    document.addEventListener('click', hide, true);
});

onBeforeUnmount(() => {
    hide();
    document.removeEventListener('mouseover', onOver, true);
    document.removeEventListener('mouseout', onLeave, true);
    window.removeEventListener('scroll', hide, true);
    window.removeEventListener('blur', hide);
    document.removeEventListener('click', hide, true);
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="text"
            ref="tip"
            class="pointer-events-none max-w-xs rounded-lg bg-slate-900/95 px-2.5 py-1.5 text-center text-xs font-medium leading-snug text-white shadow-lg"
            :style="style"
            role="tooltip"
        >
            {{ text }}
        </div>
    </Teleport>
</template>
