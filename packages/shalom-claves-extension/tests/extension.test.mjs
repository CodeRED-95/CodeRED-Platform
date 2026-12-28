// Sin navegador ni red: dobles en memoria. Las claves son inventadas.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';

function load(respond = () => ({ status: 200, body: {} })) {
    const storage = {};
    const requests = [];
    let listener;
    const event = { addListener() {} };
    const sandbox = {
        console, URLSearchParams, Intl, Date, setTimeout,
        crypto: { randomUUID: () => '550e8400-e29b-41d4-a716-446655440000' },
        importScripts() {},
        async fetch(url, options) {
            requests.push({ url, options, body: options.body ? JSON.parse(options.body) : null });
            const { status, body } = await respond(requests.length);
            return { ok: status < 300, status, text: async () => JSON.stringify(body) };
        },
        chrome: {
            runtime: {
                getManifest: () => ({ version: '0.1.0' }),
                onMessage: { addListener: (fn) => { listener = fn; } },
                onInstalled: event, onStartup: event,
            },
            alarms: { create: async () => {}, onAlarm: event },
            storage: {
                local: {
                    get: async (keys) => structuredClone(Object.fromEntries(keys.filter((k) => k in storage).map((k) => [k, storage[k]]))),
                    set: async (values) => { Object.assign(storage, structuredClone(values)); },
                    remove: async (keys) => { for (const key of keys) delete storage[key]; },
                },
            },
        },
    };
    vm.createContext(sandbox);
    for (const file of ['rules.js', 'store.js', 'sync.js', 'background.js']) vm.runInContext(readFileSync(file, 'utf8'), sandbox);
    const send = (request) => new Promise((resolve) => listener(request, {}, resolve));
    return { storage, requests, send, rules: sandbox.ShalomClavesRules, store: sandbox.ShalomClavesStore, sync: sandbox.ShalomClavesSync };
}

const record = (id, extra = {}) => ({ id, clave: '2580', order: '12345678', document: '00000001', timestamp: '2026-12-28T20:15:00.123Z', synced: false, ...extra });

test('excluye claves iguales y consecutivas en ambos sentidos', () => {
    const { rules } = load();
    for (const clave of ['0000', '7777', '1234', '0123', '6789', '4321', '9876', '3210']) assert.equal(rules.isExcludedClave(clave), true, clave);
    for (const clave of ['2580', '1235', '1123', '1212', '0042', '1357', '7890', '2323']) assert.equal(rules.isExcludedClave(clave), false, clave);
});

test('solo guarda una clave de 4 dígitos repetida igual las dos veces', () => {
    const { rules } = load();
    const build = (first, second) => rules.buildClaveRecord({ first, second, order: ' 12345678 ', id: 'a', now: new Date('2026-12-28T20:15:00Z') });
    assert.deepEqual({ ...build('0042', '0042') }, { id: 'a', clave: '0042', order: '12345678', document: '', timestamp: '2026-12-28T20:15:00.000Z', synced: false });
    for (const [first, second] of [['2580', '2581'], ['258', '258'], ['25a0', '25a0'], ['1234', '1234'], ['5555', '5555']]) assert.equal(build(first, second), null);
});

test('sincroniza clave, orden y hora, y conserva el historial', async () => {
    const app = load();
    app.storage.syncToken = 'token-de-prueba';
    await app.send({ action: 'saveClave', record: record('a') });
    await app.send({ action: 'saveClave', record: record('b', { order: '', document: '' }) });

    assert.equal((await app.send({ action: 'manualSync' })).result.synced, 2);
    assert.deepEqual(app.requests[0].body.records.map(({ field, value, timestamp, record_id }) => ({ field, value, timestamp, record_id })), [
        { field: 'Clave OS 12345678 Dest. 00000001', value: '2580', timestamp: '2026-12-28T20:15:00Z', record_id: 'a' },
        { field: 'Clave', value: '2580', timestamp: '2026-12-28T20:15:00Z', record_id: 'b' },
    ]);
    assert.deepEqual(app.storage.claveHistory.map((item) => item.synced), [true, true]);

    await app.send({ action: 'manualSync' });
    assert.equal(app.requests.length, 1, 'no reenvía lo ya sincronizado');
});

test('un fallo del servidor deja la clave pendiente y mantiene la sesión', async () => {
    const app = load(() => ({ status: 500, body: {} }));
    app.storage.syncToken = 'token-de-prueba';
    await app.send({ action: 'saveClave', record: record('a') });
    assert.equal((await app.send({ action: 'manualSync' })).result.ok, false);
    assert.equal(app.storage.claveHistory[0].synced, false);
    assert.equal(app.storage.syncToken, 'token-de-prueba');
});

test('una sesión revocada se cierra sin borrar claves', async () => {
    const app = load(() => ({ status: 401, body: {} }));
    app.storage.syncToken = 'token-de-prueba';
    await app.send({ action: 'saveClave', record: record('a') });
    assert.equal((await app.send({ action: 'manualSync' })).result.reason, 'session-revoked');
    assert.equal('syncToken' in app.storage, false);
    assert.equal(app.storage.claveHistory.length, 1);
});

test('una clave guardada durante la sincronización no se pierde ni se marca', async () => {
    let app;
    app = load(async (count) => {
        if (count === 1) await app.send({ action: 'saveClave', record: record('b') });
        return count === 1 ? { status: 200, body: {} } : { status: 500, body: {} };
    });
    app.storage.syncToken = 'token-de-prueba';
    await app.send({ action: 'saveClave', record: record('a') });
    await app.send({ action: 'manualSync' });
    assert.deepEqual(app.storage.claveHistory.map(({ id, synced }) => [id, synced]), [['a', true], ['b', false]]);
});

test('el inicio de sesión no guarda la contraseña', async () => {
    const app = load(() => ({ status: 200, body: { data: { sync_token: 'token-de-prueba', user: { name: 'Prueba' } } } }));
    assert.equal((await app.sync.login({ email: 'prueba@example.test', password: 'no-guardar' })).ok, true);
    assert.equal(JSON.stringify(app.storage).includes('no-guardar'), false);
});

test('busca por orden, documento y fecha, la más reciente primero', () => {
    const { store, sync } = load();
    const records = [record('a'), record('b', { order: '99990000', document: '20000000001', timestamp: '2026-12-29T15:00:00.000Z' })];
    const ids = (query) => store.searchHistory(records, query, sync.formatLimaDate).map((item) => item.id).join();
    assert.equal(ids(''), 'b,a');
    assert.equal(ids('9999'), 'b');
    assert.equal(ids('28/12/2026'), 'a');
    assert.equal(ids('20000000001'), 'b');
    assert.equal(ids('no existe'), '');
});

test('el tope descarta antiguas sincronizadas, nunca pendientes', async () => {
    const app = load();
    app.storage.claveHistory = Array.from({ length: app.store.HISTORY_MAX }, (_, i) => record(`r${i}`, { synced: i !== 0 }));
    await app.store.addClave(record('nueva'));
    const ids = app.storage.claveHistory.map((item) => item.id);
    assert.equal(ids.length, app.store.HISTORY_MAX);
    assert.deepEqual([ids[0], ids[1], ids.at(-1)], ['r0', 'r2', 'nueva']);
});
