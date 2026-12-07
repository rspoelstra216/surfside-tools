/* Generate station pairing secrets locally, only on an explicit administrator click. */
(function () {
    'use strict';
    document.addEventListener('click', function (event) {
        const button = event.target.closest('[data-kids-generate-secret]');
        if (!button) return;
        const input = button.form && button.form.querySelector('input[name="station_secret"]');
        if (!input || !window.isSecureContext || !window.crypto || !window.crypto.getRandomValues) return;
        const bytes = window.crypto.getRandomValues(new Uint8Array(32));
        input.value = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
        input.type = 'text';
        input.focus();
        input.select();
    });
})();
