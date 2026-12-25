/**
 * Manage Dornogovi — Windows ширээний програм.
 *
 * Нэг цонхонд өөрийн табын мөртэй: эхний таб нь систем, «Холбосон
 * системүүд» дээр дарахад тус бүр шинэ таб болж нээгдэнэ. Нэвтрэх
 * мэдээллийг зорилтот сайтын маягтад автоматаар бөглөнө — мэдээлэл нь
 * зөвхөн програмын санах ойд байх бөгөөд дискэнд бичигдэхгүй.
 */

const {
    app,
    BaseWindow,
    WebContentsView,
    Menu,
    clipboard,
    ipcMain,
    nativeTheme,
    shell,
    session,
} = require('electron');
const fs = require('node:fs');
const path = require('node:path');
const { checkForUpdates, installPendingOnQuit, whenUpdateReady } = require('./updater');

/*
 * Chromium гуравдагч cookie/storage-ийг хуваадаг тул Keycloak (auth.itc.gov.mn)
 * → ДАН/OIDC → буцах үед AUTH_SESSION cookie олдохгүй («Cookie олдсонгүй»)
 * гэсэн алдаа гаргадаг. Идэвхжүүлэхээс ӨМНӨ унтраана.
 */
app.commandLine.appendSwitch('disable-features', 'ThirdPartyStoragePartitioning');

/**
 * Богино бүртгэл — нэвтрэлт болоогүй үед шалтгааныг олоход хэрэгтэй.
 *
 * Зөвхөн хост, үйлдлийн нэрийг бичнэ — нэр, нууц үг хэзээ ч бичигдэхгүй.
 * Байршил: %APPDATA%\Manage Dornogovi\manage-desktop.log
 */
const logLine = (message) => {
    try {
        fs.appendFileSync(
            path.join(app.getPath('userData'), 'manage-desktop.log'),
            `${new Date().toISOString()} ${message}\n`,
        );
    } catch {
        // Бичиж чадсангүй — ажиллагаанд нөлөөлөхгүй.
    }
};

const SITE_URL = process.env.MD_SITE_URL || 'https://manage.dornogovi.gov.mn';
const SITE_HOST = new URL(SITE_URL).host;

/**
 * Нэвтрэлтийн нэгдсэн систем / IdP хостууд.
 *
 * Эдгээр дээрх Set-Cookie-г SameSite=None; Secure болгож, IdP-ээс
 * буцах үед session cookie илгээгдэхгүй байхыг сэргийлнэ.
 */
const SSO_HOST_RE = /(^|\.)(auth\.itc\.gov\.mn|itc\.gov\.mn|dan\.gov\.mn|sso\.gov\.mn|login\.gov\.mn|e-mongolia\.mn)$/i;

const isSsoHost = (host) => SSO_HOST_RE.test(String(host || '').toLowerCase());

/** Set-Cookie толгойг OIDC-д аюулгүй байдлаар зөөлрүүлнэ. */
const softenSsoCookies = (ses) => {
    ses.webRequest.onHeadersReceived(
        {
            urls: [
                '*://auth.itc.gov.mn/*',
                '*://*.itc.gov.mn/*',
                '*://dan.gov.mn/*',
                '*://*.dan.gov.mn/*',
                '*://sso.gov.mn/*',
                '*://*.sso.gov.mn/*',
                '*://login.gov.mn/*',
                '*://*.login.gov.mn/*',
                '*://*.e-mongolia.mn/*',
            ],
        },
        (details, callback) => {
            const headers = { ...(details.responseHeaders || {}) };
            const key = Object.keys(headers).find((name) => name.toLowerCase() === 'set-cookie');

            if (! key) {
                callback({ responseHeaders: headers });

                return;
            }

            const rewritten = headers[key].map((cookie) => {
                let next = String(cookie)
                    .replace(/;\s*SameSite=(Strict|Lax|None)/gi, '')
                    .replace(/;\s*Secure/gi, '');

                return `${next}; SameSite=None; Secure`;
            });

            delete headers[key];
            headers['Set-Cookie'] = rewritten;

            callback({ responseHeaders: headers });
        },
    );
};

