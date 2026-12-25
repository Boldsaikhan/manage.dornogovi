/**
 * Шинэчлэлт шалгах, татах, суулгах.
 *
 * Сервер дээрх /desktop/version нь байршуулсан суулгацын хувилбарыг
 * хэлнэ. Суусан хувилбараас шинэ бол програмын голд цонх гарч ирнэ:
 * татах явц нь мөрөөр харагдаж, «Дууссан» дарахад програм хаагдан
 * шинэ хувилбар суугаад дахин нээгдэнэ.
 *
 * Админ «хүчээр» гэж тохируулсан бол «Дараа» сонголт гарахгүй.
 */

const { app, BrowserWindow, ipcMain, net, shell } = require('electron');
const { spawn } = require('node:child_process');
const crypto = require('node:crypto');
const fs = require('node:fs');
const path = require('node:path');

/**
 * Шинэчлэлтийн явцыг файлд тэмдэглэнэ.
 *
 * Шинэчлэлт бүтэхгүй бол хэрэглэгчийн машин дээр юу болсныг
 * харах цорын ганц мөр — %APPDATA%/Manage Dornogovi/update.log.
 */
const note = (message) => {
    try {
        const line = `${new Date().toISOString()}  ${message}
`;

        fs.appendFileSync(path.join(app.getPath('userData'), 'update.log'), line);
    } catch (error) {
        // Бичиж чадахгүй бол чимээгүй өнгөрнө.
    }
};

/** Файлын sha256 — татсан суулгац бүтэн эсэхийг шалгана. */
const sha256Of = (file) => {
    try {
        return crypto.createHash('sha256').update(fs.readFileSync(file)).digest('hex');
    } catch (error) {
        return '';
    }
};

/** Хувилбарыг тоогоор нь харьцуулна: 1.10.0 > 1.9.3. */
const compareVersions = (left, right) => {
    const a = String(left).split('.').map((part) => parseInt(part, 10) || 0);
    const b = String(right).split('.').map((part) => parseInt(part, 10) || 0);

    for (let i = 0; i < Math.max(a.length, b.length); i += 1) {
        const diff = (a[i] ?? 0) - (b[i] ?? 0);

        if (diff !== 0) {
            return diff > 0 ? 1 : -1;
        }
    }

    return 0;
};

const fetchJson = (url) => new Promise((resolve, reject) => {
    const request = net.request({ url, method: 'GET' });
    const chunks = [];

    request.on('response', (response) => {
        response.on('data', (chunk) => chunks.push(chunk));
        response.on('end', () => {
            if (response.statusCode !== 200) {
                reject(new Error(`Сервер ${response.statusCode} гэж хариулав.`));

                return;
            }

            try {
                resolve(JSON.parse(Buffer.concat(chunks).toString('utf8')));
            } catch (error) {
                reject(error);
            }
        });
    });

    request.on('error', reject);
    request.end();
});

/** Татах явцыг мэдэгдэж байж суулгацыг хадгална. */
const downloadTo = (url, target, onProgress) => new Promise((resolve, reject) => {
    /*
     * Сешний cookie-г хамт илгээнэ — татах хаяг нэвтэрсэн хэрэглэгчид
     * зориулагдсан. Нэвтрэлт дууссан бол сервер /login руу шилжүүлдэг
     * тул redirect-ийг дагахгүй: эс бөгөөс нэвтрэх хуудсын HTML-ийг
     * «суулгац» болгон татаж аваад эцэст нь ойлгомжгүй алдаа өгдөг.
     */
    const request = net.request({ url, method: 'GET', useSessionCookies: true, redirect: 'error' });

    request.on('redirect', () => {
        request.abort();
        reject(new Error('Нэвтрэлт дууссан байна. Системд дахин нэвтэрч орсны дараа оролдоно уу.'));
    });

    request.on('response', (response) => {
        if (response.statusCode !== 200) {
            reject(new Error(`Суулгацыг татаж чадсангүй (${response.statusCode}).`));

            return;
        }

        const total = Number(response.headers['content-length'] ?? 0) || 0;
        const file = fs.createWriteStream(target);
        let done = 0;

        response.on('data', (chunk) => {
            done += chunk.length;
            file.write(chunk);
            onProgress(done, total);
        });

        response.on('end', () => file.end(() => {
            if (total && done !== total) {
                reject(new Error('Татаж дуусаагүй байна. Дахин оролдоно уу.'));

                return;
            }

            resolve(target);
        }));
        response.on('error', reject);
    });

    request.on('error', reject);
    request.end();
});

