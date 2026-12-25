<script setup>
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue';
import { Link, usePage, Head, router } from '@inertiajs/vue3';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import StateEmblem from '@/Components/StateEmblem.vue';
import OrnamentMark from '@/Components/OrnamentMark.vue';
import AppInstallMenu from '@/Components/AppInstallMenu.vue';
import NotificationBell from '@/Components/NotificationBell.vue';
import QrScanButton from '@/Components/QrScanButton.vue';
import AiPanel from '@/Components/AiPanel.vue';
import AppLockGate from '@/Components/AppLockGate.vue';
import HoverTip from '@/Components/HoverTip.vue';
import SectionLoader from '@/Components/SectionLoader.vue';
import SeasonalDecor from '@/Components/SeasonalDecor.vue';
import SeasonalMusic from '@/Components/SeasonalMusic.vue';
import SantaHat from '@/Components/SantaHat.vue';
import SeasonTrimIcon from '@/Components/SeasonTrimIcon.vue';
import QuickJump from '@/Components/QuickJump.vue';
import SystemCredentialModal from '@/Components/SystemCredentialModal.vue';
import { useTheme } from '@/utils/theme';
import { useAccent } from '@/utils/accent';
import { useSeasonal, TRIMS } from '@/utils/seasonal';

defineProps({
    title: { type: String, default: '' },
});

const page = usePage();
const sidebarOpen = ref(false);

/**
 * Хэсэг ачаалж байгааг харуулах.
 *
 * Зөвхөн хуудас солих (GET) шилжилтэд асна — нүд засаад хадгалах
 * зэрэг жижиг хүсэлтэд дэлгэц бүрхэхгүй. Хурдан ачаалахад анивчихгүйн
 * тулд багахан хүлээнэ.
 */
const sectionLoading = ref(false);
let loaderTimer = null;

const stopLoaderTimer = () => {
    if (loaderTimer) {
        clearTimeout(loaderTimer);
        loaderTimer = null;
    }
};

const onVisitStart = (event) => {
    const visit = event.detail?.visit;

    if (! visit || String(visit.method).toLowerCase() !== 'get') {
        return;
    }

    // Хэсэгчилсэн шинэчлэл (only) нь хуудсыг солихгүй.
    if (Array.isArray(visit.only) && visit.only.length > 0) {
        return;
    }

    stopLoaderTimer();
    loaderTimer = setTimeout(() => { sectionLoading.value = true; }, 160);
};

const onVisitEnd = () => {
    stopLoaderTimer();
    sectionLoading.value = false;
};

/*
 * Шинэчлэлт гарахад хөтөчид нээлттэй үлдсэн хуудас хуучин багцтай
 * хэвээр байдаг. Тэр хуудаснаас хийсэн хүсэлтэд сервер 409 буцаадаг
 * тул хайлт хийхэд, хуудас солиход юу ч болохгүй мэт харагдана.
 *
 * Ийм үед хуудсыг шинэ багцаар нь өөрөө дахин ачаална. Хаяг хэвээрээ
 * үлддэг тул сонгосон хайлт, он алдагдахгүй. Сервер байнга зөрүү
 * заавал гацахгүйн тулд нэг минутад нэг л удаа оролдоно.
 */
const RELOAD_MARK = 'awards:version-reload';

const onVersionMismatch = (event) => {
    onVisitEnd();

    let last = 0;

    try {
        last = Number(window.sessionStorage?.getItem(RELOAD_MARK) ?? 0);
    } catch {
        last = 0;
    }

    if (Date.now() - last < 60000) {
        return;
    }

    try {
        window.sessionStorage?.setItem(RELOAD_MARK, String(Date.now()));
    } catch {
        // Хувийн цонхонд бичиж чадахгүй — дахин ачаалахад саад болохгүй.
    }

    event.preventDefault();
    window.location.reload();
};

let unsubscribe = [];

onMounted(() => {
    unsubscribe = [
        router.on('start', onVisitStart),
        router.on('finish', onVisitEnd),
        router.on('invalid', onVersionMismatch),
        router.on('exception', onVisitEnd),
    ];
});

onBeforeUnmount(() => {
    stopLoaderTimer();
    window.removeEventListener('keydown', onJumpShortcut);
    unsubscribe.forEach((off) => off?.());
    unsubscribe = [];
});
/**
 * Цэс анхнаасаа хураалттай — ажлын талбар илүү өргөн болно. Хулгана
 * очиход түр дэлгэрэх тул энэ нь хэрэглэгчийг хязгаарлахгүй. Өөрөө
 * нээсэн бол тэр сонголт нь хадгалагдана.
 */
const sidebarCollapsed = ref(true);
const SIDEBAR_COLLAPSE_KEY = 'sidebar_collapsed';
const AI_PANEL_KEY = 'ai_panel_open';
const aiOpen = ref(false);
const navTip = ref({ show: false, text: '', x: 0, y: 0 });

const { mode: themeMode } = useTheme();

/**
 * Өнгөний багц.
 *
 * Хэрэглэгч бүр өөрийн хөтөч дээрээ сонгоно — сервер талд хадгалахгүй
 * тул бусдад нөлөөлөхгүй.
 */
const { accent, choose: chooseAccent, accents } = useAccent();

const THEME_MODES = [
    { id: 'light', label: 'Цайвар', icon: 'sun' },
    { id: 'dark', label: 'Бараан', icon: 'moon' },
    { id: 'system', label: 'Систем', icon: 'monitor' },
];

/**
 * Шинэ жилийн төрх.
 *
 * Байгууллагын ерөнхий тохиргоо серверээс ирнэ. Хэрэглэгч бүр доорх
 * цэснээс өөрийн хөтөч дээрээ өөрчилж болно.
 */