/**
 * Табын мөрийн өндөр (px).
 *
 * Хаягийн мөр байхаа больсон — холбоос нь хулгана аваачихад л хөвж
 * гарах тул толгой нь 74-өөс 42 болж намссан.
 */
const BASE_BAR_HEIGHT = 42;

/** Хавчуургын мөрийн өндөр — холбосон систем байвал нэмэгдэнэ. */
const BOOKMARK_ROW_HEIGHT = 32;

/**
 * Холбосон системүүд — хавчуурга болж харагдана.
 *
 * Жагсаалтыг системийн хуудас өөрөө дамжуулна (`md:bookmarks`) тул
 * програмд хаягийг нь гараар бичих шаардлагагүй: админ шинэ систем
 * нэмэхэд хавчуурга нь өөрөө гарч ирнэ.
 *
 * @type {Array<{name: string, url: string, icon: string}>}
 */
let bookmarks = [];

/** Толгойн нийт өндөр — хавчуурга байгаа эсэхээс хамаарна. */
let barHeight = BASE_BAR_HEIGHT;

/**
 * Хост → нэвтрэх мэдээлэл.
 *
 * Зөвхөн санах ойд, програм хаагдахад устана.
 *
 * @type {Map<string, {username: string, password: string, source: string, at: number}>}
 */
const credentials = new Map();

/** Мэдээлэл 10 минутын дараа хүчингүй болно. */
const CREDENTIAL_TTL_MS = 10 * 60 * 1000;

const rememberCredential = (payload) => {
    const host = String(payload?.host || '').trim();

    if (host === '' || ! payload?.username) {
        return false;
    }

    credentials.set(host, {
        username: String(payload.username),
        password: String(payload.password ?? ''),
        // 'dan' бол ДАН-ы маягтыг өөр дараалалаар бөглөнө.
        mode: String(payload.mode ?? 'password'),
        // Аль хэдийн нэвтэрсэн бол энэ хаяг руу үргэлжилнэ.
        home: String(payload.home ?? ''),
        source: payload.remember ? 'remembered' : 'pending',
        at: Date.now(),
    });

    return true;
};

/**
 * Хостод тохирох түлхүүрийг олно.
 *
 * Зарим систем нэвтрэх хуудас руугаа өөр дэд домэйнээр шилждэг тул
 * яг таарахгүй бол «www.»-г хасаад, эцэст нь үндсэн домэйнээр нь тааруулна.
 */
const matchHost = (host) => {
    const clean = String(host || '').toLowerCase();

    if (clean === '') {
        return null;
    }

    if (credentials.has(clean)) {
        return clean;
    }

    const base = (value) => value.replace(/^www\./, '').split('.').slice(-2).join('.');
    const wanted = base(clean);

    for (const key of credentials.keys()) {
        if (base(key) === wanted) {
            return key;
        }
    }

    return null;
};

const takeCredential = (host) => {
    const key = matchHost(host);

    if (key === null) {
        return null;
    }

    const entry = credentials.get(key);

    if (Date.now() - entry.at > CREDENTIAL_TTL_MS) {
        credentials.delete(key);

        return null;
    }

    /*
     * Устгахгүй — нэвтрэх хуудас руу дахин шилжих, SPA дахин ачаалах
     * тохиолдолд мэдээлэл алга болчихдог байв. Маягт амжилттай
     * бөглөгдмөгц `md:used`-ээр, эс бөгөөс хугацаа дуусахад устана.
     */
    return {
        username: entry.username,
        password: entry.password,
        mode: entry.mode,
        home: entry.home,
        source: entry.source,
    };
};

/**
 * Зөвхөн веб хаяг зөвшөөрнө.
 *
 * file:, javascript: зэрэг схемээр дамжсан халдлагаас хамгаална.
 */
const isWebUrl = (url) => {
    try {
        const { protocol } = new URL(url);

        return protocol === 'https:' || protocol === 'http:';
    } catch {
        return false;
    }
};

