// Claves guardadas en este navegador. Cada una se borra cuando Platform confirma
// que la recibió; desde entonces se busca allí. `synced` solo queda en registros
// de versiones anteriores, que las conservaban.
(() => {
const HISTORY_KEY = 'claveHistory';
let writes = Promise.resolve();

async function getHistory() {
    const stored = await chrome.storage.local.get([HISTORY_KEY]);
    const records = await ShalomClavesVault.open(stored[HISTORY_KEY]);
    return Array.isArray(records) ? records : [];
}

/** Escrituras en serie: una captura durante una sincronización no se pierde. */
function updateHistory(change) {
    const run = writes.then(async () => {
        const next = change(await getHistory());
        await chrome.storage.local.set({ [HISTORY_KEY]: await ShalomClavesVault.seal(next) });
    });
    writes = run.catch(() => {});
    return run;
}

function addClave(record) {
    return updateHistory((records) => (
        records.some((item) => item.id === record.id) ? records : [...records, record]
    ));
}

/** Borra las claves indicadas y las que una versión anterior dejó como sincronizadas. */
function clearSynced(ids = []) {
    const done = new Set(ids);
    return updateHistory((records) => records.filter((item) => !item.synced && !done.has(item.id)));
}

async function getPending(limit) {
    return (await getHistory()).filter((record) => !record.synced).slice(0, limit);
}

/** Más reciente primero; busca por orden, documento del destinatario o fecha dd/mm/aaaa. */
function searchHistory(records, query, formatDate) {
    const text = String(query ?? '').trim().toLowerCase();
    return [...records]
        .sort((a, b) => b.timestamp.localeCompare(a.timestamp))
        .filter((record) => text === ''
            || record.order.toLowerCase().includes(text)
            || String(record.document ?? '').toLowerCase().includes(text)
            || String(formatDate(record.timestamp) ?? '').includes(text));
}

globalThis.ShalomClavesStore = { addClave, clearSynced, getPending, getHistory, searchHistory, HISTORY_KEY };
})();
