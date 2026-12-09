/* Shared-station privacy lifecycle: no local storage or retained personal information. */
(() => {
    'use strict';
    const body = document.body;
    if (!body.classList.contains('kids-web-kiosk')) return;
    const reset = new URL(body.dataset.resetUrl, location.href);
    if (reset.origin !== location.origin || reset.protocol !== 'https:') return;
    const complete = body.dataset.complete === '1';
    const seconds = Number(body.dataset.sessionSeconds);
    const deadline = Date.now() + Math.max(0, Number.isFinite(seconds) ? seconds : 0) * 1000;
    let timer, leaving = false, idleDeadline = Date.now() + (complete ? 8000 : 120000);
    function scrub() {
        // Prevent previous documents from revealing a family's data on back/forward restore.
        for (const el of body.querySelectorAll('input,textarea')) el.value = '';
        body.replaceChildren();
    }
    function finish() {
        if (leaving) return;
        leaving = true;
        clearTimeout(timer);
        scrub();
        location.replace(reset.href);
    }
    function schedule() {
        clearTimeout(timer);
        const remaining = Math.min(deadline, idleDeadline) - Date.now();
        if (remaining <= 0) { finish(); return; }
        timer = setTimeout(finish, remaining);
    }
    function activity() {
        if (leaving || complete) return;
        if (Date.now() >= Math.min(deadline,idleDeadline)) { finish(); return; }
        idleDeadline = Date.now() + 120000;
        schedule();
    }
    for (const event of ['pointerdown','keydown','input','change','touchstart'])
        body.addEventListener(event, activity, { passive: true });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) return;
        if (Date.now() >= Math.min(deadline,idleDeadline)) finish();
        else schedule();
    });
    window.addEventListener('pagehide', () => { clearTimeout(timer); scrub(); });
    window.addEventListener('pageshow', event => { if (event.persisted) finish(); });
    // A server-rendered unavailable page retains its Return to station link.
    if (seconds > 0) schedule();
})();
