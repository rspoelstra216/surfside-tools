/* Render locally with the existing vendored QR generator; no network requests. */
(function () {
    'use strict';
    var el=document.querySelector('[data-claim-qr]');
    if (!el || typeof window.qrcode!=='function') return;
    var token=el.getAttribute('data-claim-qr');
    if (!/^skc1\.[0-9a-f]{32}\.[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{6}\.[0-9a-f]{64}$/.test(token)) return;
    try {
        var qr=window.qrcode(0,'M');
        qr.addData(token); qr.make();
        el.innerHTML=qr.createSvgTag(4,16);
    } catch (_) { el.hidden=true; }
}());