/**
 * Суулгацыг програм ҮНЭХЭЭР хаагдсаны дараа ажиллуулна.
 *
 * Хуучин програм ажиллаж байхад суулгагч файлуудыг солиж чаддаггүй
 * («Another program is currently using this file») тул хуучин
 * хувилбар хэвээр үлддэг.
 *
 * ⚠️ Урьд нь `timeout /t 3` гэж хүлээдэг байв. Гэтэл энэ процессыг
 *    stdio: 'ignore'-оор асаадаг тул `timeout` нь «Input redirection
 *    is not supported» гээд 0.04 секундэд шууд гардаг — хүлээлт
 *    огт болдоггүй байсан. Иймд цагаар бус, програмын PID алга
 *    болохыг хүлээнэ.
 */
const launchInstallerAfterExit = (installer) => {
    // PowerShell-ийн мөрөнд ' нь '' болж орно.
    const quote = (value) => `'${String(value).replace(/'/g, "''")}'`;
    const log = path.join(app.getPath('userData'), 'update.log');

    const script = [
        // Суулгагчийн явцыг програм хаагдсаны дараа ч тэмдэглэнэ.
        `$log = ${quote(log)}`,
        "function Say($m) { Add-Content -Path $log -Value ((Get-Date).ToString('s') + '  ' + $m) }",
        'Say "суулгагч: хүлээж эхлэв"',
        // Өөрийн процесс хаагдахыг хүлээнэ (аль хэдийн хаагдсан бол алдаа өгнө).
        `try { Wait-Process -Id ${process.pid} -Timeout 60 -ErrorAction Stop } catch { }`,
        // Файлын бариул бүрэн сулартал бага зэрэг зай өгнө.
        'Start-Sleep -Milliseconds 1500',
        /*
         * /S-гүйгээр ажиллуулна — нэг даралтын суулгац өөрийн явцын
         * цонхоо харуулж, дуусмагц програмыг дахин нээнэ.
         */
        `try { Start-Process -FilePath ${quote(installer)} -ArgumentList '--force-run' -ErrorAction Stop; Say 'суулгагч асав' }`
            + " catch { Say ('суулгагч асаахад алдаа: ' + $_.Exception.Message) }",
    ].join('\r\n');

    /*
     * Скриптийг файлд бичнэ — урт тушаалыг cmd/PowerShell-ийн хашилтаар
     * дамжуулахад эвдэрдэг.
     */
    const scriptFile = path.join(app.getPath('temp'), 'manage-dornogovi-update.ps1');

    try {
        fs.writeFileSync(scriptFile, '\ufeff'.concat(script), 'utf8');
    } catch (error) {
        note(`скрипт бичиж чадсангүй: ${error.message}`);

        return;
    }

    /*
     * ⚠️ Урьд нь powershell.exe-г шууд spawn хийдэг байв. Гэтэл эцэг
     *    процесс нь app.exit()-ээр хүчээр хаагдахад хүү процесс нь
     *    хамт унтардаг тул суулгагч огт ажиллахгүй, хуучин хувилбар
     *    хэвээр үлддэг байв. `cmd /c start` нь шинэ процессыг эцгээсээ
     *    бүрэн салгаж асаана.
     */
    const child = spawn(
        'cmd.exe',
        [
            '/d', '/s', '/c',
            `start "" /b powershell.exe -NoProfile -NonInteractive -ExecutionPolicy Bypass -WindowStyle Hidden -File "${scriptFile}"`,
        ],
        { detached: true, stdio: 'ignore', windowsHide: true, windowsVerbatimArguments: true },
    );

    child.on('error', (error) => note(`суулгагчийг асааж чадсангүй: ${error.message}`));
    child.unref();

    note(`суулгагч дараалалд оров: ${installer}`);
};

/** @type {import('electron').BrowserWindow|null} */
let updateWin = null;

/** Шинэчлэлтийн цонхыг нээсэн үндсэн цонх. */
let parentWin = null;