const season = useSeasonal(() => page.props.seasonal);
const seasonTrims = TRIMS;
const seasonTrimLabel = computed(() => (
    TRIMS.find((item) => item.value === season.trim.value)?.label ?? 'Чимэглэлгүй'
));
const quickJump = ref(null);
const jumpPlaceholder = computed(() => (
    `${page.props.aiAssistant?.name || 'Manage AI'} — хайх, цэс рүү үсрэх…`
));

/** Ctrl/Cmd + K — хайлтын талбар руу шууд орно. */
const onJumpShortcut = (event) => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        quickJump.value?.focus();
    }
};

const themeLabel = computed(() => (
    themeMode.value === 'light' ? 'Цайвар' : themeMode.value === 'dark' ? 'Бараан' : 'Систем'
));

const accentLabel = computed(
    () => accents.find((item) => item.id === accent.value)?.label ?? 'Хөх',
);

onMounted(() => {
    window.addEventListener('keydown', onJumpShortcut);
    publishSystemHosts();

    // Хавчуурга дэмждэг програм байж л цэсийг нь нууна.
    inDesktopApp.value = typeof window.manageDesktop?.setBookmarks === 'function';
    pushBookmarks();
    try {
        sidebarCollapsed.value = localStorage.getItem(SIDEBAR_COLLAPSE_KEY) !== '0';
        aiOpen.value = localStorage.getItem(AI_PANEL_KEY) === '1';
    } catch {
        sidebarCollapsed.value = true;
        aiOpen.value = false;
    }
});

// Чатын самбарыг нээх/хаах — сонголтыг хадгална.
const toggleAiPanel = (value) => {
    aiOpen.value = value ?? ! aiOpen.value;
    try {
        localStorage.setItem(AI_PANEL_KEY, aiOpen.value ? '1' : '0');
    } catch {
        // localStorage боломжгүй бол зүгээр өнгөрнө.
    }
};

/**
 * Хураасан цэс дээр хулгана очиход түр дэлгэнэ.
 *
 * Хажуугийн багана `fixed` тул өргөсөхдөө голын агуулгыг түлхэхгүй,
 * дээр нь давхарлан гарч ирнэ. Агуулгын зүүн зай нь `sidebarCollapsed`-
 * оор тодорхойлогддог тул хөдлөхгүй.
 */
const sidebarHovered = ref(false);

const navCollapsed = computed(() => sidebarCollapsed.value && ! sidebarHovered.value);

const isDesktop = () => {
    try {
        return window.matchMedia('(min-width: 1024px)').matches;
    } catch {
        return false;
    }
};

const onSidebarEnter = () => {
    if (sidebarCollapsed.value && isDesktop()) {
        sidebarHovered.value = true;
    }
};

const onSidebarLeave = () => {
    sidebarHovered.value = false;
    hideNavTip();
};

/**
 * Бүрэн шинэчлэх (hard refresh).
 *
 * Хуучин хувилбарын файл хөтөч эсвэл десктоп апп-д үлдэхэд хуудас
 * хачин ажиллах тохиолдол гардаг. Энэ нь service worker, кэшийг
 * цэвэрлээд хуудсыг шинээр татаж ачаална.
 */
const refreshing = ref(false);

const hardRefresh = async () => {
    if (refreshing.value) {
        return;
    }

    refreshing.value = true;

    try {
        if ('serviceWorker' in navigator) {
            const regs = await navigator.serviceWorker.getRegistrations();
            await Promise.all(regs.map((reg) => reg.unregister()));
        }
    } catch {
        // Service worker байхгүй / хаалттай бол алгасна.
    }

    try {
        if (window.caches) {
            const keys = await caches.keys();
            await Promise.all(keys.map((key) => caches.delete(key)));
        }
    } catch {
        // Кэш руу хандах эрхгүй бол алгасна.
    }

    // Хаягт нэг удаагийн тэмдэг нэмж, кэшнээс биш серверээс татуулна.
    const url = new URL(window.location.href);
    url.searchParams.set('_r', String(Date.now()));
    window.location.replace(url.toString());
};

const toggleSidebarCollapse = () => {
    sidebarHovered.value = false;
    sidebarCollapsed.value = !sidebarCollapsed.value;
    hideNavTip();
    try {
        localStorage.setItem(SIDEBAR_COLLAPSE_KEY, sidebarCollapsed.value ? '1' : '0');
    } catch {
        // ignore
    }
};

const showNavTip = (event, text) => {
    if (!navCollapsed.value || !text) return;
    const rect = event.currentTarget.getBoundingClientRect();
    navTip.value = {
        show: true,
        text,
        x: rect.right + 10,
        y: rect.top + rect.height / 2,
    };
};

const hideNavTip = () => {
    navTip.value.show = false;
};

