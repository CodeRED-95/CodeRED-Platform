// Sin navegador ni red: dobles en memoria. Las claves son inventadas.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';

const accept = (_count, body) => ({ status: 200, body: { success: true, data: { created: body?.records?.length ?? 0, updated: 0 } } });

function load(respond = accept) {
    const alarms = [];
    const badges = [];
    const listeners = {};
    const storage = { consentVersion: 1 };
    const requests = [];
    let listener;
    const event = { addListener() {} };
    const sandbox = {
        console, URLSearchParams, Intl, Date, setTimeout, TextEncoder, TextDecoder, Uint8Array, btoa, atob, crypto,
        importScripts() {},
        async fetch(url, options) {
            requests.push({ url, options, body: options.body ? JSON.parse(options.body) : null });
            const { status, body } = await respond(requests.length, requests.at(-1).body);
            return { ok: status < 300, status, text: async () => JSON.stringify(body) };
        },
        chrome: {
            runtime: {
                getManifest: () => ({ version: '0.1.0' }),
                onMessage: { addListener: (fn) => { listener = fn; } },
                onInstalled: { addListener: (fn) => { listeners.installed = fn; } }, onStartup: event,
            },
            action: { setBadgeText: async ({ text }) => { badges.push(text); } },
            alarms: { create: async (name, options) => { alarms.push({ name, ...options }); }, onAlarm: { addListener: (fn) => { listeners.alarm = fn; } } },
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
    for (const file of ['vault.js', 'rules.js', 'store.js', 'sync.js', 'background.js']) vm.runInContext(readFileSync(file, 'utf8'), sandbox);
    // IndexedDB no existe en Node: aquí solo se sustituye dónde vive la clave.
    const key = crypto.subtle.generateKey({ name: 'AES-GCM', length: 256 }, false, ['encrypt', 'decrypt']);
    sandbox.ShalomClavesVault.loadKey = () => key;
    const history = async () => structuredClone(await sandbox.ShalomClavesStore.getHistory()); // objetos de este contexto
    const send = (request) => new Promise((resolve) => listener(request, {}, resolve));
    return { storage, requests, send, alarms, listeners, badges, history, rules: sandbox.ShalomClavesRules, store: sandbox.ShalomClavesStore, sync: sandbox.ShalomClavesSync };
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

test('sincroniza clave, orden y hora, y limpia el historial', async () => {
    const app = load();
    app.storage.syncToken = 'token-de-prueba';
    await app.send({ action: 'saveClave', record: record('a') });
    await app.send({ action: 'saveClave', record: record('b', { order: '', document: '' }) });

    assert.equal((await app.send({ action: 'manualSync' })).result.synced, 2);
    assert.deepEqual(app.requests[0].body.records.map(({ field, value, timestamp, record_id }) => ({ field, value, timestamp, record_id })), [
        { field: 'Clave OS 12345678 Dest. 00000001', value: '2580', timestamp: '2026-12-28T20:15:00Z', record_id: 'a' },
        { field: 'Clave', value: '2580', timestamp: '2026-12-28T20:15:00Z', record_id: 'b' },
    ]);
    assert.equal((await app.history()).length, 0);

    await app.send({ action: 'manualSync' });
    assert.equal(app.requests.length, 1, 'no reenvía lo ya sincronizado');
});

test('un fallo del servidor deja la clave pendiente y mantiene la sesión', async () => {
    const app = load(() => ({ status: 500, body: {} }));
    app.storage.syncToken = 'token-de-prueba';
    await app.send({ action: 'saveClave', record: record('a') });
    assert.equal((await app.send({ action: 'manualSync' })).result.ok, false);
    assert.equal((await app.history())[0].synced, false);
    assert.equal(app.storage.syncToken, 'token-de-prueba');
});

test('una sesión revocada se cierra sin borrar claves', async () => {
    const app = load(() => ({ status: 401, body: {} }));
    app.storage.syncToken = 'token-de-prueba';
    await app.send({ action: 'saveClave', record: record('a') });
    assert.equal((await app.send({ action: 'manualSync' })).result.reason, 'session-revoked');
    assert.equal('syncToken' in app.storage, false);
    assert.equal((await app.history()).length, 1);
});

test('una clave guardada durante la sincronización no se borra', async () => {
    let app;
    app = load(async (count) => {
        if (count === 1) await app.send({ action: 'saveClave', record: record('b') });
        return count === 1 ? accept(count, { records: [{}] }) : { status: 500, body: {} };
    });
    app.storage.syncToken = 'token-de-prueba';
    await app.send({ action: 'saveClave', record: record('a') });
    await app.send({ action: 'manualSync' });
    assert.deepEqual((await app.history()).map(({ id }) => id), ['b']);
});

test('el inicio de sesión no guarda la contraseña y deja cifrados el token y la cuenta', async () => {
    const app = load(() => ({ status: 200, body: { data: { sync_token: 'token-de-prueba', user: { name: 'Prueba' } } } }));
    assert.equal((await app.sync.login({ email: 'prueba@example.test', password: 'no-guardar' })).ok, true);
    const stored = JSON.stringify(app.storage);
    for (const secret of ['no-guardar', 'token-de-prueba', 'Prueba']) assert.equal(stored.includes(secret), false, secret);
    await app.sync.syncNow();
    await app.send({ action: 'saveClave', record: record('a') });
    await app.sync.syncNow();
    assert.equal(app.requests.at(-1).options.headers.Authorization, 'Bearer token-de-prueba');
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

test('sin confirmación completa del servidor no borra nada', async () => {
    for (const body of [null, {}, { success: false, data: { created: 2, updated: 0 } }, { success: true, data: { created: 1, updated: 0 } }]) {
        const app = load(() => ({ status: 200, body }));
        app.storage.syncToken = 'token-de-prueba';
        await app.send({ action: 'saveClave', record: record('a') });
        await app.send({ action: 'saveClave', record: record('b') });
        assert.equal((await app.send({ action: 'manualSync' })).result.reason, 'unconfirmed');
        assert.equal((await app.history()).length, 2);
    }
});

test('limpia también lo que una versión anterior ya sincronizó, sin reenviarlo', async () => {
    const app = load();
    Object.assign(app.storage, { syncToken: 'token-de-prueba', claveHistory: [record('vieja', { synced: true })] });
    assert.equal((await app.send({ action: 'manualSync' })).result.ok, true);
    assert.deepEqual([app.requests.length, (await app.history()).length], [0, 0]);
});

test('la alarma es diaria a las 08:00 de Lima', async () => {
    const app = load();
    for (const [now, next] of [['2026-12-28T12:59:00Z', '2026-12-28T13:00:00.000Z'], ['2026-12-28T13:00:00Z', '2026-12-29T13:00:00.000Z']]) {
        await app.sync.ensureDailyAutomaticSyncAlarm(new Date(now));
        const alarm = app.alarms.at(-1);
        assert.deepEqual([new Date(alarm.when).toISOString(), alarm.periodInMinutes], [next, 1440]);
    }
});

test('a las 08:00 sincroniza y limpia una vez al día; antes no', async () => {
    const app = load();
    Object.assign(app.storage, { syncToken: 'token-de-prueba', claveHistory: [record('a')] });
    const run = (now) => app.sync.runAutomaticSyncIfNeeded({ now: new Date(now) });
    assert.equal((await run('2026-12-28T12:59:00Z')).reason, 'before-window');
    assert.equal((await app.history()).length, 1);
    assert.equal((await run('2026-12-28T13:00:00Z')).synced, 1);
    assert.equal((await app.history()).length, 0);
    assert.equal((await run('2026-12-28T15:00:00Z')).reason, 'already-done');
    assert.equal((await run('2026-12-29T13:00:00Z')).ok, true);
});

test('si la sincronización automática falla, conserva las claves y reintenta', async () => {
    const app = load(() => ({ status: 500, body: {} }));
    // Ventana siempre abierta: la hora real de la prueba no debe influir.
    const automatic = app.sync.runAutomaticSyncIfNeeded;
    app.sync.runAutomaticSyncIfNeeded = (options) => automatic({ ...options, now: new Date('2026-12-28T14:00:00Z') });
    Object.assign(app.storage, { syncToken: 'token-de-prueba', claveHistory: [record('a')] });
    app.listeners.alarm({ name: app.sync.DAILY_SYNC_ALARM_NAME });
    await app.send({ action: 'checkAutomaticSync' });
    assert.equal(app.alarms.at(-1).delayInMinutes, 30);
    assert.equal((await app.history()).length, 1);
    assert.equal('lastAutomaticSyncDate' in app.storage, false);
});

test('las claves pendientes quedan cifradas, también las que guardó una versión anterior', async () => {
    const app = load();
    app.storage.claveHistory = [record('antigua')];
    app.listeners.installed();
    await app.send({ action: 'saveClave', record: record('nueva', { clave: '9042' }) });
    const stored = JSON.stringify(app.storage.claveHistory);
    for (const secret of ['2580', '9042', '12345678', '00000001']) assert.equal(stored.includes(secret), false, secret);
    assert.deepEqual((await app.history()).map(({ id, clave }) => [id, clave]), [['antigua', '2580'], ['nueva', '9042']]);
});

test('sin aceptar el aviso no sincroniza sola y el icono avisa; al aceptar se quita', async () => {
    const app = load();
    delete app.storage.consentVersion;
    app.storage.syncToken = 'token-de-prueba';
    app.listeners.installed();
    assert.equal((await app.send({ action: 'checkAutomaticSync' })).result.reason, 'no-consent');
    assert.equal(app.requests.length, 0);
    await app.send({ action: 'acceptConsent' });
    assert.deepEqual([app.badges[0], app.badges.at(-1), await app.sync.hasConsent()], ['!', '', true]);
});
