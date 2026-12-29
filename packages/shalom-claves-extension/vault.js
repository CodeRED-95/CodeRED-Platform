// Cifrado en reposo (AES-256-GCM) de lo que la extensión guarda en este navegador.
// La clave se genera aquí, no es exportable y vive en IndexedDB: nunca sale del equipo.
// Protege los datos en disco; no de quien use este mismo perfil de Chrome.
(() => {
const DB_NAME = 'claves-shalom';
const STORE = 'keys';
let cachedKey = null;

const done = (request) => new Promise((resolve, reject) => {
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error);
});

async function loadKey() {
    const opening = indexedDB.open(DB_NAME, 1);
    opening.onupgradeneeded = () => opening.result.createObjectStore(STORE);
    const db = await done(opening);
    try {
        const candidate = await crypto.subtle.generateKey({ name: 'AES-GCM', length: 256 }, false, ['encrypt', 'decrypt']);
        // Leer y crear en la misma transacción: el popup y el worker no pueden generar claves distintas.
        const store = db.transaction(STORE, 'readwrite').objectStore(STORE);
        const existing = await done(store.get('main'));
        if (existing) return existing;
        await done(store.put(candidate, 'main'));
        return candidate;
    } finally {
        db.close();
    }
}

function getKey() {
    cachedKey ||= globalThis.ShalomClavesVault.loadKey().catch((error) => { cachedKey = null; throw error; });
    return cachedKey;
}

const toBase64 = (bytes) => btoa(Array.from(bytes, (byte) => String.fromCharCode(byte)).join(''));
const fromBase64 = (text) => Uint8Array.from(atob(text), (char) => char.charCodeAt(0));

async function seal(value) {
    const iv = crypto.getRandomValues(new Uint8Array(12));
    const data = await crypto.subtle.encrypt({ name: 'AES-GCM', iv }, await getKey(), new TextEncoder().encode(JSON.stringify(value)));
    return { sealed: 1, iv: toBase64(iv), data: toBase64(new Uint8Array(data)) };
}

/** Devuelve tal cual lo que guardó sin cifrar una versión anterior; null si ya no se puede descifrar. */
async function open(stored) {
    if (stored?.sealed !== 1) return stored;
    const key = await getKey();
    try {
        const plain = await crypto.subtle.decrypt({ name: 'AES-GCM', iv: fromBase64(stored.iv) }, key, fromBase64(stored.data));
        return JSON.parse(new TextDecoder().decode(plain));
    } catch {
        return null;
    }
}

globalThis.ShalomClavesVault = { loadKey, seal, open };
})();