const isSiteUrl = (url) => {
    try {
        return new URL(url).host === SITE_HOST;
    } catch {
        return false;
    }
};

/** @type {import('electron').BaseWindow|null} */
let win = null;

/** @type {import('electron').WebContentsView|null} */
let tabBar = null;

/** @type {Array<{id: number, view: import('electron').WebContentsView, title: string, home: boolean}>} */
const tabs = [];

let activeId = null;
let nextId = 1;

/** HTML Fullscreen API идэвхтэй таб — табын мөрийг нууж бүтэн цонх өгнө. */
let htmlFullscreenTabId = null;

const contentArea = () => {
    const { width, height } = win.getContentBounds();

    if (htmlFullscreenTabId != null) {
        return { x: 0, y: 0, width, height };
    }

    return {
        x: 0,
        y: barHeight,
        width,
        height: Math.max(0, height - barHeight),
    };
};

const layout = () => {
    if (! win || win.isDestroyed()) {
        return;
    }

    const { width, height } = win.getContentBounds();
    const fullscreen = htmlFullscreenTabId != null;

    if (tabBar && ! tabBar.webContents.isDestroyed()) {
        tabBar.setVisible(! fullscreen);
        tabBar.setBounds(fullscreen
            ? { x: 0, y: 0, width: 0, height: 0 }
            : { x: 0, y: 0, width, height: barHeight });
    }

    const area = contentArea();

    for (const tab of tabs) {
        if (fullscreen && tab.id !== htmlFullscreenTabId) {
            continue;
        }

        tab.view.setBounds(area);
    }
};

const activeTab = () => tabs.find((tab) => tab.id === activeId) ?? null;

/** Таб нь ухарч чадах эсэх (хуучин Electron дээр ч ажиллана). */
const canGoBack = (webContents) => {
    try {
        return webContents.navigationHistory.canGoBack();
    } catch {
        return false;
    }
};

/** Таб нь урагшилж чадах эсэх. */
const canGoForward = (webContents) => {
    try {
        return webContents.navigationHistory.canGoForward();
    } catch {
        return false;
    }
};

const sendState = () => {
    if (! tabBar || tabBar.webContents.isDestroyed()) {
        return;
    }

    const current = activeTab();

    tabBar.webContents.send('tabs:state', {
        tabs: tabs.map((tab) => ({
            id: tab.id,
            title: tab.title,
            active: tab.id === activeId,
            closable: ! tab.home,
            icon: tab.icon,
            // Хулгана аваачихад харуулах холбоос.
            url: tab.view.webContents.getURL(),
        })),
        canGoBack: current ? canGoBack(current.view.webContents) : false,
        canGoForward: current ? canGoForward(current.view.webContents) : false,
        url: current ? current.view.webContents.getURL() : '',
        bookmarks,
    });
};

const titleFor = (tab) => (tab.home ? 'Manage Dornogovi' : `${tab.title} — Manage Dornogovi`);

const activate = (id) => {
    const tab = tabs.find((item) => item.id === id);

    if (! tab) {
        return;
    }

    activeId = id;

    for (const item of tabs) {
        item.view.setVisible(item.id === id);
    }

    tab.view.webContents.focus();
    win.setTitle(titleFor(tab));
    sendState();
};

const closeTab = (id) => {
    const index = tabs.findIndex((tab) => tab.id === id);

    if (index < 0 || tabs[index].home) {
        return;
    }

    const [tab] = tabs.splice(index, 1);

    if (htmlFullscreenTabId === id) {
        htmlFullscreenTabId = null;
        layout();
    }

    win.contentView.removeChildView(tab.view);
    tab.view.webContents.close();

    if (activeId === id) {
        activate((tabs[index] ?? tabs[index - 1] ?? tabs[0]).id);
    } else {
        sendState();
    }
};

/**
 * Хулганы баруун товчны цэс.
 *
 * Хөтчийн цэсийг хассан тул хуулах, буулгах, буцах зэрэг энгийн үйлдлүүд
 * алга болсон байв.
 */