const iconPaths = {
    grid: 'M4 5a1 1 0 011-1h5v6H4V5zM14 4h5a1 1 0 011 1v5h-6V4zM4 14h6v6H5a1 1 0 01-1-1v-5zM14 14h6v5a1 1 0 01-1 1h-5v-6z',
    sparkles: 'M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9L12 3zM19 15l.8 2 2 .8-2 .8-.8 2-.8-2-2-.8 2-.8.8-2z',
    settings: 'M12 15a3 3 0 100-6 3 3 0 000 6zM19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 11-2.83 2.83l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 11-4 0v-.09A1.65 1.65 0 008 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 11-2.83-2.83l.06-.06A1.65 1.65 0 004.6 15a1.65 1.65 0 00-1.51-1H3a2 2 0 110-4h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 112.83-2.83l.06.06A1.65 1.65 0 009 4.6a1.65 1.65 0 001-1.51V3a2 2 0 114 0v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 112.83 2.83l-.06.06A1.65 1.65 0 0019.4 9c.14.36.43.65.79.79H21a2 2 0 110 4h-.09a1.65 1.65 0 00-1.51 1z',
    menu: 'M4 6h16M4 12h16M4 18h16',
    close: 'M6 6l12 12M18 6L6 18',
    lock: 'M5 11h14a1 1 0 011 1v8a1 1 0 01-1 1H5a1 1 0 01-1-1v-8a1 1 0 011-1zM8 11V7a4 4 0 018 0v4',
    external: 'M18 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2h6M15 3h6v6M10 14L21 3',
    wallet: 'M3 7a2 2 0 012-2h11a2 2 0 012 2v1M3 7v10a2 2 0 002 2h14a2 2 0 002-2v-6a2 2 0 00-2-2H5a2 2 0 01-2-2zM17 13h.01',
    building: 'M4 21V5a2 2 0 012-2h8a2 2 0 012 2v16M4 21h16M16 9h2a2 2 0 012 2v10M8 7h2M8 11h2M8 15h2',
    globe: 'M12 21a9 9 0 100-18 9 9 0 000 18zM3.6 9h16.8M3.6 15h16.8M12 3a15 15 0 010 18M12 3a15 15 0 000 18',
    mail: 'M3 7a2 2 0 012-2h14a2 2 0 012 2v10a2 2 0 01-2 2H5a2 2 0 01-2-2V7zM3 7l9 6 9-6',
    chart: 'M4 20V10M10 20V4M16 20v-6M22 20H2',
    clipboard: 'M9 4h6a1 1 0 011 1v1H8V5a1 1 0 011-1zM8 6H6a2 2 0 00-2 2v12a2 2 0 002 2h12a2 2 0 002-2V8a2 2 0 00-2-2h-2M9 12h6M9 16h4',
    users: 'M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2M9 11a4 4 0 100-8 4 4 0 000 8zM23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75',
    calendar: 'M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 012 2v14a2 2 0 01-2 2H5a2 2 0 01-2-2V6a2 2 0 012-2z',
    plane: 'M10 21l-1-6-6-3 16-7-7 16-3-6z',
    clock: 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 7v5l3.5 2',
    book: 'M4 19.5A2.5 2.5 0 016.5 17H20M4 19.5V6a2 2 0 012-2h14v15H6.5A2.5 2.5 0 004 19.5z',
    file: 'M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8zM14 2v6h6M8 13h8M8 17h5',
    hash: 'M4 9h16M4 15h16M10 3L8 21M16 3l-2 18',
    archive: 'M3 5h18v4H3zM5 9v10a2 2 0 002 2h10a2 2 0 002-2V9M10 13h4',
    folder: 'M3 7a2 2 0 012-2h4l2 2h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7z',
    mic: 'M12 1a3 3 0 00-3 3v8a3 3 0 006 0V4a3 3 0 00-3-3zM19 10a7 7 0 01-14 0M12 19v4M8 23h8',
    phone: 'M5 3h3l2 5-2.5 1.5a12 12 0 006 6L15 13l5 2v3a2 2 0 01-2.2 2A16.8 16.8 0 013 5.2 2 2 0 015 3z',
    award: 'M12 15l-3.5 2 1-4-3-2.5 4-.3L12 6l1.5 4.2 4 .3-3 2.5 1 4L12 15zM8 21h8M9 18v3M15 18v3',
    graduation: 'M22 10L12 5 2 10l10 5 10-5zM6 12v5c0 2 3 3 6 3s6-1 6-3v-5',
    pencil: 'M12 20h9M16.5 3.5a2.12 2.12 0 013 3L7 19l-4 1 1-4 12.5-12.5z',
    chevronLeft: 'M15 18l-6-6 6-6',
    sun: 'M12 3v2M12 19v2M4.2 4.2l1.4 1.4M18.4 18.4l1.4 1.4M3 12h2M19 12h2M4.2 19.8l1.4-1.4M18.4 5.6l1.4-1.4M12 8a4 4 0 100 8 4 4 0 000-8z',
    moon: 'M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z',
    monitor: 'M3 5a1 1 0 011-1h16a1 1 0 011 1v10a1 1 0 01-1 1H4a1 1 0 01-1-1V5zM8 21h8M12 16v5',
    chevronRight: 'M9 18l6-6-6-6',
};

const user = computed(() => page.props.auth.user);
const moduleNav = computed(() => page.props.moduleNav ?? []);
const navSections = computed(() => moduleNav.value.map((group) => ({ type: 'group', group })));

/**
 * Програм хавчуургыг ӨӨРӨӨ харуулж чадах уу.
 *
 * Чаддаг бол «Холбосон системүүд» нь хажуугийн цэсэнд биш, програмын
 * толгойд хавчуурга болж харагдана — хөтөч шиг нэг даралтаар нээнэ.
 *
 * ⚠️ Зүгээр «програм дотор уу» гэж шалгаж БОЛОХГҮЙ: 1.6.9 хүртэлх
 *    хувилбарт хавчуургын мөр байхгүй тул цэсийг нь нуувал холбосон
 *    системүүд нь хаанаас ч нээгдэхгүй болно. Иймд тухайн чадвар нь
 *    бодитоор байгаа эсэхээр нь шийднэ.
 */
const inDesktopApp = ref(false);

const sidebarBlocks = computed(() => {
    const blocks = [...navSections.value];

    // Програм дотор хавчуурга болж гардаг тул цэсэнд давхардуулахгүй.
    if (! linkedSystems.value.length || inDesktopApp.value) {
        return blocks;
    }

    const workIndex = blocks.findIndex((block) => block.group?.key === 'work');
    const insertAt = workIndex >= 0 ? workIndex + 1 : blocks.length;
    blocks.splice(insertAt, 0, { type: 'linked-systems' });

    return blocks;
});

const navBadges = computed(() => page.props.navBadges ?? {});
const linkedSystems = computed(() => (page.props.nav ?? []).filter((s) => ! s.is_internal));

