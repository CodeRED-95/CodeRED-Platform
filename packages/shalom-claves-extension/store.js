// Historial local de claves. A diferencia de la cola de Shalom Recordar, NO se
// vacía al sincronizar: solo se marca `synced`, para poder buscar la clave después.
(() => {
const HISTORY_KEY = 'claveHistory';
const HISTORY_MAX = 5000;
let writes = Promise.resolve();

async function getHistory() {
    const stored = await chrome.storage.local.get([HISTORY_KEY]);
    return Array.isArray(stored[HISTORY_KEY]) ? stored[HISTORY_KEY] : [];
}

/** Escrituras en serie: una captura durante una sincronización no se pierde. */
function updateHistory(change) {
    const run = writes.then(async () => {
        const next = change(await getHistory());
        await chrome.storage.local.set({ [HISTORY_KEY]: next });
    });
    writes = run.catch(() => {});
    return run;
}

/** Al superar el tope se descartan los más antiguos ya sincronizados, nunca los pendientes. */
function trim(records) {
    let excess = records.length - HISTORY_MAX;
    if (excess <= 0) return records;
    return records.filter((record) => !(record.synced && excess-- > 0));
}

function addClave(record) {
    return updateHistory((records) => (
        records.some((item) => item.id === record.id) ? records : trim([...records, record])
    ));
}

function markSynced(ids) {
    const done = new Set(ids);
    return updateHistory((records) => records.map((item) => (done.has(item.id) ? { ...item, synced: true } : item)));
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

globalThis.ShalomClavesStore = { addClave, markSynced, getPending, getHistory, searchHistory, HISTORY_KEY, HISTORY_MAX };
})();
