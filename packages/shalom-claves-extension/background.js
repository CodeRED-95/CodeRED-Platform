importScripts('vault.js', 'store.js', 'sync.js');

let syncInFlight = null;

function runExclusive(task) {
    syncInFlight ||= Promise.resolve().then(task).finally(() => { syncInFlight = null; });
    return syncInFlight;
}

const manualSync = () => runExclusive(() => ShalomClavesSync.syncNow());

function checkAutomaticSync(source) {
    return runExclusive(async () => {
        await ShalomClavesSync.ensureDailyAutomaticSyncAlarm();
        const result = await ShalomClavesSync.runAutomaticSyncIfNeeded({ source });
        // Sin sesión no sirve reintentar: hay que volver a iniciarla.
        if (!result.ok && !['no-session', 'session-revoked'].includes(result.reason)) {
            await ShalomClavesSync.scheduleAutomaticSyncRetry();
        }
        return result;
    });
}

const handlers = {
    saveClave: (request) => ShalomClavesStore.addClave(request.record),
    manualSync,
    acceptConsent: async () => {
        await ShalomClavesSync.giveConsent();
        await showConsentBadge();
    },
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

/** Sin el aviso aceptado no se guarda nada: la marca en el icono lo recuerda. */
async function showConsentBadge() {
    await chrome.action.setBadgeText({ text: await ShalomClavesSync.hasConsent() ? '' : '!' });
}

function start(source) {
    showConsentBadge().catch(() => {});
    checkAutomaticSync(source).catch(() => {});
}

chrome.runtime.onInstalled.addListener(() => {
    // Cifra lo que una versión anterior dejó sin cifrar.
    ShalomClavesStore.clearSynced().catch(() => {});
    start('installed');
});
chrome.runtime.onStartup.addListener(() => start('startup'));
chrome.alarms.onAlarm.addListener((alarm) => {
    if (alarm?.name === ShalomClavesSync.DAILY_SYNC_ALARM_NAME) checkAutomaticSync('alarm').catch(() => {});
});