const openContextMenu = (webContents, params) => {
    const { editFlags } = params;
    const items = [];

    if (params.linkURL) {
        items.push(
            { label: 'Холбоосыг шинэ табд нээх', click: () => openInTab(params.linkURL) },
            { label: 'Холбоосыг хуулах', click: () => clipboard.writeText(params.linkURL) },
            { type: 'separator' },
        );
    }

    if (params.isEditable || params.selectionText) {
        items.push(
            { label: 'Таслах', role: 'cut', enabled: editFlags.canCut },
            { label: 'Хуулах', role: 'copy', enabled: editFlags.canCopy },
            { label: 'Буулгах', role: 'paste', enabled: editFlags.canPaste },
            { label: 'Бүгдийг сонгох', role: 'selectAll' },
            { type: 'separator' },
        );
    }

    items.push(
        { label: 'Буцах', enabled: canGoBack(webContents), click: () => webContents.navigationHistory.goBack() },
        { label: 'Урагшлах', enabled: canGoForward(webContents), click: () => webContents.navigationHistory.goForward() },
        { label: 'Дахин ачаалах', click: () => webContents.reload() },
        { type: 'separator' },
        { label: 'Хаягийг хуулах', click: () => clipboard.writeText(webContents.getURL()) },
        { label: 'Шалгах (DevTools)', click: () => webContents.openDevTools({ mode: 'detach' }) },
    );

    Menu.buildFromTemplate(items).popup({ window: win });
};

/** Табын доторх хуудсыг програмын дүрмээр хянана. */
const wire = (tab) => {
    const { webContents } = tab.view;

    webContents.on('context-menu', (event, params) => openContextMenu(webContents, params));

    webContents.on('page-title-updated', (event, title) => {
        event.preventDefault();
        tab.title = String(title || '').trim() || 'Шинэ таб';

        if (tab.id === activeId) {
            win.setTitle(titleFor(tab));
        }

        sendState();
    });

    webContents.on('page-favicon-updated', (event, icons) => {
        tab.icon = Array.isArray(icons) && icons.length > 0 ? icons[0] : null;
        sendState();
    });

    // Шинэ хаяг руу шилжихэд хуучин icon үлдэхгүй.
    webContents.on('did-start-navigation', (event, url, isInPlace, isMainFrame) => {
        if (isMainFrame && ! isInPlace) {
            tab.icon = null;
        }
    });

    webContents.on('did-navigate', sendState);
    webContents.on('did-navigate-in-page', sendState);

    /*
     * Сайтын «дэлгэц дүүрэн» товч (requestFullscreen) — WebContentsView
     * дотор табын мөр харагдаж үлддэг тул энд бүтэн цонх өгнө.
     */
    webContents.on('enter-html-full-screen', () => {
        htmlFullscreenTabId = tab.id;
        layout();
    });

    webContents.on('leave-html-full-screen', () => {
        if (htmlFullscreenTabId === tab.id) {
            htmlFullscreenTabId = null;
        }

        layout();
    });

    /*
     * Шинэ цонх нээх оролдлого.
     *
     * Keycloak/ДАН OIDC нь IdP-ээ window.open-оор нээхэд тусдаа таб руу
     * шилжүүлбэл AUTH_SESSION cookie болон state салдаг — «Cookie олдсонгүй»
     * гардаг. Тиймээс SSO хост руу ижил таб дээр үргэлжлүүлнэ.
     */
    webContents.setWindowOpenHandler(({ url }) => {
        if (! isWebUrl(url)) {
            return { action: 'deny' };
        }

        try {
            const targetHost = new URL(url).host;
            let currentHost = '';

            try {
                currentHost = new URL(webContents.getURL()).host;
            } catch {
                // Хуудас ачаалаагүй байж болно.
            }

            if (isSsoHost(targetHost) || isSsoHost(currentHost) || targetHost === currentHost) {
                webContents.loadURL(url);

                return { action: 'deny' };
            }
        } catch {
            return { action: 'deny' };
        }

        openInTab(url);

        return { action: 'deny' };
    });

    /*
     * Системийн табаас гадуур шилжих гэвэл шинэ таб нээнэ — тэгж байж
     * нэвтрэх маягтыг бөглөх preload ажиллана.
     */
    if (tab.home) {
        webContents.on('will-navigate', (event, url) => {
            if (isSiteUrl(url)) {
                return;
            }

            event.preventDefault();
            openInTab(url);
        });
    }

    // Ctrl+W — таб хаах, Ctrl+Tab — дараагийн таб.
    webContents.on('before-input-event', (event, input) => {
        if (input.type !== 'keyDown' || ! input.control) {
            return;
        }

        const key = String(input.key).toLowerCase();

        if (key === 'w') {
            event.preventDefault();
            closeTab(tab.id);
        } else if (key === 'tab') {
            event.preventDefault();
            const index = tabs.findIndex((item) => item.id === activeId);
            activate(tabs[(index + 1) % tabs.length].id);
        }
    });
};

