import { ref, watch } from 'vue';

const STORAGE_KEY = 'manage-accent';

/**
 * Өнгөний багцууд — app.css-ийн [data-accent="..."] блокуудтай тохирно.
 *
 * `swatch` нь цэсэнд харуулах жижиг дугуйны өнгө: үндсэн болон онцлох
 * өнгийг хамт үзүүлнэ. Эндээс өөр газар hex бичихгүй — бодит өнгө нь
 * app.css-д CSS хувьсагчаар тодорхойлогдсон.
 */
export const ACCENTS = [
    { id: 'navy', label: 'Хөх', primary: '#1c55a5', accent: '#f0941d' },
    { id: 'emerald', label: 'Ногоон', primary: '#059669', accent: '#f59e0b' },
    { id: 'violet', label: 'Нил ягаан', primary: '#7c3aed', accent: '#d946ef' },
    { id: 'rose', label: 'Улаан', primary: '#e11d48', accent: '#f97316' },
    { id: 'cyan', label: 'Цэнхэр', primary: '#0891b2', accent: '#14b8a6' },
    { id: 'slate', label: 'Саарал', primary: '#475569', accent: '#0ea5e9' },
];

const DEFAULT = 'navy';

const known = (value) => (ACCENTS.some((item) => item.id === value) ? value : DEFAULT);

const read = () => {
    try {
        return known(localStorage.getItem(STORAGE_KEY));
    } catch {
        return DEFAULT;
    }
};

const accent = ref(read());

const apply = (value) => {
    document.documentElement.dataset.accent = value;
};

apply(accent.value);

watch(accent, (value) => {
    try {
        localStorage.setItem(STORAGE_KEY, value);
    } catch {
        // Хадгалж чадсангүй — зөвхөн энэ сешнд хэрэгжинэ.
    }
    apply(value);
});

/** Бүх компонент нэг реактив төлөвийг хуваалцана. */
export function useAccent() {
    const choose = (value) => {
        accent.value = known(value);
    };

    return { accent, choose, accents: ACCENTS };
}