/**
 * Бүртгэсэн системийн хаягуудыг өргөтгөлд мэдэгдэнэ.
 *
 * Өргөтгөл нь manifest-д хаяг бүрийг гараар бичихийн оронд эндээс уншиж,
 * зөвшөөрөгдсөн хаягуудад автомат бөглөлтийг өөрөө бүртгэдэг.
 */
const systemHosts = computed(() => {
    const hosts = (page.props.nav ?? [])
        .map((sys) => {
            try {
                return new URL(sys.entry_url).hostname;
            } catch {
                return null;
            }
        })
        .filter(Boolean);

    return [...new Set(hosts)].join(',');
});

const publishSystemHosts = () => {
    document.documentElement.dataset.mdSystemHosts = systemHosts.value;
};

watch(systemHosts, publishSystemHosts);

/* ── Цэсний бүлгийг хураах ───────────────────────────────────────────
 *
 * Гарчиг дээр дарахад тухайн бүлэг хураагдаж, сонголт нь хөтөчид
 * хадгалагдана.
 */
const COLLAPSED_KEY = 'manage-nav-collapsed';

const collapsedGroups = ref([]);

try {
    const saved = JSON.parse(localStorage.getItem(COLLAPSED_KEY) || '[]');

    if (Array.isArray(saved)) {
        collapsedGroups.value = saved.map(String);
    }
} catch {
    // Хадгалсан сонголт алга — бүгд нээлттэй.
}

const isGroupOpen = (key) => ! collapsedGroups.value.includes(String(key));

const toggleGroup = (key) => {
    const id = String(key);

    collapsedGroups.value = collapsedGroups.value.includes(id)
        ? collapsedGroups.value.filter((item) => item !== id)
        : [...collapsedGroups.value, id];

    try {
        localStorage.setItem(COLLAPSED_KEY, JSON.stringify(collapsedGroups.value));
    } catch {
        // Хадгалж чадсангүй — зөвхөн энэ сешнд хэрэгжинэ.
    }
};

const badgeFor = (key) => {
    const n = Number(navBadges.value?.[key] ?? 0);

    return Number.isFinite(n) && n > 0 ? n : 0;
};

const badgeLabel = (n) => (n > 99 ? '99+' : String(n));

const isCurrent = (routeName) => {
    try {
        return route().current(routeName);
    } catch {
        return false;
    }
};

/**
 * Холбосон системүүдээ програмын хавчуургын мөрөнд дамжуулна.
 *
 * Админ шинэ систем нэмэх, эрх өөрчлөгдөх бүрд хавчуурга нь өөрөө
 * шинэчлэгдэнэ — програмд хаягийг нь гараар бичих шаардлагагүй.
 */
const pushBookmarks = () => {
    if (! window.manageDesktop?.setBookmarks) {
        return;
    }

    const list = linkedSystems.value.map((sys) => ({
        name: sys.name,
        url: new URL(linkedSystemOpenUrl(sys), window.location.origin).toString(),
    }));

    try {
        window.manageDesktop.setBookmarks(list);
    } catch {
        // Програмын хувилбар хуучин — хавчуурга гарахгүй, цэс нь ажиллана.
    }
};

/*
 * Систем нэмэгдэх, хасагдах бүрд хавчуургыг шинэчилнэ.
 *
 * ⚠️ Энэ мөр нь pushBookmarks-ын ДООР байх ёстой. Дээр нь тавихад
 *    `const` хараахан утга аваагүй байх тул setup нь ReferenceError
 *    өгч, хуудас бүхэлдээ цагаан болдог.
 */
watch(linkedSystems, pushBookmarks, { deep: true });

const linkedSystemOpenUrl = (sys) => {
    /*
     * Мэдээлэл хадгалсан бол завсрын хуудсаар дамжиж автоматаар нэвтэрнэ
     * (ДАН-аар нэвтэрдэг системүүд ч мөн адил). Сан хаалттай байвал тэр
     * хуудас өөрөө нээлгээд үргэлжлүүлнэ.
     */
    if (sys.requires_login && sys.has_credential) {
        return route('systems.launch', sys.id);
    }

    // Нэвтрэх шаардлагатай хэрнээ мэдээлэл хадгалаагүй — системийн хуудсанд хадгалуулна.
    if (sys.requires_login) {
        return route('systems.show', sys.id);
    }

    return sys.entry_url;
};

/* Хажуугийн цэсний харандаа — жижиг цонхоор нэвтрэх тохиргоо. */
const credentialSystem = ref(null);
const credentialOpen = ref(false);

const openSystemSettings = (sys) => {
    sidebarOpen.value = false;
    hideNavTip();
    credentialSystem.value = sys;
    credentialOpen.value = true;
};

const onLinkedSystemClick = (sys, event) => {
    sidebarOpen.value = false;

    if (! sys.requires_login) {
        return;
    }

    /*
     * Мэдээлэл хадгалаагүй бол шинэ таб нээхгүй — энд нь бөглүүлнэ.
     * (Үгүй бол дарах тутамд хоосон шинэ таб нээгдэж, «үсэрдэггүй»
     * мэт санагддаг.)
     *
     * Бусад тохиолдолд саатуулахгүй — систем нь шууд нээгдэнэ.
     */
    if (! sys.has_credential) {
        event.preventDefault();
        openSystemSettings(sys);
    }
};
</script>