/** Одоо санал болгож буй шинэчлэлт. */
let pending = null;

let wired = false;

/** Суулгац ажиллуулах гэж байгаа — цонх хаагдахыг зөвшөөрнө. */
let installing = false;

/** Ардаа татаж байгаа — давхар татахаас сэргийлнэ. */
let busy = false;

/** Бэлэн суулгацыг програм хаагдахад ажиллуулах эсэх. */
let installOnQuit = false;

/** Аль хувилбарыг санал болгосон бэ — нэг хувилбарыг дахин дахин сануулахгүй. */
let offeredVersion = '';

/** Шинэчлэлт бэлэн болоход табын мөрөнд мэдэгдэх дуудлага. */
let onReady = null;

/** Табын мөр бэлэн шинэчлэлтийг тэмдэглэж харуулна. */
function whenUpdateReady(callback) {
    onReady = typeof callback === 'function' ? callback : null;
}

const send = (state) => {
    if (updateWin && ! updateWin.isDestroyed()) {
        updateWin.webContents.send('update:state', state);
    }
};

const mb = (bytes) => (bytes / 1024 / 1024).toFixed(1);

/** Цонхонд харуулах мэдээлэл — татах хаяг, файлын зам явуулахгүй. */
const shown = () => (pending ? {
    latest: pending.latest,
    current: pending.current,
    notes: pending.notes,
    force: pending.force,
} : {});

/**
 * Алдааг харуулна.
 *
 * Алдаа гарсан үед цонхыг хаах боломжтой болгоно — «хүчээр шинэчлэх»
 * тохиргоотой үед хэрэглэгч гацаанд ордог байв.
 */
const fail = (message) => {
    if (pending) {
        pending.force = false;
    }

    send({ kind: 'error', message });
};

/**
 * Үндсэн цонхыг эргүүлж идэвхжүүлнэ.
 *
 * ⚠️ Windows дээр modal хүү цонхыг destroy() хийхэд эцэг цонх
 *    идэвхгүй (disabled) хэвээр үлддэг — дарахад зөвхөн «биб» дуу
 *    гарч, програм огт хариу өгөхгүй болдог байв. Иймд цонхыг
 *    modal-гүй нээж, хаах бүрт эцгийг нь шалгаж идэвхжүүлнэ.
 */
const releaseParent = () => {
    if (! parentWin || parentWin.isDestroyed()) {
        parentWin = null;

        return;
    }

    try {
        if (typeof parentWin.setEnabled === 'function') {
            parentWin.setEnabled(true);
        }

        parentWin.focus();
    } catch (error) {
        // Цонх хаагдаж байх үед алдаа өгч болно — алгасна.
    }
};

const closeWindow = () => {
    if (updateWin && ! updateWin.isDestroyed()) {
        updateWin.destroy();
    }

    updateWin = null;
    releaseParent();
};

/**
 * Суулгацыг татаж, бүтэн эсэхийг нь шалгана.
 *
 * `quiet` үед цонх нээлгүй, зөвхөн ардаа татна — хэрэглэгч ажлаа
 * тасалдуулахгүй. Татаж дуусмагц л мэдэгдэнэ.
 *
 * @param {{quiet?: boolean}} options
 */
