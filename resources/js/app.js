import '../css/app.css';
import './bootstrap';

import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import { isMobileDevice } from './utils/mobileClient';
import {
    bindInstallPrompt,
    isStandalonePwa,
    markPwaInstalled,
    registerServiceWorker,
} from './utils/pwaClient';

const appName = 'manage дотоод систем';

/**
 * Шинэчлэлтийн дараа хуучин хуудсыг өөрөө сэргээнэ.
 *
 * Хуудас бүр өөрийн JS хэсэгтэй бөгөөд нэр нь агуулгаараа тодорхойлогддог.
 * Шинэчлэлт гармагц нэр нь өөрчлөгддөг тул удаан нээлттэй байсан цонх
 * шинэ цэс рүү орох гэхэд хуучин нэрээр файл хайж олдоггүй. Алдаа нь
 * чимээгүй тул хэрэглэгчид «дарахад юу ч болохгүй» гэж харагддаг.
 *
 * Ийм тохиолдолд хуудсыг шинэ хувилбараар нь дахин ачаална. Хаяг
 * хэвээрээ үлддэг тул сонгосон хайлт, он алдагдахгүй.
 */
const RELOAD_MARK = 'build_reload_at';

const reloadForNewBuild = () => {
    let last = 0;

    try {
        last = Number(sessionStorage.getItem(RELOAD_MARK) || 0);
    } catch {
        last = 0;
    }

    // Сервер нь үнэхээр эвдэрсэн бол дахин ачаалах гогцоонд орохгүй.
    if (Date.now() - last < 30_000) {
        return;
    }

    try {
        sessionStorage.setItem(RELOAD_MARK, String(Date.now()));
    } catch {
        // Хувийн цонхонд бичиж чадахгүй — дахин ачаалахад саад болохгүй.
    }

    window.location.reload();
};

// Vite нь урьдчилан татах алдааг эндээс мэдэгддэг.
window.addEventListener('vite:preloadError', (event) => {
    event.preventDefault();
    reloadForNewBuild();
});

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue'),
        ).catch((error) => {
            reloadForNewBuild();

            throw error;
        }),
    setup({ el, App, props, plugin }) {
        return createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .mount(el);
    },
    progress: {
        color: '#4B5563',
    },
});

router.on('invalid', (event) => {
    if (event.detail?.response?.status !== 419) {
        return;
    }

    event.preventDefault();

    const last = Number(sessionStorage.getItem('csrf_reload_at') || 0);
    if (Date.now() - last < 8000) {
        return;
    }

    sessionStorage.setItem('csrf_reload_at', String(Date.now()));
    window.location.reload();
});

/**
 * Шинэ deploy гармагц апп өөрөө шинэчлэгдэнэ.
 *
 * Апп удаан нээлттэй хэвээр байвал ачаалагдсан хуучин JS ажилласаар байдаг тул
 * сервер рүү буцаж ирэх бүрд нэг хөнгөн Inertia хүсэлт илгээнэ. Asset хувилбар
 * зөрсөн байвал Inertia өөрөө бүтэн reload хийж шинэ хувилбарыг татна.
 */
let lastVersionCheck = Date.now();

const checkForNewVersion = () => {
    if (document.hidden) {
        return;
    }

    // Дэлгэц асаах бүрт биш — минутад нэгээс олонгүй.
    if (Date.now() - lastVersionCheck < 60_000) {
        return;
    }

    lastVersionCheck = Date.now();

    router.reload({ only: ['vault'] });
};

document.addEventListener('visibilitychange', checkForNewVersion);
window.addEventListener('focus', checkForNewVersion);

// Утсан дээр PWA service worker — push, offline, апп суулгалт.
if (isStandalonePwa()) {
    markPwaInstalled();
}

if (isMobileDevice() && 'serviceWorker' in navigator) {
    bindInstallPrompt();
    window.addEventListener('load', () => {
        registerServiceWorker().catch(() => {});
    });
}
