/**
 * Табын мөрийн preload.
 *
 * Табын жагсаалтыг үндсэн процессоос авч, дарсан үйлдлийг буцаан дамжуулна.
 */

const { contextBridge, ipcRenderer } = require('electron');

contextBridge.exposeInMainWorld('mdTabs', {
    onState: (callback) => {
        ipcRenderer.on('tabs:state', (event, state) => callback(state));
    },
    activate: (id) => ipcRenderer.send('tabs:activate', id),
    close: (id) => ipcRenderer.send('tabs:close', id),
    back: () => ipcRenderer.send('tabs:back'),
    forward: () => ipcRenderer.send('tabs:forward'),
    reload: () => ipcRenderer.send('tabs:reload'),
    // Лого дарахад нүүр хуудас руу.
    home: () => ipcRenderer.send('tabs:home'),
    checkUpdates: () => ipcRenderer.send('tabs:update'),
    onNotice: (callback) => {
        ipcRenderer.on('tabs:notice', (event, text) => callback(text));
    },
    version: () => ipcRenderer.invoke('tabs:version'),
    onUpdateReady: (callback) => {
        ipcRenderer.on('tabs:update-ready', (event, version) => callback(version));
    },

    /* ── Цонхны товчнууд ── */
    minimize: () => ipcRenderer.send('win:minimize'),
    maximize: () => ipcRenderer.send('win:maximize'),
    close: () => ipcRenderer.send('win:close'),
    isMaximized: () => ipcRenderer.invoke('win:is-maximized'),
    onMaximized: (callback) => {
        ipcRenderer.on('win:maximized', (event, value) => callback(Boolean(value)));
    },
});