const startDownload = async ({ quiet = false } = {}) => {
    if (! pending) {
        return false;
    }

    const target = path.join(app.getPath('temp'), `Manage-Dornogovi-Setup-${pending.latest}.exe`);

    // Өмнө нь татчихсан бол дахин татахгүй — sha256-оор баталгаажуулна.
    if (pending.sha256 && fs.existsSync(target) && sha256Of(target) === pending.sha256) {
        note(`өмнө татсан суулгац олдов: ${target}`);
        pending.file = target;
        send({ kind: 'ready', ...shown() });

        return true;
    }

    note(`татаж эхлэв${quiet ? ' (ардаа)' : ''}: ${pending.url}`);

    try {
        await downloadTo(pending.url, target, (done, total) => {
            send({
                kind: 'progress',
                percent: total ? Math.min(100, Math.round((done / total) * 100)) : 0,
                doneMb: mb(done),
                totalMb: total ? mb(total) : null,
                total,
            });
        });
    } catch (error) {
        note(`татахад алдаа: ${error.message}`);

        if (! quiet) {
            fail(error.message);
        }

        return false;
    }

    // Суулгац бүтэн эсэхийг шалгана — тасарсан файл чимээгүй унадаг.
    try {
        const { size } = fs.statSync(target);
        const head = Buffer.alloc(2);
        const fd = fs.openSync(target, 'r');

        fs.readSync(fd, head, 0, 2, 0);
        fs.closeSync(fd);

        if (head.toString('latin1') !== 'MZ' || size < 1024 * 1024) {
            throw new Error('Татсан файл суулгац биш байна.');
        }

        if (pending.size && size !== pending.size) {
            throw new Error('Татсан файлын хэмжээ таарахгүй байна.');
        }

        // Серверийн хэлсэн sha256-той тулгана — завсраар солигдсоныг барина.
        if (pending.sha256 && sha256Of(target) !== pending.sha256) {
            throw new Error('Татсан файлын хяналтын нийлбэр таарахгүй байна.');
        }
    } catch (error) {
        note(`шалгалт амжилтгүй: ${error.message}`);

        try {
            fs.unlinkSync(target);
        } catch (removeError) {
            // Устгаж чадахгүй бол дараагийн татах үед дарж бичигдэнэ.
        }

        if (! quiet) {
            fail(error.message);
        }

        return false;
    }

    note(`татаж дууслаа: ${target}`);
    pending.file = target;
    send({ kind: 'ready', ...shown() });

    return true;
};

const wire = () => {
    if (wired) {
        return;
    }

    wired = true;

    ipcMain.on('update:ready', () => {
        if (! pending) {
            return;
        }

        // Ардаа татчихсан бол шууд «суулгахад бэлэн» төлвөөр нээнэ.
        send({ kind: pending.file ? 'ready' : 'offer', ...shown() });
    });

    ipcMain.on('update:start', () => startDownload());
    ipcMain.on('update:later', closeWindow);

    // Автомат шинэчлэлт бүтэхгүй бол хөтчөөр татаж, гараар суулгана.
    ipcMain.on('update:browser', () => {
        if (pending?.url) {
            note('хөтчөөр татахаар нээв');
            shell.openExternal(pending.url);
        }
    });

    ipcMain.on('update:install', () => {
        if (! pending?.file) {
            return;
        }

        installing = true;
        launchInstallerAfterExit(pending.file);

        // Хаагдахаас өмнө «суулгаж байна» төлвийг харуулна.
        send({ kind: 'installing' });

        setTimeout(() => {
            closeWindow();
            app.quit();

            // Ямар нэг цонх хаагдахгүй бол хүчээр гарна.
            setTimeout(() => app.exit(0), 1200);
        }, 1200);
    });
};

const openWindow = (parent) => {
    wire();
    closeWindow();

    parentWin = parent ?? null;

    /*
     * modal: true БИШ — Windows дээр modal цонх эцэг цонхоо идэвхгүй
     * болгодог ба хаагдахад нь үргэлж буцааж идэвхжүүлдэггүй. Оронд нь
     * үргэлж дээр харагдана: хэрэглэгч анзаарахгүй өнгөрөхгүй, гэхдээ
     * програм хэзээ ч гацахгүй.
     */
    updateWin = new BrowserWindow({
        width: 460,
        height: 300,
        parent: parent ?? undefined,
        modal: false,
        alwaysOnTop: true,
        resizable: false,
        minimizable: false,
        maximizable: false,
        fullscreenable: false,
        backgroundColor: '#ffffff',
        title: 'Шинэчлэлт',
        webPreferences: {
            preload: path.join(__dirname, 'preload-update.js'),
            contextIsolation: true,
            nodeIntegration: false,
        },
    });

    updateWin.setMenuBarVisibility(false);
    updateWin.loadFile(path.join(__dirname, 'update.html'));

    /*
     * Хүчээр шинэчлэх үед цонхыг хаалгахгүй. Гэхдээ closable: false нь
     * app.quit()-ийг бас зогсоодог тул суулгах үед зөвшөөрнө — эс бөгөөс
     * програм хаагдахгүй, суулгац хуучин файлуудыг солиж чадахгүй байв.
     */
    updateWin.on('close', (event) => {
        if (pending?.force && ! installing) {
            event.preventDefault();
        }
    });

    updateWin.on('closed', () => {
        updateWin = null;
        releaseParent();
    });
};

