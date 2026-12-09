'use strict';
const assert = require('node:assert/strict');
const { validateReply, drawQR, mount } = require('../assets/js/kids-station-display.js');
const encoder = require('../assets/js/vendor/qrcode-generator.js');
const now = 1800000000000;
const iso = ms => new Date(ms).toISOString().replace('.000Z', 'Z');
const token = 'v1.1.' + Math.floor(now / 30000) + '.' + 'a'.repeat(64);
const response = {
    protocol_version: 1, station_id: '1', name: 'Lobby station', location: 'Lobby',
    mode: 'qr_only', completion_enabled: false, scan_token: token,
    server_time: iso(now), rotate_at: iso(now + 30000), expires_at: iso(now + 60000),
};
assert.deepEqual(validateReply(response, '1', 500), { token, name: 'Lobby station', location: 'Lobby', lifetime: 28500 });
for (const bad of [
    { station_id: '2' }, { scan_token: token.replace('v1.1.', 'v1.2.') },
    { scan_token: token.replace(/a$/, 'z') }, { rotate_at: iso(now + 60000) },
    { expires_at: iso(now + 90000) }, { completion_enabled: true },
    { protocol_version: 2 }, { mode: 'invalid' }, { server_time: 'invalid' },
]) assert.equal(validateReply({ ...response, ...bad }, '1', 0), null);
assert.equal(validateReply(response, '1', 29000), null);
assert.equal(validateReply(response, '1', -1), null);
assert.equal(validateReply({ ...response, server_time: iso(now + 29000) }, '1', 0), null);

