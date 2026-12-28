// Reglas de captura de la clave. Sin DOM: se prueban de forma aislada.
(() => {
/** Clave completa: exactamente 4 dígitos (conserva los ceros iniciales). */
function isCompleteClave(value) {
    return typeof value === 'string' && /^\d{4}$/.test(value);
}

/** Todos iguales (0000, 7777) o consecutivos hacia arriba o abajo (1234, 9876). */
function isExcludedClave(value) {
    const digits = [...String(value)].map(Number);
    const step = digits[1] - digits[0];
    if (![0, 1, -1].includes(step)) return false;
    return digits.every((digit, index) => index === 0 || digit - digits[index - 1] === step);
}

/**
 * Registro listo para guardar, o null si no debe guardarse: clave incompleta,
 * las dos entradas no coinciden, o es consecutiva / de dígitos iguales.
 */
function buildClaveRecord({ first, second, order = '', document = '', now = new Date(), id }) {
    if (!isCompleteClave(first) || first !== second || isExcludedClave(first)) return null;
    return { id, clave: first, order: String(order ?? '').trim(), document: String(document ?? '').trim(), timestamp: now.toISOString(), synced: false };
}

globalThis.ShalomClavesRules = { isCompleteClave, isExcludedClave, buildClaveRecord };
})();