const createTab = (url, { home = false } = {}) => {
    /*
     * Таб нь системээс эхлээд холбосон систем рүү шилжиж болох тул preload
     * нь нэг л файл — хуудас бүр дээр хостоосоо хамаарч ажиллана.
     */
    const view = new WebContentsView({
        webPreferences: {
            preload: path.join(__dirname, 'preload.js'),
            additionalArguments: [`--md-site-host=${SITE_HOST}`, `--md-version=${app.getVersion()}`],
            contextIsolation: true,
            nodeIntegration: false,
            sandbox: false,
        },
    });

    const tab = {
        id: nextId++,
        view,
        title: home ? 'Самбар' : 'Ачаалж байна…',
        home,
        icon: null,
        // Аль холбоосоор нээгдсэн — дахин дарвал ижил таб руугаа шилжинэ.
        openedWith: url,
    };

    tabs.push(tab);
    win.contentView.addChildView(view);
    view.setBounds(contentArea());
    view.setVisible(false);
    wire(tab);
    view.webContents.loadURL(url);
    activate(tab.id);

    return tab;
};

/** Нэг хостод нэг л таб — байвал түүн рүүгээ шилжинэ. */
const openInTab = (url) => {
    if (! win || win.isDestroyed()) {
        return;
    }

    // Веб биш хаягийг огт нээхгүй.
    if (! isWebUrl(url)) {
        logLine('нээхээс татгалзав: ' + String(url).slice(0, 80));

        return;
    }

    const host = new URL(url).host;

    const existing = tabs.find((tab) => {
        if (tab.home) {
            return false;
        }

        if (tab.openedWith === url) {
            return true;
        }

        try {
            return new URL(tab.view.webContents.getURL()).host === host;
        } catch {
            return false;
        }
    });

    if (existing) {
        existing.view.webContents.loadURL(url);
        activate(existing.id);

        return;
    }

    createTab(url);
};

const createMainWindow = () => {
    win = new BaseWindow({
        width: 1440,
        height: 900,
        minWidth: 1024,
        minHeight: 640,
        backgroundColor: '#164789',
        title: 'Manage Dornogovi',
        /*
         * Цагаан хүрээ биш — табын мөр нь цонхны толгой болно.
         * Windows-ийн багасгах/хаах товчнуудыг цэнхэр дэвсгэр дээр зурна.
         */
        titleBarStyle: 'hidden',
        titleBarOverlay: {
            color: '#164789',
            symbolColor: '#e4eef8',
            // Цонхны товчнууд зөвхөн дээд мөрөнд — хаягийн мөр доор нь.
            height: 44,
        },
    });

    tabBar = new WebContentsView({
        webPreferences: {
            preload: path.join(__dirname, 'preload-tabs.js'),
            contextIsolation: true,
            nodeIntegration: false,
        },
    });

    win.contentView.addChildView(tabBar);
    tabBar.webContents.loadFile(path.join(__dirname, 'tabs.html'));
    tabBar.webContents.on('did-finish-load', sendState);

    win.on('resize', layout);
    win.on('closed', () => {
        win = null;
        tabs.length = 0;
    });

    layout();
    createTab(SITE_URL, { home: true });

    return win;
};

