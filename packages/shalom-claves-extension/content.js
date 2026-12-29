// Captura la clave al enviar el formulario "¡Clave de Seguridad!" de print-preview.
// Estructura confirmada en la página real el 2026-12-28: un <form> con dos grupos
// de 4 casillas `input.ui-otp__input` (ingreso y confirmación). Solo lee: nunca
// escribe en las casillas, ni pulsa botones, ni detiene el envío.
(() => {
const PAGE_PATH = '/service-order/print-preview';
const REPEAT_MS = 60000; // reenviar la misma clave seguida (doble clic o reintento) no la duplica
let last = { key: '', at: 0 };
let allowed = false; // hasta aceptar el aviso del popup no se lee ninguna clave

chrome.storage.local.get(['consentVersion']).then(({ consentVersion }) => { allowed ||= Boolean(consentVersion); }, () => {});
chrome.storage.onChanged.addListener(({ consentVersion }) => { if (consentVersion) allowed = Boolean(consentVersion.newValue); });

function readClaves(form) {
    const boxes = [...form.querySelectorAll('input.ui-otp__input')];
    if (boxes.length !== 8) return null;
    const join = (items) => items.map((box) => box.value).join('');
    return { first: join(boxes.slice(0, 4)), second: join(boxes.slice(4)) };
}

/** Orden y documento del destinatario según Shalom; vacíos si no se reconocen. */
function readServiceOrder() {
    let data = {};
    const receive = (event) => {
        try { data = JSON.parse(event.detail) ?? {}; } catch { data = {}; }
    };
    // dispatchEvent es síncrono: page.js responde antes de la línea siguiente.
    document.addEventListener('claves-shalom:response', receive);
    document.dispatchEvent(new CustomEvent('claves-shalom:request'));
    document.removeEventListener('claves-shalom:response', receive);
    return {
        order: /^\d{8,9}$/.test(data.order) ? data.order : '',
        document: /^[A-Z0-9]{8,12}$/i.test(data.document) ? data.document : '',
    };
}

function handleSubmit(event) {
    if (!allowed) return;
    // Shalom cambia de pantalla sin recargar: la ruta se comprueba en cada envío.
    if (location.pathname.replace(/\/$/, '') !== PAGE_PATH) return;
    const claves = readClaves(event.target);
    if (!claves) return;

    const record = ShalomClavesRules.buildClaveRecord({ ...claves, ...readServiceOrder(), id: crypto.randomUUID() });
    if (!record) return;

    const now = Date.now();
    const key = [record.clave, record.order, record.document].join('|');
    if (key === last.key && now - last.at < REPEAT_MS) return;

    try {
        chrome.runtime.sendMessage({ action: 'saveClave', record }, () => void chrome.runtime.lastError);
        last = { key, at: now };
    } catch {
        // La extensión se actualizó con la página abierta: hay que recargar la pestaña.
        document.removeEventListener('submit', handleSubmit, true);
    }
}

// Fase de captura: se lee antes de que Shalom pueda vaciar las casillas.
document.addEventListener('submit', handleSubmit, true);
})();
