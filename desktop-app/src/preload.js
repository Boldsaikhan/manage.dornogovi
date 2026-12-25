/**
 * Бүх табын preload.
 *
 * Нэг таб нь системээс эхлээд холбосон систем рүү шилждэг тул preload-ыг
 * хуудас бүрт нь ачаалж, тухайн хостоос хамаарч ажиллана:
 *
 *   - системийн хуудас → `window.manageDesktop` гүүрийг нээнэ,
 *   - бусад хост       → хадгалагдсан нэвтрэх мэдээллээр маягтыг бөглөнө.
 */

const { contextBridge, ipcRenderer } = require('electron');
const { runAutofill } = require('./autofill.js');
const { runDanAutofill } = require('./dan-autofill.js');

/** Үндсэн процессоос дамжуулсан системийн хост. */
const siteHost = (process.argv.find((arg) => arg.startsWith('--md-site-host=')) || '')
    .replace('--md-site-host=', '');

const onSite = () => siteHost !== '' && location.host === siteHost;

/**
 * «Нэвтэрсэн байна» гэсэн мэдэгдэл гарсан эсэх.
 *
 * Нэг нэвтрэлтийн системээр хэд хэдэн систем рүү ордог тул хоёр дахь
 * удаагаа нэвтрэх хуудас руу орвол маягтын оронд ийм мэдэгдэл гардаг.
 */
const alreadySignedIn = () => {
    if (document.querySelector('input[type="password"]')) {
        return false;
    }

    const body = (document.body?.innerText ?? '').replace(/\s+/g, ' ');

    return /нэвтэрсэн байна|already (logged|signed) in/i.test(body);
};

/*
 * Гүүрийг ЗӨВХӨН системийн хуудсанд нээнэ.
 *
 * Гадны сайт энэ API-г огт харахгүй — тэгж байж гуравдагч хуудас
 * програмын үйлдлийг дуудах боломжгүй болно.
 */
if (onSite()) {
    contextBridge.exposeInMainWorld('manageDesktop', {
        version: process.argv.find((arg) => arg.startsWith('--md-version='))?.replace('--md-version=', '') || '1.0.0',

        /** @param {{host: string, username: string, password: string, remember?: boolean}} payload */
        autoLogin: (payload) => ipcRenderer.invoke('md:store', payload),

        openExternal: (url) => ipcRenderer.invoke('md:external', url),

        /**
         * Холбосон системүүдээ хавчуурга болгон харуулна.
         *
         * @param {Array<{name: string, url: string, icon?: string}>} list
         */
        setBookmarks: (list) => ipcRenderer.invoke('md:bookmarks', list),
    });
}

window.addEventListener('DOMContentLoaded', async () => {
    if (onSite()) {
        // Хуудас нь програм дотор ажиллаж байгаагаа мэдэхийн тулд.
        document.documentElement.dataset.mdDesktop = '1';

        return;
    }

    try {
        const credential = await ipcRenderer.invoke('md:take', location.host);

        if (credential) {
            /*
             * Нэвтрэлтийн систем «Нэвтэрсэн байна» гэж зогсоовол маягт
             * байхгүй — энэ үед тухайн системийнхээ хуудас руу үргэлжилнэ.
             */
            const goHome = () => {
                if (! alreadySignedIn() || ! credential.home) {
                    return false;
                }

                ipcRenderer.invoke('md:used', location.host);
                location.replace(credential.home);

                return true;
            };

            if (goHome()) {
                return;
            }

            // Мэдэгдэл нь хожуу зурагдаж магадгүй.
            setTimeout(goHome, 1500);
            setTimeout(goHome, 3500);

            // Бөглөгдсөн хойно нь санах ойгоос устгана.
            const options = { onFilled: () => ipcRenderer.invoke('md:used', location.host) };

            if (credential.mode === 'dan') {
                runDanAutofill(credential, {
                    ...options,
                    // Бодит товчлуурын үйлдэл — нэг тэмдэгтийн нүдэнд хэрэгтэй.
                    typeKeys: (text) => ipcRenderer.invoke('md:type', text),
                    log: (message) => ipcRenderer.invoke('md:log', message),
                });
            } else {
                runAutofill(credential, options);
            }
        }
    } catch {
        // Мэдээлэл алга — хэрэглэгч гараар нэвтэрнэ.
    }
});

/*
 * Нөөц зам: preload дуудагдахаас өмнө ачаалсан хуудас postMessage-ээр
 * илгээвэл мөн хүлээж авна.
 */
window.addEventListener('message', (event) => {
    if (! onSite() || event.source !== window || event.data?.type !== 'md-autologin') {
        return;
    }

    ipcRenderer.invoke('md:store', event.data).then(() => {
        window.postMessage({ type: 'md-autologin-ready' }, window.location.origin);
    });
});