// Нэг хувь нь л ажиллана — товчлол дахин дарахад байгаа цонх нь гарч ирнэ.
if (! app.requestSingleInstanceLock()) {
    app.quit();
} else {
    app.on('second-instance', () => {
        if (win && ! win.isDestroyed()) {
            if (win.isMinimized()) {
                win.restore();
            }

            win.focus();
        }
    });

    app.whenReady().then(() => {
        // Цонхны хүрээ цайвар — систем нь бараан байсан ч.
        nativeTheme.themeSource = 'light';

        // Хөтчийн цэс хэрэггүй — табын мөр нь хангалттай.
        Menu.setApplicationMenu(null);

        // Keycloak/ДАН session cookie IdP-ээс буцахад алдагдахаас сэргийлнэ.
        softenSsoCookies(session.defaultSession);

        // Сайтын өөрийн preload-оос бусдад хандах эрх өгөхгүй.
        /*
         * Камер, микрофон, байршил, мэдэгдэл зэргийг хаана. Зөвхөн
         * системийн өөрийн хуудсанд clipboard-ыг зөвшөөрнө.
         */
        session.defaultSession.setPermissionRequestHandler((webContents, permission, callback) => {
            // Дэлгэц дүүрэн — холбосон системүүдийн товч ажиллах ёстой.
            if (permission === 'fullscreen') {
                callback(true);

                return;
            }

            const fromSite = isSiteUrl(webContents.getURL());

            callback(fromSite && ['clipboard-read', 'clipboard-sanitized-write'].includes(permission));
        });

        session.defaultSession.setPermissionCheckHandler((webContents, permission) => {
            if (permission === 'fullscreen') {
                return true;
            }

            return isSiteUrl(webContents?.getURL() ?? '')
                && ['clipboard-read', 'clipboard-sanitized-write'].includes(permission);
        });

        /*
         * Бүх хуудсанд нэг мөр хамгаалалт: webview хавсаргахыг хаана,
         * веб биш хаяг руу шилжихийг зогсооно.
         */
        app.on('web-contents-created', (event, contents) => {
            contents.on('will-attach-webview', (attachEvent) => attachEvent.preventDefault());

            contents.on('will-navigate', (navEvent, url) => {
                if (! isWebUrl(url) && ! url.startsWith('file:')) {
                    navEvent.preventDefault();
                    logLine('шилжихээс татгалзав: ' + String(url).slice(0, 80));
                }
            });
        });

        createMainWindow();

        /*
         * Шинэ хувилбарыг хурдан авахын тулд ойр ойрхон шалгана.
         * Шалгалт нь ердөө жижиг JSON — сүлжээнд ачаалал өгөхгүй.
         * Шинэ хувилбар олдвол ардаа татаад л мэдэгдэнэ.
         */
        setTimeout(() => checkForUpdates(SITE_URL, { parent: win }), 8000);
        setInterval(() => checkForUpdates(SITE_URL, { parent: win }), 20 * 60 * 1000);

        // Шинэчлэлт бэлэн бол хувилбарын тэмдэг улбар шар болж анхааруулна.
        whenUpdateReady((version) => {
            tabBar?.webContents.send('tabs:update-ready', version);
        });

        app.on('activate', () => {
            if (! win || win.isDestroyed()) {
                createMainWindow();
            }
        });
    });

    /*
     * Татчихсан шинэчлэлт байвал програм хаагдах мөчид нь дуугүйхэн
     * суулгана — хэрэглэгч юу ч дарах шаардлагагүй, дараагийн удаа
     * шинэ хувилбараар нээгдэнэ.
     */
    app.on('before-quit', () => {
        installPendingOnQuit();
    });

    app.on('window-all-closed', () => {
        if (process.platform !== 'darwin') {
            app.quit();
        }
    });
}