/**
 * Шинэчлэлт байгаа эсэхийг шалгаж, байвал цонхыг нээнэ.
 *
 * @param {string} siteUrl
 * @param {{silent?: boolean, parent?: import('electron').BaseWindow|null}} options
 */
async function checkForUpdates(siteUrl, { silent = true, parent = null, notify = null } = {}) {
    // Тусдаа цонх биш, програмын дотор богино мэдэгдэл харуулна.
    const say = (text) => {
        if (! silent && typeof notify === 'function') {
            notify(text);
        }
    };

    if (busy) {
        return true;
    }

    let manifest;

    try {
        manifest = await fetchJson(new URL('/desktop/version', siteUrl).toString());
    } catch (error) {
        say('Шинэчлэлтийг шалгаж чадсангүй.');

        return false;
    }

    const latest = String(manifest?.version || '').trim();
    const current = app.getVersion();

    if (! manifest?.available || latest === '' || compareVersions(latest, current) <= 0) {
        say(`Хамгийн сүүлийн хувилбар (v${current}) ажиллаж байна.`);

        return false;
    }

    // Нээлттэй цонх байвал дахин нээхгүй.
    if (updateWin && ! updateWin.isDestroyed()) {
        updateWin.focus();

        return true;
    }

    // Энэ хувилбарыг аль хэдийн татчихсан бол дахин татахгүй.
    const already = pending?.latest === latest && pending.file;

    if (! already) {
        pending = {
            latest,
            current,
            notes: String(manifest.notes || ''),
            force: Boolean(manifest.force),
            url: new URL(manifest.url, siteUrl).toString(),
            size: Number(manifest.size) || 0,
            sha256: String(manifest.sha256 || '').toLowerCase(),
            file: null,
        };
    }

    parentWin = parent ?? parentWin;

    /*
     * Хэрэглэгч өөрөө «Шинэчлэх» дарсан бол урьдын адил цонх нээж,
     * татах явцыг нь харуулна.
     */
    if (! silent) {
        openWindow(parent);

        return true;
    }

    /*
     * Автомат шалгалт — ажлыг нь таслахгүйн тулд ЦОНХ НЭЭХГҮЙ ардаа
     * татна. Татаж дуусмагц л мэдэгдэж, суулгахад бэлэн болно.
     */
    if (! pending.file) {
        busy = true;

        try {
            const ok = await startDownload({ quiet: true });

            if (! ok) {
                return false;
            }
        } finally {
            busy = false;
        }
    }

    note(`шинэ хувилбар бэлэн боллоо: v${pending.latest}`);

    // Програм хаагдахад нь дуугүйхэн суулгахаар тэмдэглэнэ.
    installOnQuit = true;

    // Табын мөрийн хувилбарын тэмдэг шинэчлэлт хүлээж байгааг харуулна.
    if (onReady) {
        onReady(pending.latest);
    }

    /*
     * Нэг хувилбарыг зөвхөн НЭГ удаа сануулна. «Дараа» гэж хаасан
     * хүнд 20 минут тутам цонх гарч ирвэл залхаана — хаахад нь
     * чимээгүй суучих тул дахин сануулах шаардлагагүй.
     */
    if (offeredVersion === pending.latest) {
        return true;
    }

    offeredVersion = pending.latest;
    openWindow(parentWin);

    return true;
}

/**
 * Програм хаагдах үед бэлэн суулгацыг ажиллуулна.
 *
 * Хэрэглэгч «Дараа» гэж сонгосон ч ажлаа дуусгаад програмаа хаахад
 * шинэ хувилбар өөрөө суучихна — дараагийн удаа шинэ хувилбараар
 * нээгдэнэ.
 */
function installPendingOnQuit() {
    if (installing || ! installOnQuit || ! pending?.file) {
        return false;
    }

    installing = true;
    note('хаагдах үед суулгахаар дараалалд оруулав');
    launchInstallerAfterExit(pending.file);

    return true;
}

module.exports = { checkForUpdates, compareVersions, installPendingOnQuit, whenUpdateReady };
