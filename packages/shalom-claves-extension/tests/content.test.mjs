import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';

const ORDER = { number: 12345678, receiver: { document: '00000001' } };

function load({ pathname = '/service-order/print-preview', serviceOrder = ORDER, consent = 1 } = {}) {
    const sent = [];
    const page = { serviceOrder };
    let changed;
    const target = new EventTarget();
    target.querySelector = () => ({
        __vue_app__: { config: { globalProperties: { $pinia: { state: { value: { 'service-order': page } } } } } },
    });
    const sandbox = {
        CustomEvent,
        location: { pathname },
        crypto: { randomUUID: () => `id-${sent.length}` },
        document: target,
        chrome: {
            storage: {
                local: { get: () => ({ then: (resolve) => resolve({ consentVersion: consent }) }) },
                onChanged: { addListener: (fn) => { changed = fn; } },
            },
            runtime: { sendMessage: (message) => sent.push(message.record) },
        },
    };
    vm.createContext(sandbox);
    for (const file of ['page.js', 'rules.js', 'content.js']) vm.runInContext(readFileSync(file, 'utf8'), sandbox);
    const send = (digits) => {
        const event = new Event('submit');
        Object.defineProperty(event, 'target', { value: { querySelectorAll: () => [...digits].map((value) => ({ value })) } });
        target.dispatchEvent(event);
    };
    return { sent, send, page, accept: () => changed({ consentVersion: { newValue: 1 } }) };
}

test('guarda la clave con orden, documento del destinatario y hora', () => {
    const { sent, send } = load();
    send('25802580');
    const { clave, order, document, timestamp } = sent[0];
    assert.deepEqual({ clave, order, document }, { clave: '2580', order: '12345678', document: '00000001' });
    assert.ok(!Number.isNaN(Date.parse(timestamp)));
});

test('sin datos de la orden, o con datos raros, guarda igual la clave', () => {
    for (const serviceOrder of [null, {}, { number: 'x', receiver: { document: '<b>' } }]) {
        const { sent, send } = load({ serviceOrder });
        send('25802580');
        assert.deepEqual([sent[0].clave, sent[0].order, sent[0].document], ['2580', '', '']);
    }
});

test('ignora claves distintas, consecutivas, iguales y otros formularios', () => {
    const { sent, send } = load();
    for (const digits of ['25802581', '12341234', '55555555', '2580258', '', '2580']) send(digits);
    assert.equal(sent.length, 0);
});

test('un doble envío guarda una vez; otra orden con la misma clave sí se guarda', () => {
    const { sent, send, page } = load();
    send('25802580');
    send('25802580');
    page.serviceOrder = { number: 87654321, receiver: { document: '00000002' } };
    send('25802580');
    assert.deepEqual(sent.map((record) => record.order), ['12345678', '87654321']);
});

test('no captura en otras pantallas de Shalom', () => {
    const { sent, send } = load({ pathname: '/service-order/items' });
    send('25802580');
    assert.equal(sent.length, 0);
});

test('no guarda nada hasta aceptar el aviso, y después sí sin recargar', () => {
    const { sent, send, accept } = load({ consent: null });
    send('25802580');
    assert.equal(sent.length, 0);
    accept();
    send('25802580');
    assert.equal(sent.length, 1);
});