function eventTarget() {
    const handlers = {};
    return {
        hidden: false, value: '', textContent: '', disabled: false,
        addEventListener(type, fn) { (handlers[type] ||= []).push(fn); },
        emit(type, event = {}) { for (const fn of handlers[type] || []) fn(event); },
        querySelector() { return this; },
    };
}
function fixture() {
    const elements = {};
    const get = id => elements[id] ||= eventTarget();
    const rects = [];
    const ctx = { fillStyle: '', fillRect(...args) { rects.push([this.fillStyle, ...args]); } };
    const canvas = get('station-qr');
    canvas.getContext = () => ctx;
    const doc = Object.assign(eventTarget(), { getElementById: get });
    const pending = [];
    const timers = new Map();
    let counter = 0, time = 0;
    const win = Object.assign(eventTarget(), {
        location: { href: 'https://example.test/?surfside_kids_station_display=1', origin: 'https://example.test', protocol: 'https:' },
        navigator: { onLine: true },
        performance: { now: () => time },
        setTimeout(fn, ms) { const id = ++counter; timers.set(id, { fn, ms, interval: false }); return id; },
        clearTimeout(id) { timers.delete(id); },
        setInterval(fn, ms) { const id = ++counter; timers.set(id, { fn, ms, interval: true }); return id; },
        clearInterval(id) { timers.delete(id); },
        fetch(url, options) { return new Promise(resolve => pending.push({ url, options, resolve })); },
    });
    const root = { dataset: { endpoint: 'https://example.test/wp-json/surfside/v1/kids-station/browser-qr', pairEndpoint: 'https://example.test/wp-json/surfside/v1/kids-station/browser-pair' } };
    return { get, canvas, rects, doc, win, pending, timers, root, setTime(ms) { time = ms; } };
}
const qrFixture = fixture();
drawQR(qrFixture.canvas, token, encoder);
assert.equal(qrFixture.canvas.width, qrFixture.canvas.height);
assert.ok(qrFixture.canvas.width > 300);
assert.deepEqual(qrFixture.rects[0], ['#fff', 0, 0, qrFixture.canvas.width, qrFixture.canvas.height]);
assert.ok(qrFixture.rects.length > 100);
for (const [color,x,y,w,h] of qrFixture.rects.slice(1)) {
    assert.equal(color, '#000');
    assert.ok(x >= 40 && y >= 40);
    assert.ok(x+w <= qrFixture.canvas.width-40 && y+h <= qrFixture.canvas.height-40);
}
const settle = () => new Promise(resolve => setImmediate(resolve));
async function main() {
    const f = fixture();
    mount(f.root, f.doc, f.win, encoder);
    assert.equal(f.pending.length, 1, 'automatically checks existing pairing');
    assert.equal(f.pending[0].options.headers.Authorization, undefined, 'original secret not used for resume');
    assert.equal(f.pending[0].options.credentials, 'same-origin');
    f.pending[0].resolve({ ok: false, status: 401, json: async () => ({ code: 'kids_station_unavailable', data: { status: 401 } }) });
    await settle();
    assert.equal(f.get('station-setup').hidden, false);
    f.get('station-id').value = '1';
    f.get('station-secret').value = 'b'.repeat(64);
    f.get('station-form').emit('submit', { preventDefault() {} });
    assert.equal(f.pending.length, 2);
    assert.equal(f.get('station-secret').value, '');
    assert.equal(f.pending[1].options.headers.Authorization, 'Bearer 1.'+'b'.repeat(64));
    assert.equal(f.pending[1].options.credentials, 'same-origin');
    assert.equal(f.pending[1].options.redirect, 'error');
    assert.equal(f.pending[1].options.cache, 'no-store');
    assert.ok(!f.pending[1].url.includes('b'.repeat(64)));
    assert.ok(f.pending[1].url.endsWith('/browser-pair'));
    f.pending[1].resolve({ ok: true, status: 200, json: async () => ({ protocol_version: 1, paired: true, station_id: '1' }) });
    await settle();
    assert.equal(f.pending.length, 3);
    assert.equal(f.pending[2].options.headers.Authorization, undefined);
    f.pending[2].resolve({ ok: true, status: 200, json: async () => response });
    await settle();
    assert.equal(f.canvas.hidden, false);
    assert.equal(f.get('station-name').textContent, 'Lobby station');
    f.setTime(29001);
    const rotation = [...f.timers.entries()].find(([,t]) => !t.interval);
    assert.ok(rotation);
    f.timers.delete(rotation[0]); rotation[1].fn();
    assert.equal(f.canvas.hidden, true);
    assert.equal(f.canvas.width, 0);
    assert.equal(f.pending.length, 4);
    f.doc.hidden = true;
    f.doc.emit('visibilitychange');
    assert.equal(f.pending[3].options.signal.aborted, true);
    f.pending[3].resolve({ ok: true, status: 200, json: async () => response });
    await settle();
    assert.equal(f.canvas.hidden, true);
    f.doc.hidden = false;
    f.doc.emit('visibilitychange');
    assert.equal(f.pending.length, 5);
    f.pending[4].resolve({ ok: false, status: 401, json: async () => ({ code: 'kids_station_unavailable', data: { status: 401 } }) });
    await settle();
    assert.equal(f.get('station-setup').hidden, false);
    assert.equal(f.canvas.hidden, true);
    assert.equal(f.get('station-id').value, '');
    const restarted = fixture();
    mount(restarted.root, restarted.doc, restarted.win, encoder);
    restarted.pending[0].resolve({ ok: true, status: 200, json: async () => response });
    await settle();
    assert.equal(restarted.canvas.hidden, false, 'fresh page automatically restores pairing');
    assert.equal(restarted.get('station-setup').hidden, true);
    assert.equal(restarted.pending[0].options.headers.Authorization, undefined);
    restarted.win.emit('pagehide');
    assert.equal(restarted.canvas.hidden, true);
    restarted.win.emit('pageshow', { persisted: true });
    assert.equal(restarted.pending.length, 2, 'BFCache restore revalidates');
    const recovery = fixture();
    mount(recovery.root, recovery.doc, recovery.win, encoder);
    recovery.pending[0].resolve({ ok: true, status: 200, json: async () => response });
    await settle();
    assert.equal(recovery.canvas.hidden, false);
    recovery.win.emit('online');
    for (const [index, failure] of [
        { ok: false, status: 403, json: async () => { throw new Error('gateway HTML'); } },
        { ok: false, status: 401, json: async () => ({ code: 'rest_forbidden', data: { status: 401 } }) },
        { ok: false, status: 503 },
    ].entries()) {
        recovery.pending[index+1].resolve(failure);
        await settle();
        assert.equal(recovery.canvas.hidden, true);
        assert.equal(recovery.get('station-setup').hidden, true, 'transient failure must not prompt pairing');
        const retry = [...recovery.timers.entries()].find(([,t]) => !t.interval);
        assert.equal(retry[1].ms, 3000 * 2 ** index);
        recovery.timers.delete(retry[0]);
        retry[1].fn();
    }
    recovery.pending[4].resolve({ ok: true, status: 200, json: async () => response });
    await settle();
    assert.equal(recovery.canvas.hidden, false, 'saved cookie recovers without secret');
    recovery.win.emit('online');
    recovery.pending[5].resolve({ ok: false, status: 401, json: async () => ({ code: 'kids_station_unavailable', data: { status: 401 } }) });
    await settle();
    assert.equal(recovery.get('station-setup').hidden, false, 'explicit revocation still requires pairing');
    assert.equal(recovery.canvas.hidden, true);
    const universal = fixture();
    universal.win.location = { href: 'https://surfsidefellowship.org/?surfside_kids_station_display=1', origin: 'https://surfsidefellowship.org', protocol: 'https:' };
    universal.root.dataset.endpoint = 'https://surfsidefellowship.org/wp-json/surfside/v1/kids-station/browser-qr';
    universal.root.dataset.pairEndpoint = 'https://surfsidefellowship.org/wp-json/surfside/v1/kids-station/browser-pair';
    universal.root.dataset.universalQr = '1';
    let encoded;
    mount(universal.root, universal.doc, universal.win, (...args) => {
        const qr = encoder(...args), add = qr.addData.bind(qr);
        qr.addData = (value, mode) => { encoded = value; add(value, mode); };
        return qr;
    });
    universal.pending[0].resolve({ ok: true, status: 200, json: async () => response });
    await settle();
    assert.equal(encoded, 'https://surfsidefellowship.org/?surfside_kids_checkin=' + token);
    assert.equal(universal.canvas.hidden, false);
    assert.equal(universal.get('station-interactive').hidden, true, 'QR-only station hides local check-in');
    universal.win.emit('online');
    universal.pending[1].resolve({ ok: true, status: 200, json: async () => ({ ...response, mode: 'interactive', kiosk_proof: 'c'.repeat(64) }) });
    await settle();
    assert.equal(universal.get('station-interactive').hidden, false, 'interactive station offers local check-in');
    assert.equal(universal.get('station-kiosk-proof').value, 'c'.repeat(64));
    universal.win.emit('offline');
    assert.equal(universal.get('station-interactive').hidden, true, 'offline station hides local check-in');
    assert.equal(universal.get('station-kiosk-proof').value, '', 'clear proof when disconnected');
    const unsafe = fixture();
    unsafe.root.dataset.endpoint = 'https://third-party.test/qr';
    mount(unsafe.root, unsafe.doc, unsafe.win, encoder);
    unsafe.get('station-id').value = '1';
    unsafe.get('station-secret').value = 'b'.repeat(64);
    unsafe.get('station-form').emit('submit', { preventDefault() {} });
    assert.equal(unsafe.pending.length, 0);
    console.log('Station display persistent pairing, QR rendering and lifecycle checks passed.');
}
main().catch(err => { console.error(err); process.exitCode = 1; });
