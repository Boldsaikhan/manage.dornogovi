<script setup>
import { ref, computed, watch, onBeforeUnmount, nextTick } from 'vue';
import { router } from '@inertiajs/vue3';

/**
 * Толгой самбарын хайлт.
 *
 * Бичсэн үгээр холбогдох цэс, бүртгэл рүү шууд үсэрнэ. Юу харагдахыг
 * сервер хэрэглэгчийн эрхээр шийднэ — энд шүүлт хийхгүй.
 */
const props = defineProps({
    placeholder: { type: String, default: 'Хайх юм уу, цэс рүү үсрэх…' },
});

const term = ref('');
const hits = ref([]);
const open = ref(false);
const busy = ref(false);
const active = ref(0);
const inputEl = ref(null);

let timer = null;
let latest = 0;

const MIN_LENGTH = 2;

const close = () => {
    open.value = false;
    active.value = 0;
};

const fetchHits = async (value) => {
    const mine = ++latest;
    busy.value = true;

    try {
        const response = await fetch(route('ai.jump', { q: value }), {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });

        if (! response.ok) {
            throw new Error(String(response.status));
        }

        const data = await response.json();

        // Хожуу ирсэн хуучин хариу шинийг дарж бичихгүй.
        if (mine !== latest) {
            return;
        }

        hits.value = Array.isArray(data.hits) ? data.hits : [];
        active.value = 0;
        open.value = true;
    } catch {
        if (mine === latest) {
            hits.value = [];
            open.value = false;
        }
    } finally {
        if (mine === latest) {
            busy.value = false;
        }
    }
};

watch(term, (value) => {
    clearTimeout(timer);
    const needle = value.trim();

    if (needle.length < MIN_LENGTH) {
        hits.value = [];
        close();
        busy.value = false;

        return;
    }

    timer = setTimeout(() => fetchHits(needle), 220);
});

onBeforeUnmount(() => clearTimeout(timer));

const empty = computed(() => (
    open.value && ! busy.value && hits.value.length === 0 && term.value.trim().length >= MIN_LENGTH
));

const go = (hit) => {
    if (! hit) {
        return;
    }

    close();
    term.value = '';
    router.visit(hit.href);
};

const move = (step) => {
    if (! hits.value.length) {
        return;
    }

    open.value = true;
    active.value = (active.value + step + hits.value.length) % hits.value.length;
};

/** Цэсний нэр үү, бүртгэлийн мөр үү. */
const isModule = (hit) => hit.type === 'module';

defineExpose({
    focus: () => nextTick(() => inputEl.value?.focus()),
});
</script>

<template>
    <div class="ui-jump" @keydown.escape="close">
        <div class="ui-jump__field">
            <svg class="ui-jump__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <circle cx="11" cy="11" r="7" />
                <path d="m20 20-3.5-3.5" stroke-linecap="round" />
            </svg>

            <input
                ref="inputEl"
                v-model="term"
                type="search"
                class="ui-jump__input"
                :placeholder="placeholder"
                autocomplete="off"
                role="combobox"
                aria-label="Хайх"
                :aria-expanded="open"
                @focus="hits.length && (open = true)"
                @keydown.down.prevent="move(1)"
                @keydown.up.prevent="move(-1)"
                @keydown.enter.prevent="go(hits[active])"
            >

            <span v-if="busy" class="ui-jump__busy" aria-hidden="true" />
        </div>

        <!-- Санал — гаднаа дарахад хаагдана. -->
        <div v-if="open" class="ui-jump__backdrop" @mousedown="close" />

        <ul v-if="open && hits.length" class="ui-jump__list" role="listbox">
            <li v-for="(hit, i) in hits" :key="`${hit.type}-${hit.module}-${i}`">
                <button
                    type="button"
                    class="ui-jump__hit"
                    :class="i === active ? 'ui-jump__hit--on' : ''"
                    role="option"
                    :aria-selected="i === active"
                    @mouseenter="active = i"
                    @click="go(hit)"
                >
                    <span class="ui-jump__hit-mark" :class="isModule(hit) ? 'ui-jump__hit-mark--module' : ''">
                        {{ isModule(hit) ? '☰' : '•' }}
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="ui-jump__hit-label">{{ hit.label }}</span>
                        <span v-if="hit.detail" class="ui-jump__hit-detail">{{ hit.detail }}</span>
                    </span>
                    <span class="ui-jump__hit-go" aria-hidden="true">↵</span>
                </button>
            </li>
        </ul>

        <div v-else-if="empty" class="ui-jump__list ui-jump__none">
            Таарах зүйл олдсонгүй.
        </div>
    </div>
</template>