// Платформоос ирсэн нэвтрэх мэдээллийг хадгална.
ipcMain.handle('md:store', (event, payload) => {
    // Зөвхөн системийн хуудас мэдээлэл өгч чадна.
    if (! isSiteUrl(event.sender.getURL())) {
        logLine('store: татгалзав (системийн хуудас биш)');

        return false;
    }

    const stored = rememberCredential(payload);

    logLine(`store: ${payload?.host || '?'} → ${stored ? 'хадгаллаа' : 'дутуу мэдээлэл'}`);

    return stored;
});

// Зорилтот сайтын preload мэдээллээ авна.
ipcMain.handle('md:take', (event, host) => {
    const credential = takeCredential(String(host || ''));

    logLine(`take: ${host} → ${credential ? 'өглөө' : 'мэдээлэл алга'}`);

    return credential;
});

// Маягт бөглөгдлөө — мэдээллийг санах ойгоос устгана.
ipcMain.handle('md:used', (event, host) => {
    const key = matchHost(String(host || ''));

    if (key !== null) {
        credentials.delete(key);
    }

    logLine(`used: ${host}`);

    return true;
});

// Гадаад холбоосыг системийн хөтчөөр нээнэ.
ipcMain.handle('md:external', (event, url) => {
    const target = String(url || '');

    // Зөвхөн системийн хуудас, зөвхөн веб хаяг.
    if (! isSiteUrl(event.sender.getURL()) || ! isWebUrl(target)) {
        logLine('гадаад холбоосыг татгалзав');

        return false;
    }

    shell.openExternal(target);

    return true;
});

/*
 * Жинхэнэ товчлуурын үйлдэл илгээнэ.
 *
 * Зарим маягтын нэг тэмдэгтийн нүд (регистрийн үсэг) нь зөвхөн бодит
 * гарын оролтыг хүлээн авдаг тул DOM-оор утга оноох нь ажиллахгүй.
 */
ipcMain.handle('md:type', (event, text) => {
    const chars = [...String(text ?? '')].slice(0, 32);

    for (const ch of chars) {
        event.sender.sendInputEvent({ type: 'keyDown', keyCode: ch });
        event.sender.sendInputEvent({ type: 'char', keyCode: ch });
        event.sender.sendInputEvent({ type: 'keyUp', keyCode: ch });
    }

    return true;
});

// Оношлох бүртгэл — зөвхөн маягтын бүтэц, нууц мэдээлэл бичигдэхгүй.
ipcMain.handle('md:log', (event, message) => {
    logLine('dan: ' + String(message ?? '').slice(0, 2000));

    return true;
});

// Табын мөрийн үйлдлүүд.
/**
 * Системийн хуудас холбосон системүүдээ дамжуулна.
 *
 * Зөвхөн системийн хуудас илгээж чадна — гадны сайт хуурамч хавчуурга
 * тавих боломжгүй. Хаяг бүрийг http/https эсэхийг нь шалгана.
 */
ipcMain.handle('md:bookmarks', (event, list) => {
    if (! isSiteUrl(event.sender.getURL())) {
        logLine('bookmarks: татгалзав (системийн хуудас биш)');

        return false;
    }

    const clean = (Array.isArray(list) ? list : [])
        .map((item) => ({
            name: String(item?.name ?? '').trim().slice(0, 40),
            url: String(item?.url ?? '').trim(),
            icon: String(item?.icon ?? '').trim(),
        }))
        .filter((item) => item.name !== '' && isWebUrl(item.url))
        .slice(0, 12);

    // Өөрчлөгдөөгүй бол дэмий дахин байрлуулахгүй.
    if (JSON.stringify(clean) === JSON.stringify(bookmarks)) {
        return true;
    }

    bookmarks = clean;
    barHeight = BASE_BAR_HEIGHT + (bookmarks.length ? BOOKMARK_ROW_HEIGHT : 0);
    logLine(`bookmarks: ${bookmarks.length} ширхэг`);
    layout();
    sendState();

    return true;
});

