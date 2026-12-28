// Corre en el contexto de la página (world MAIN) porque el número de orden y el
// destinatario no están en el HTML de print-preview: Shalom los tiene en su
// almacén Pinia (`service-order`). Solo lee, y solo cuando content.js lo pide.
(() => {
function readServiceOrder() {
    try {
        const app = document.querySelector('#app')?.__vue_app__;
        const order = app?.config.globalProperties.$pinia?.state.value['service-order']?.serviceOrder;
        return { order: String(order?.number ?? ''), document: String(order?.receiver?.document ?? '') };
    } catch {
        return { order: '', document: '' };
    }
}

document.addEventListener('claves-shalom:request', () => {
    document.dispatchEvent(new CustomEvent('claves-shalom:response', { detail: JSON.stringify(readServiceOrder()) }));
});
})();
