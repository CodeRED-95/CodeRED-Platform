importScripts('store.js', 'sync.js');

let syncInFlight = null;

function runExclusive(task) {
    syncInFlight ||= Promise.resolve().then(task).finally(() => { syncInFlight = null; });
    return syncInFlight;
}

const manualSync = () => runExclusive(() => ShalomClavesSync.syncNow());

function checkAutomaticSync(source) {
    return runExclusive(async () => {
        await ShalomClavesSync.ensureDailyAutomaticSyncAlarm();
        return ShalomClavesSync.runAutomaticSyncIfNeeded({ source });
    });
}

const handlers = {
    saveClave: (request) => ShalomClavesStore.addClave(request.record),
    manualSync,
    checkAutomaticSync: () => checkAutomaticSync('popup'),
};

chrome.runtime.onMessage.addListener((request, _sender, sendResponse) => {
    const handler = Object.hasOwn(handlers, request?.action) ? handlers[request.action] : null;
    if (!handler) return false;
    // Respuesta asíncrona: mantiene vivo el service worker hasta terminar de guardar.
    handler(request)
        .then((result) => sendResponse({ ok: true, result }))
        .catch((error) => sendResponse({ ok: false, error: error?.message || 'No se pudo completar la operación.' }));
    return true;
});

chrome.runtime.onInstalled.addListener(() => { checkAutomaticSync('installed').catch(() => {}); });
chrome.runtime.onStartup.addListener(() => { checkAutomaticSync('startup').catch(() => {}); });
chrome.alarms.onAlarm.addListener((alarm) => {
    if (alarm?.name === ShalomClavesSync.DAILY_SYNC_ALARM_NAME) checkAutomaticSync('alarm').catch(() => {});
});
