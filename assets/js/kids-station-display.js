/* Dedicated station display. No browser persistence, analytics or third-party requests. */
(function () {
    'use strict';

    const tokenPattern = /^v1\.([1-9][0-9]{0,17})\.([1-9][0-9]{0,10})\.[0-9a-f]{64}$/;
    const utcPattern = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/;
    function parseUTC(value) {
        if (typeof value !== 'string' || !utcPattern.test(value)) return NaN;
        const ms = Date.parse(value);
        return Number.isFinite(ms) && new Date(ms).toISOString().replace('.000Z', 'Z') === value ? ms : NaN;
    }

    // Derive a conservative local display lifetime using server timestamps and
    // measured request duration, not the tablet's wall clock.
    function validateReply(data, stationId, elapsedMs) {
        if (!data || data.protocol_version !== 1 || data.station_id !== stationId ||
            typeof data.name !== 'string' || typeof data.location !== 'string' ||
            !['qr_only', 'interactive'].includes(data.mode) || data.completion_enabled !== false ||
            typeof data.scan_token !== 'string' || !Number.isFinite(elapsedMs) || elapsedMs < 0) return null;
        const token = tokenPattern.exec(data.scan_token);
        const server = parseUTC(data.server_time), rotation = parseUTC(data.rotate_at), expiry = parseUTC(data.expires_at);
        if (!token || token[1] !== stationId || !Number.isFinite(server) || !Number.isFinite(rotation) || !Number.isFinite(expiry) ||
            Number(token[2]) !== Math.floor(server / 30000) ||
            rotation !== (Math.floor(server / 30000) + 1) * 30000 || expiry !== rotation + 30000) return null;
        // Time is reported to whole seconds. Discard the displayed QR before
        // the slot ends, rather than using the server's previous-slot grace.
        const lifetime = rotation - server - elapsedMs - 1000;
        if (lifetime <= 0 || lifetime > 30000) return null;
        return { token: data.scan_token, name: data.name, location: data.location, lifetime };
    }

    function drawQR(canvas, token, encoder) {
        const qr = encoder(0, 'M');
        qr.addData(token, 'Byte');
        qr.make();
        const count = qr.getModuleCount(), quiet = 4, scale = 10;
        const size = (count + 2 * quiet) * scale;
        canvas.width = size;
        canvas.height = size;
        const ctx = canvas.getContext('2d');
        if (!ctx) throw new Error('Canvas unavailable');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, size, size);
        ctx.fillStyle = '#000';
        for (let row = 0; row < count; row++) {
            for (let col = 0; col < count; col++) {
                if (qr.isDark(row, col)) ctx.fillRect((col + quiet) * scale, (row + quiet) * scale, scale, scale);
            }
        }
    }

    function mount(root, doc, win, encoder) {
        const get = id => doc.getElementById(id);
        const form = get('station-form'), setup = get('station-setup'), display = get('station-display');
        const idInput = get('station-id'), secretInput = get('station-secret');
        const canvas = get('station-qr'), placeholder = get('qr-placeholder'), status = get('station-status');
        const name = get('station-name'), location = get('station-location'), countdown = get('station-countdown');
        const stopButton = get('station-stop'), fullscreenButton = get('station-fullscreen');
        let credential = null, controller = null, generation = 0, timer = null, clock = null, deadline = 0;
        const endpoint = new URL(root.dataset.endpoint, win.location.href);
        const secure = endpoint.protocol === 'https:' && endpoint.origin === win.location.origin && win.location.protocol === 'https:';

        function clearCode(message) {
            if (clock !== null) win.clearInterval(clock);
            clock = null;
            deadline = 0;
            canvas.hidden = true;
            // Reset the canvas backing store; do not retain the old token.
            canvas.width = 0;
            canvas.height = 0;
            placeholder.hidden = false;
            placeholder.textContent = message;
            countdown.textContent = '';
        }
        function cancel(message) {
            generation++;
            if (controller) controller.abort();
            controller = null;
            if (timer !== null) win.clearTimeout(timer);
            timer = null;
            clearCode(message);
        }
        function disconnect(message) {
            cancel('Not connected.');
            credential = null;
            secretInput.value = '';
            idInput.value = '';
            setup.hidden = false;
            display.hidden = true;
            name.textContent = 'Check-in station';
            location.textContent = '';
            status.textContent = message;
        }
        function schedule(ms) {
            if (!credential || doc.hidden || win.navigator.onLine === false) return;
            if (timer !== null) win.clearTimeout(timer);
            timer = win.setTimeout(() => { timer = null; void refresh(); }, ms);
        }
        async function refresh() {
            if (!credential || !secure || doc.hidden || win.navigator.onLine === false || controller) return;
            const current = generation, activeCredential = credential;
            const request = new AbortController();
            controller = request;
            const started = win.performance.now();
            const timeout = win.setTimeout(() => request.abort(), 8000);
            try {
                const response = await win.fetch(endpoint.href, {
                    method: 'POST', cache: 'no-store', credentials: 'omit', redirect: 'error',
                    headers: { 'Content-Type': 'application/json', Authorization: 'Bearer ' + activeCredential.id + '.' + activeCredential.secret },
                    body: '{"protocol_version":1}', signal: request.signal
                });
                if (current !== generation || credential !== activeCredential || doc.hidden) return;
                if (response.status === 401 || response.status === 403) {
                    disconnect('Station authorization was rejected. Ask a Kids Administrator to reconnect.');
                    return;
                }
                if (!response.ok) throw new Error('Station unavailable');
                const data = await response.json();
                if (current !== generation || credential !== activeCredential || doc.hidden) return;
                const result = validateReply(data, activeCredential.id, win.performance.now() - started);
                if (!result) {
                    clearCode('Waiting for a fresh code…');
                    status.textContent = 'Waiting for a fresh station code.';
                    schedule(1500);
                    return;
                }
                drawQR(canvas, result.token, encoder);
                // Subtract rendering time too.
                deadline = started + (win.performance.now() - started) + result.lifetime;
                // validateReply already subtracts the request time, including JSON parsing.
                // Recompute using the server rotation boundary to include QR generation time.
                deadline = started + (parseUTC(data.rotate_at) - parseUTC(data.server_time)) - 1000;
                if (win.performance.now() >= deadline) {
                    clearCode('Waiting for a fresh code…');
                    schedule(1500);
                    return;
                }
                name.textContent = result.name;
                location.textContent = result.location;
                status.textContent = 'Station connected.';
                canvas.hidden = false;
                placeholder.hidden = true;
                if (clock !== null) win.clearInterval(clock);
                const tick = () => {
                    const remaining = deadline - win.performance.now();
                    if (remaining <= 0) {
                        clearCode('Refreshing code…');
                        schedule(1000);
                    } else {
                        countdown.textContent = 'New code in ' + Math.ceil(remaining / 1000) + ' seconds';
                    }
                };
                clock = win.setInterval(tick, 200);
                tick();
                // Timer may run before the next server slot, so blank first and
                // retry until a current code is returned. Never display old grace codes.
                schedule(Math.max(0, deadline - win.performance.now()));
            } catch (err) {
                if (current !== generation || credential !== activeCredential) return;
                clearCode('Connection interrupted. Waiting to reconnect…');
                status.textContent = 'Unable to reach the station service.';
                schedule(3000);
            } finally {
                win.clearTimeout(timeout);
                if (controller === request) controller = null;
            }
        }

        form.addEventListener('submit', event => {
            event.preventDefault();
            const id = idInput.value.trim(), secret = secretInput.value.trim();
            secretInput.value = '';
            if (!secure || typeof encoder !== 'function') {
                disconnect('The secure station display could not be loaded.');
                return;
            }
            if (!/^[1-9][0-9]{0,17}$/.test(id) || !/^[0-9a-f]{64}$/.test(secret)) {
                status.textContent = 'Enter a valid station ID and 64-character secret.';
                return;
            }
            cancel('Connecting securely…');
            credential = { id, secret };
            setup.hidden = true;
            display.hidden = false;
            status.textContent = 'Connecting…';
            void refresh();
        });
        stopButton.addEventListener('click', () => disconnect('Disconnected. Pair this tab again to continue.'));
        fullscreenButton.addEventListener('click', () => {
            if (doc.fullscreenElement && doc.exitFullscreen) void doc.exitFullscreen().catch(() => {});
            else if (root.requestFullscreen) void root.requestFullscreen().catch(() => { status.textContent = 'Use your browser’s full-screen controls.'; });
            else status.textContent = 'Use your browser’s full-screen controls.';
        });
        doc.addEventListener('visibilitychange', () => {
            if (doc.hidden) cancel('Display paused.');
            else if (credential) { cancel('Reconnecting…'); void refresh(); }
        });
        win.addEventListener('offline', () => {
            cancel('Offline. Waiting for connection…');
            status.textContent = 'Station offline.';
        });
        win.addEventListener('online', () => {
            if (credential) { cancel('Reconnecting…'); void refresh(); }
        });
        win.addEventListener('pagehide', () => disconnect('Not connected.'));
        // Pages restored from the back/forward cache must never retain pairing.
        win.addEventListener('pageshow', event => { if (event.persisted) disconnect('Reconnect this station.'); });
        if (!secure || typeof encoder !== 'function') {
            form.querySelector('button').disabled = true;
            status.textContent = 'The secure station display could not be loaded.';
        }
    }

    if (typeof module === 'object' && module.exports) module.exports = { validateReply, drawQR, mount };
    else {
        const root = document.getElementById('kids-station');
        if (root) mount(root, document, window, window.qrcode);
    }
})();