/**
 * Хавчуурга дарахад нээнэ — НЭГ систем НЭГ таб.
 *
 * ⚠️ Урьд нь табын одоогийн хаягтай тулгаж шалгадаг байв. Гэтэл нээсэн
 *    хаяг нь нэвтрэлтийн системүүд рүү дамжин өөрчлөгддөг тул ижил
 *    хавчуургыг дахин дарахад ХОЁР ДАХЬ таб нээгдэж байлаа. Нэг
 *    Keycloak дээр хоёр нэвтрэлт зэрэг явахад session cookie нь
 *    солигдож «Cookie олдсонгүй» гэж уначихдаг.
 */
ipcMain.on('tabs:open', (event, url) => {
    const target = String(url ?? '');

    if (! isWebUrl(target)) {
        return;
    }

    // Энэ хавчуургаар нээсэн таб аль хэдийн байна уу.
    const open = tabs.find((tab) => ! tab.home && tab.openedWith === target);

    if (! open) {
        /*
         * Өөр систем рүү нэвтрэлт яг явж байвал шинийг эхлүүлэхгүй.
         * Нэг Keycloak дээр хоёр нэвтрэлт зэрэг явбал хоёулаа уначихдаг.
         */
        const busy = tabs.find((tab) => {
            try {
                return isSsoHost(new URL(tab.view.webContents.getURL()).host)
                    && tab.view.webContents.isLoading();
            } catch {
                return false;
            }
        });

        if (busy) {
            activate(busy.id);
            tabBar?.webContents.send('tabs:notice', 'Эхлээд энэ нэвтрэлтээ дуусгана уу.');

            return;
        }

        createTab(target);

        return;
    }

    activate(open.id);

    const contents = open.view.webContents;

    // Ачаалж байгаа буюу нэвтрэлт дундуур бол тасалдуулахгүй.
    if (contents.isLoading()) {
        return;
    }

    let host = '';

    try {
        host = new URL(contents.getURL()).host;
    } catch {
        // Хаяггүй — дахин эхлүүлнэ.
    }

    /*
     * Зорьсон систем дээрээ хүрчихсэн бол зүгээр л тэр руу нь шилжинэ.
     * Харин манай хуудсан дээр, эсвэл нэвтрэлтийн системд гацсан
     * (жишээ нь «Cookie олдсонгүй») бол нэвтрэлтийг дахин эхлүүлнэ.
     */
    if (host === '' || host === SITE_HOST || isSsoHost(host)) {
        contents.loadURL(target);
    }
});

ipcMain.on('tabs:activate', (event, id) => activate(Number(id)));

/*
 * Лого дарахад нүүр хуудас руу.
 *
 * Хаана ч байсан — өөр табд, холбосон сайт дээр, гүн доторх хуудсанд —
 * Manage-ийн нүүр хуудас руу буцаана. Нүүр таб байхгүй бол шинээр нээнэ.
 */
ipcMain.on('tabs:home', () => {
    const home = tabs.find((tab) => tab.home);

    if (! home) {
        createTab(SITE_URL, { home: true });

        return;
    }

    activate(home.id);

    // Аль хэдийн нүүр дээр байвал дахин ачаалахгүй — хоосон хүлээлт гарна.
    if (home.view.webContents.getURL() !== SITE_URL) {
        home.view.webContents.loadURL(SITE_URL);
    }
});
ipcMain.on('tabs:close', (event, id) => closeTab(Number(id)));
ipcMain.on('tabs:back', () => {
    const tab = activeTab();

    if (tab && canGoBack(tab.view.webContents)) {
        tab.view.webContents.navigationHistory.goBack();
    }
});
ipcMain.on('tabs:forward', () => {
    const tab = activeTab();

    if (tab && canGoForward(tab.view.webContents)) {
        tab.view.webContents.navigationHistory.goForward();
    }
});
ipcMain.on('tabs:reload', () => activeTab()?.view.webContents.reload());
ipcMain.on('tabs:update', () => checkForUpdates(SITE_URL, {
    silent: false,
    parent: win,
    // Тусдаа цонх нээхгүй — табын мөрөнд богино мэдэгдэл.
    notify: (text) => tabBar?.webContents.send('tabs:notice', text),
}));
ipcMain.handle('tabs:version', () => app.getVersion());
