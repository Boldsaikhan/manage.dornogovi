import { reactive, computed, watch } from 'vue';

const STORAGE_KEY = 'manage-seasonal';

/** Ирмэгийн чимэглэлүүд — нэгийг нь сонгоно. */
export const TRIMS = [
    { value: 'none', label: 'Чимэглэлгүй' },
    { value: 'lights', label: 'Гэрлэн чимэглэл' },
    { value: 'garland', label: 'Гацуурын чимэглэл' },
    { value: 'branches', label: 'Гацуурын мөчир' },
    { value: 'stars', label: 'Гялалзах одод' },
];

const TRIM_VALUES = TRIMS.map((item) => item.value);

const read = () => {
    try {
        const raw = JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}');

        return raw && typeof raw === 'object' ? raw : {};
    } catch {
        return {};
    }
};

/**
 * Хэрэглэгчийн өөрийн сонголт.
 *
 * Зөвхөн өөрөө өөрчилсөн талбар энд хадгалагдана — бусад нь
 * байгууллагын ерөнхий тохиргоогоор явна.
 */
const own = reactive(read());

watch(own, (value) => {
    try {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(value));
    } catch {
        // Хадгалж чадсангүй — зөвхөн энэ сешнд хэрэгжинэ.
    }
}, { deep: true });

/**
 * Ерөнхий тохиргоо дээр хэрэглэгчийн сонголтыг нэмж эцсийн төлөвийг гаргана.
 *
 * @param {() => object} fallback байгууллагын тохиргоо
 */
export function useSeasonal(fallback) {
    const base = computed(() => fallback() || {});

    const active = computed(() => Boolean(base.value.active));

    const pick = (key, normalize) => computed(() => {
        if (! active.value) {
            return normalize(undefined, base.value);
        }

        return normalize(own[key], base.value);
    });

    const snow = pick('snow', (v, b) => (v === undefined ? Boolean(b.snow) : Boolean(v)));
    const hat = pick('hat', (v, b) => (v === undefined ? Boolean(b.hat) : Boolean(v)));
    const greeting = pick('greeting', (v, b) => (
        v === undefined ? String(b.greeting || '') : (v ? String(b.greeting || '') : '')
    ));
    /**
     * Дуу.
     *
     * Байгууллага бичлэг тохируулаагүй бол хэн ч сонсохгүй. Тохируулсан
     * бол өөрөө эхэлнэ — хэрэглэгч өөртөө унтрааж болно.
     */
    const music = pick('music', (v, b) => (
        v === false ? '' : String(b.music || '')
    ));

    const trim = pick('trim', (v, b) => {
        const value = v === undefined ? b.trim : v;

        return TRIM_VALUES.includes(value) ? value : 'none';
    });

    /**
     * Цэсэнд холбох бичиж болох утгууд.
     *
     * Уншихдаа одоо хүчинтэй утгыг нь өгнө — хэрэглэгч хараахан юу ч
     * сонгоогүй бол байгууллагын тохиргоо чагтлагдсан харагдана.
     */
    const writable = (source, key) => computed({
        get: () => source.value,
        set: (value) => { own[key] = value; },
    });

    /** Ерөнхий тохиргоо руу буцаана. */
    const reset = () => {
        Object.keys(own).forEach((key) => delete own[key]);
    };

    const customized = computed(() => Object.keys(own).length > 0);

    return {
        active,
        snow,
        trim,
        hat,
        greeting,
        music,
        own,
        reset,
        customized,
        snowPref: writable(snow, 'snow'),
        hatPref: writable(hat, 'hat'),
        trimPref: writable(trim, 'trim'),
        greetingPref: computed({
            get: () => greeting.value !== '',
            set: (value) => { own.greeting = Boolean(value); },
        }),
        musicPref: computed({
            get: () => music.value !== '',
            set: (value) => { own.music = Boolean(value); },
        }),
    };
}