<template>
    <div class="min-h-screen bg-slate-100 dark:bg-slate-950">
        <Head v-if="title" :title="title" />
        <aside
            class="fixed inset-y-0 left-0 z-[60] flex flex-col border-r border-slate-200/80 bg-white shadow-soft transition-[width,transform] duration-200 ease-out dark:border-slate-800 dark:bg-slate-900 lg:translate-x-0"
            :class="[
                sidebarOpen ? 'translate-x-0' : '-translate-x-full',
                navCollapsed ? 'w-[17.5rem] lg:w-[4.25rem]' : 'w-[17.5rem]',
                sidebarCollapsed && ! navCollapsed ? 'lg:shadow-2xl' : '',
            ]"
            @mouseenter="onSidebarEnter"
            @mouseleave="onSidebarLeave"
        >
            <div
                class="relative flex h-[4.5rem] shrink-0 items-center border-b border-slate-100 dark:border-slate-800"
                :class="navCollapsed ? 'lg:justify-center lg:px-2' : 'gap-1 px-3'"
            >
                <Link
                    :href="route('dept.dashboard')"
                    class="flex min-w-0 flex-1 items-center gap-3 rounded-xl px-2 py-2 transition hover:bg-slate-50 dark:hover:bg-slate-800"
                    :class="navCollapsed ? 'lg:flex-none lg:justify-center lg:px-2' : ''"
                    :title="navCollapsed ? 'manage дотоод систем' : undefined"
                >
                    <span class="relative shrink-0">
                        <StateEmblem class="h-10 w-10" />
                        <!-- Шинэ жилийн малгай — логоны зүүн дээд буланд. -->
                        <SantaHat v-if="season.hat.value" />
                    </span>
                    <div
                        class="min-w-0 leading-tight"
                        :class="navCollapsed ? 'lg:hidden' : ''"
                    >
                        <div class="truncate text-sm font-bold tracking-tight text-brand-navy-800 dark:text-brand-navy-300">manage</div>
                        <div class="text-[11px] font-medium tracking-wide text-slate-500 dark:text-slate-400">дотоод систем</div>
                    </div>
                </Link>

                <button
                    type="button"
                    class="hidden h-9 w-9 shrink-0 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-brand-navy-700 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-brand-navy-300 lg:inline-flex"
                    :class="navCollapsed ? 'lg:absolute lg:-right-3 lg:top-[1.15rem] lg:z-50 lg:border lg:border-slate-200 lg:bg-white lg:shadow-sm dark:lg:border-slate-700 dark:lg:bg-slate-900' : ''"
                    :title="sidebarCollapsed ? 'Цэс нээх' : 'Цэс хураах'"
                    :aria-label="sidebarCollapsed ? 'Цэс нээх' : 'Цэс хураах'"
                    @click="toggleSidebarCollapse"
                >
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24">
                        <path :d="sidebarCollapsed ? iconPaths.chevronRight : iconPaths.chevronLeft" />
                    </svg>
                </button>
            </div>

            <nav
                class="flex-1 space-y-px overflow-y-auto p-3"
                :class="navCollapsed ? 'lg:px-2' : ''"
            >
                <template v-for="block in sidebarBlocks" :key="block.type === 'linked-systems' ? 'linked-systems' : block.group.key">
                    <template v-if="block.type === 'linked-systems'">
                        <button
                            type="button"
                            class="ui-section-label"
                            :class="navCollapsed ? 'lg:mx-auto lg:!mt-3 lg:h-px lg:w-6 lg:overflow-hidden lg:bg-slate-200 lg:p-0 lg:text-[0px]' : ''"
                            :aria-expanded="isGroupOpen('linked-systems')"
                            @click="toggleGroup('linked-systems')"
                        >
                            Холбосон системүүд
                            <svg
                                class="ui-section-label__chevron"
                                :class="[isGroupOpen('linked-systems') ? '' : '-rotate-90', navCollapsed ? 'lg:hidden' : '']"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2.5"
                                viewBox="0 0 24 24"
                                aria-hidden="true"
                            >
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6" />
                            </svg>
                        </button>
                        <div
                            v-for="sys in linkedSystems"
                            v-show="isGroupOpen('linked-systems')"
                            :key="'sys-'+sys.id"
                            class="group/sys relative flex items-center"
                        >
                            <!-- Нэр дээр дарахад тухайн систем рүү шууд нэвтэрнэ -->
                            <a
                                :href="linkedSystemOpenUrl(sys)"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="ui-nav-link relative min-w-0 flex-1"
                                :class="navCollapsed ? 'lg:justify-center lg:px-0' : 'pr-9'"
                                @click="onLinkedSystemClick(sys, $event)"
                                @mouseenter="showNavTip($event, sys.name)"
                                @mouseleave="hideNavTip"
                                @focus="showNavTip($event, sys.name)"
                                @blur="hideNavTip"
                            >
                                <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24">
                                    <path :d="iconPaths.globe" />
                                </svg>
                                <span class="min-w-0 flex-1 truncate" :class="navCollapsed ? 'lg:hidden' : ''">{{ sys.name }}</span>
                            </a>

                            <!-- Засах — нэвтрэх нэр, нууц үгийн тохиргоо -->
                            <button
                                v-if="! navCollapsed"
                                type="button"
                                class="absolute right-1.5 rounded-lg p-1.5 text-slate-400 opacity-0 transition hover:bg-slate-100 hover:text-brand-navy-700 focus:opacity-100 group-hover/sys:opacity-100 dark:hover:bg-slate-800 dark:hover:text-brand-navy-300"
                                :title="sys.name + ' — нэвтрэх тохиргоо'"
                                @click.stop.prevent="openSystemSettings(sys)"
                                @mouseenter="showNavTip($event, 'Нэвтрэх тохиргоо')"
                                @mouseleave="hideNavTip"
                            >
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24">
                                    <path :d="iconPaths.pencil" />
                                </svg>
                            </button>
                        </div>
                    </template>
                    <template v-else>
                        <button
                            type="button"
                            class="ui-section-label"
                            :class="navCollapsed ? 'lg:mx-auto lg:!mt-3 lg:h-px lg:w-6 lg:overflow-hidden lg:bg-slate-200 lg:p-0 lg:text-[0px]' : ''"
                            :aria-expanded="isGroupOpen(block.group.key)"
                            @click="toggleGroup(block.group.key)"
                        >
                            {{ block.group.label }}
                            <svg
                                class="ui-section-label__chevron"
                                :class="[isGroupOpen(block.group.key) ? '' : '-rotate-90', navCollapsed ? 'lg:hidden' : '']"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2.5"
                                viewBox="0 0 24 24"
                                aria-hidden="true"
                            >
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6" />
                            </svg>
                        </button>
                        <Link
                            v-for="item in block.group.items"
                            v-show="isGroupOpen(block.group.key)"
                            :key="item.key"
                            :href="route(item.route)"
                            class="ui-nav-link relative"
                            :class="[
                                isCurrent(item.route) ? 'ui-nav-link-active' : '',
                                navCollapsed ? 'lg:justify-center lg:px-0' : '',
                            ]"
                            @mouseenter="showNavTip($event, item.label + (badgeFor(item.key) ? ` (${badgeFor(item.key)})` : ''))"
                            @mouseleave="hideNavTip"
                            @focus="showNavTip($event, item.label + (badgeFor(item.key) ? ` (${badgeFor(item.key)})` : ''))"
                            @blur="hideNavTip"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24">
                                <path :d="iconPaths[item.icon] || iconPaths.clipboard" />
                            </svg>
                            <span class="min-w-0 flex-1 truncate" :class="navCollapsed ? 'lg:hidden' : ''">{{ item.label }}</span>
                            <span
                                v-if="badgeFor(item.key)"
                                class="shrink-0 rounded-full px-1.5 py-0.5 text-[10px] font-bold leading-none tabular-nums"
                                :class="[
                                    isCurrent(item.route)
                                        ? 'bg-white/25 text-white'
                                        : 'bg-brand-orange-500 text-white',
                                    navCollapsed ? 'lg:absolute lg:right-1 lg:top-1 lg:min-w-[1.1rem] lg:px-1 lg:text-center' : '',
                                ]"
                            >
                                {{ badgeLabel(badgeFor(item.key)) }}
                            </span>
                        </Link>
                    </template>
                </template>
            </nav>


            <div
                class="space-y-px border-t border-slate-100 p-3 dark:border-slate-800"
                :class="navCollapsed ? 'lg:px-2' : ''"
            >
                <Link
                    v-if="user.is_admin"
                    :href="route('admin.users.index')"
                    class="ui-nav-link"
                    :class="[
                        isCurrent('admin.users.*') ? 'ui-nav-link-active' : '',
                        navCollapsed ? 'lg:justify-center lg:px-0' : '',
                    ]"
                    @mouseenter="showNavTip($event, 'Хандах эрх')"
                    @mouseleave="hideNavTip"
                    @focus="showNavTip($event, 'Хандах эрх')"
                    @blur="hideNavTip"
                >
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path :d="iconPaths.users" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <span :class="navCollapsed ? 'lg:hidden' : ''">Хандах эрх</span>
                </Link>

                <Link
                    v-if="user.is_admin"
                    :href="route('admin.systems.index')"
                    class="ui-nav-link"
                    :class="[
                        isCurrent('admin.systems.*') ? 'ui-nav-link-active' : '',
                        navCollapsed ? 'lg:justify-center lg:px-0' : '',
                    ]"
                    @mouseenter="showNavTip($event, 'Системийн тохиргоо')"
                    @mouseleave="hideNavTip"
                    @focus="showNavTip($event, 'Системийн тохиргоо')"
                    @blur="hideNavTip"
                >
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path :d="iconPaths.settings" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <span :class="navCollapsed ? 'lg:hidden' : ''">Системийн тохиргоо</span>
                </Link>

                <Link
                    v-if="user.is_admin"
                    :href="route('admin.database.index')"
                    class="ui-nav-link"
                    :class="[
                        isCurrent('admin.database.*') ? 'ui-nav-link-active' : '',
                        navCollapsed ? 'lg:justify-center lg:px-0' : '',
                    ]"
                    @mouseenter="showNavTip($event, 'Өгөгдлийн сан')"
                    @mouseleave="hideNavTip"
                    @focus="showNavTip($event, 'Өгөгдлийн сан')"
                    @blur="hideNavTip"
                >
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path :d="iconPaths.archive" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <span :class="navCollapsed ? 'lg:hidden' : ''">Өгөгдлийн сан</span>
                </Link>

                <div
                    class="flex items-center justify-center gap-2 px-2 pt-2"
                    :class="navCollapsed ? 'lg:hidden' : ''"
                >
                    <span class="h-px flex-1 bg-slate-100 dark:bg-slate-800" />
                    <OrnamentMark class="h-2.5 w-6 text-brand-orange-500" />
                    <span class="h-px flex-1 bg-slate-100 dark:bg-slate-800" />
                </div>
            </div>
        </aside>

        <div v-if="sidebarOpen" class="fixed inset-0 z-[55] bg-brand-navy-950/40 backdrop-blur-[2px] lg:hidden" @click="sidebarOpen = false" />

        <Teleport to="body">
            <div
                v-if="navTip.show && navCollapsed"
                class="pointer-events-none fixed z-[100] hidden -translate-y-1/2 whitespace-nowrap rounded-md bg-brand-navy-800 px-2.5 py-1.5 text-xs font-medium text-white shadow-lg lg:block"
                :style="{ left: `${navTip.x}px`, top: `${navTip.y}px` }"
            >
                {{ navTip.text }}
            </div>
        </Teleport>

        <div
            class="flex min-h-dvh flex-col transition-[padding] duration-200 ease-out"
            :class="[
                sidebarCollapsed ? 'lg:pl-[4.25rem]' : 'lg:pl-[17.5rem]',
                aiOpen ? 'xl:pr-[24rem]' : '',
            ]"
        >
            <header class="sticky top-0 z-20 flex h-[4.5rem] items-center gap-2 border-b border-slate-200/80 bg-white/90 px-3 backdrop-blur-md dark:border-slate-800 dark:bg-slate-900/90 sm:gap-4 sm:px-6">
                <button class="shrink-0 rounded-xl p-2 text-brand-navy-700 hover:bg-slate-100 dark:text-brand-navy-300 dark:hover:bg-slate-800 lg:hidden" @click="sidebarOpen = !sidebarOpen">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24">
                        <path :d="sidebarOpen ? iconPaths.close : iconPaths.menu" />
                    </svg>
                </button>

                <div class="min-w-0 flex-1">
                    <h1 class="text-sm font-bold leading-tight tracking-tight text-brand-navy-800 dark:text-brand-navy-200 sm:text-base sm:leading-snug">
                        <slot name="header">
                            <template v-if="title === 'Албан хаагчийн самбар'">
                                <span class="block sm:inline">Албан хаагчийн</span>
                                <span class="block sm:inline sm:before:content-['\00a0']">самбар</span>
                            </template>
                            <template v-else>{{ title || 'manage' }}</template>
                        </slot>
                    </h1>
                </div>

                <!-- Бичсэн үгээр холбогдох цэс, бүртгэл рүү үсэрнэ. -->
                <QuickJump ref="quickJump" class="ml-3" :placeholder="jumpPlaceholder" />

                <div class="ml-auto flex shrink-0 items-center gap-1 sm:gap-2">
                    <QrScanButton />
                    <NotificationBell />

                    <button
                        v-if="page.props.aiAssistant?.available"
                        type="button"
                        class="relative flex h-10 w-10 items-center justify-center rounded-xl border shadow-sm transition"
                        :class="aiOpen
                            ? 'border-brand-navy-600 bg-brand-navy-600 text-white'
                            : 'border-slate-200 bg-white text-brand-navy-700 hover:border-brand-navy-200 hover:bg-brand-navy-50 dark:border-slate-700 dark:bg-slate-800 dark:text-brand-navy-300 dark:hover:border-brand-navy-700 dark:hover:bg-slate-700'"
                        :title="page.props.aiAssistant?.name || 'Manage AI'"
                        :aria-label="page.props.aiAssistant?.name || 'Manage AI'"
                        :aria-pressed="aiOpen"
                        @click="toggleAiPanel()"
                    >
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24" aria-hidden="true">
                            <path
                                d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9L12 3z"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                            />
                            <path
                                d="M19 15l.8 2 2 .8-2 .8-.8 2-.8-2-2-.8 2-.8.8-2z"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                            />
                        </svg>
                    </button>

                    <AppInstallMenu />

                    <!-- Шинэ жилийн чимэглэл — хэрэглэгч бүр өөртөө тохируулна. -->
                    <Dropdown v-if="season.active.value" align="right" width="72" content-classes="bg-white dark:bg-slate-800">
                        <template #trigger>
                            <button
                                type="button"
                                class="flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 bg-white text-brand-navy-500 shadow-sm transition hover:border-brand-navy-200 hover:bg-brand-navy-50 hover:text-brand-navy-700 dark:border-slate-700 dark:bg-slate-800 dark:text-brand-navy-300 dark:hover:border-brand-navy-700 dark:hover:bg-slate-700"
                                title="Шинэ жилийн чимэглэл"
                                aria-label="Шинэ жилийн чимэглэл"
                            >
                                <span class="text-lg leading-none">❄</span>
                            </button>
                        </template>

                        <template #content>
                            <div class="ui-season-menu">
                                <p class="ui-season-menu__title">Шинэ жилийн чимэглэл</p>

                                <p class="ui-season-menu__label">Ирмэгийн чимэглэл</p>
                                <div class="ui-season-menu__grid">
                                    <button
                                        v-for="item in seasonTrims"
                                        :key="item.value"
                                        type="button"
                                        class="ui-season-tile"
                                        :class="season.trim.value === item.value ? 'ui-season-tile--on' : ''"
                                        :title="item.label"
                                        :aria-label="item.label"
                                        :aria-pressed="season.trim.value === item.value"
                                        @click="season.trimPref.value = item.value"
                                    >
                                        <SeasonTrimIcon :name="item.value" />
                                    </button>
                                </div>
                                <p class="ui-season-menu__hint">{{ seasonTrimLabel }}</p>

                                <div class="ui-season-menu__rows">
                                    <button
                                        type="button"
                                        class="ui-season-row"
                                        :class="season.snow.value ? 'ui-season-row--on' : ''"
                                        :aria-pressed="season.snow.value"
                                        @click="season.snowPref.value = ! season.snow.value"
                                    >
                                        <span class="ui-season-row__icon">❄</span>
                                        <span class="ui-season-row__text">Цас</span>
                                        <span class="ui-season-switch" />
                                    </button>

                                    <button
                                        type="button"
                                        class="ui-season-row"
                                        :class="season.hat.value ? 'ui-season-row--on' : ''"
                                        :aria-pressed="season.hat.value"
                                        @click="season.hatPref.value = ! season.hat.value"
                                    >
                                        <span class="ui-season-row__icon">🎅</span>
                                        <span class="ui-season-row__text">Логоны малгай</span>
                                        <span class="ui-season-switch" />
                                    </button>

                                    <button
                                        type="button"
                                        class="ui-season-row"
                                        :class="season.greeting.value ? 'ui-season-row--on' : ''"
                                        :aria-pressed="season.greeting.value !== ''"
                                        @click="season.greetingPref.value = season.greeting.value === ''"
                                    >
                                        <span class="ui-season-row__icon">🎄</span>
                                        <span class="ui-season-row__text">Мэндчилгээ</span>
                                        <span class="ui-season-switch" />
                                    </button>

                                    <button
                                        v-if="season.own.music !== undefined || page.props.seasonal?.music"
                                        type="button"
                                        class="ui-season-row"
                                        :class="season.music.value ? 'ui-season-row--on' : ''"
                                        :aria-pressed="season.music.value !== ''"
                                        @click="season.musicPref.value = season.music.value === ''"
                                    >
                                        <span class="ui-season-row__icon">🎵</span>
                                        <span class="ui-season-row__text">Дуу</span>
                                        <span class="ui-season-switch" />
                                    </button>
                                </div>

                                <button
                                    type="button"
                                    class="ui-season-menu__reset"
                                    :disabled="! season.customized.value"
                                    @click="season.reset()"
                                >
                                    Ерөнхий тохиргоо руу буцаах
                                </button>
                            </div>
                        </template>
                    </Dropdown>

                    <!-- Загвар ба өнгө — хэрэглэгч бүр өөртөө тохируулна. -->
                    <Dropdown align="right" width="64" content-classes="bg-white dark:bg-slate-800">
                        <template #trigger>
                            <button
                                type="button"
                                class="flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-500 shadow-sm transition hover:border-brand-navy-200 hover:bg-brand-navy-50 hover:text-brand-navy-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-400 dark:hover:border-brand-navy-700 dark:hover:bg-slate-700 dark:hover:text-brand-navy-200"
                                :title="`Загвар: ${themeLabel}, өнгө: ${accentLabel}`"
                                :aria-label="`Загвар: ${themeLabel}, өнгө: ${accentLabel}`"
                            >
                                <svg v-if="themeMode === 'light'" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path :d="iconPaths.sun" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                                <svg v-else-if="themeMode === 'dark'" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path :d="iconPaths.moon" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                                <svg v-else class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path :d="iconPaths.monitor" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                            </button>
                        </template>

                        <template #content>
                            <div class="ui-season-menu">
                                <p class="ui-season-menu__title">Харагдах байдал</p>

                                <p class="ui-season-menu__label">Загвар</p>
                                <div class="ui-season-menu__grid ui-season-menu__grid--three">
                                    <button
                                        v-for="item in THEME_MODES"
                                        :key="item.id"
                                        type="button"
                                        class="ui-season-tile"
                                        :class="themeMode === item.id ? 'ui-season-tile--on' : ''"
                                        :title="item.label"
                                        :aria-label="item.label"
                                        :aria-pressed="themeMode === item.id"
                                        @click="themeMode = item.id"
                                    >
                                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24">
                                            <path :d="iconPaths[item.icon]" stroke-linecap="round" stroke-linejoin="round" />
                                        </svg>
                                    </button>
                                </div>
                                <p class="ui-season-menu__hint">{{ themeLabel }}</p>

                                <p class="ui-season-menu__label">Өнгө</p>
                                <div class="ui-season-menu__grid ui-season-menu__grid--three">
                                    <button
                                        v-for="item in accents"
                                        :key="item.id"
                                        type="button"
                                        class="ui-season-tile ui-accent-tile"
                                        :class="accent === item.id ? 'ui-season-tile--on' : ''"
                                        :title="item.label"
                                        :aria-label="item.label"
                                        :aria-pressed="accent === item.id"
                                        @click="chooseAccent(item.id)"
                                    >
                                        <span class="ui-accent-dot" :style="{ '--dot-primary': item.primary, '--dot-accent': item.accent }" />
                                    </button>
                                </div>
                                <p class="ui-season-menu__hint">{{ accentLabel }}</p>
                            </div>
                        </template>
                    </Dropdown>

                    <Dropdown align="right" width="48">
                        <template #trigger>
                            <button class="flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-sm text-slate-700 shadow-sm transition hover:border-brand-navy-200 hover:bg-brand-navy-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:border-brand-navy-700 dark:hover:bg-slate-700">
                                <span class="flex h-8 w-8 items-center justify-center rounded-full bg-brand-navy-600 text-xs font-bold text-white">
                                    {{ user.name.charAt(0) }}
                                </span>
                                <span class="hidden font-medium sm:inline">{{ user.name }}</span>
                                <svg class="h-4 w-4 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path d="M6 9l6 6 6-6" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                            </button>
                        </template>
                        <template #content>
                            <DropdownLink :href="route('profile.edit')">Профайл</DropdownLink>

                            <button
                                type="button"
                                class="block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 transition duration-150 ease-in-out hover:bg-gray-100 focus:bg-gray-100 focus:outline-none disabled:opacity-60 dark:text-slate-200 dark:hover:bg-slate-700 dark:focus:bg-slate-700"
                                :disabled="refreshing"
                                title="Кэшийг цэвэрлээд хуудсыг шинээр ачаална"
                                @click="hardRefresh"
                            >
                                {{ refreshing ? 'Шинэчилж байна…' : 'Бүрэн шинэчлэх' }}
                            </button>

                            <DropdownLink :href="route('logout')" method="post" as="button">Гарах</DropdownLink>
                        </template>
                    </Dropdown>
                </div>
            </header>

            <main class="relative flex min-h-0 flex-1 flex-col p-3 sm:p-4 lg:p-5">
                <slot />

                <Transition name="ui-fade">
                    <SectionLoader v-if="sectionLoading" />
                </Transition>
            </main>
        </div>

        <AiPanel
            v-if="page.props.aiAssistant?.available"
            :open="aiOpen"
            :name="page.props.aiAssistant?.name || 'Manage AI'"
            :href="page.props.aiAssistant?.href || '/ai'"
            @close="toggleAiPanel(false)"
        />

        <AppLockGate />

        <SystemCredentialModal
            :show="credentialOpen"
            :system="credentialSystem"
            @close="credentialOpen = false"
        />

        <!-- Шинэ жилийн чимэглэл — ажлын хэсэгт саад болохгүй. -->
        <SeasonalDecor
            v-if="season.active.value"
            :snow="season.snow.value"
            :trim="season.trim.value"
            :greeting="season.greeting.value"
        />

        <!-- Шинэ жилийн дуу — хуудас солиход тасрахгүй. -->
        <SeasonalMusic v-if="season.active.value" :video="season.music.value" />

        <!-- Тайлбарыг хулганы дээд талд гаргана. -->
        <HoverTip />
    </div>
</template>
