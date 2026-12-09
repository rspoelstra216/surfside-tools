/* Progressive enhancement; without JavaScript all optional sections remain usable. */
(() => {
    const form = document.querySelector('.kids-web-guest');
    if (!form) return;
    const rows = Array.from(form.querySelectorAll('.kids-web-guest-child'));
    // Each child has an independent allergy choice. Do not submit stale details
    // while the field is hidden; keep draft text in the browser if toggled back.
    rows.forEach(row => {
        const status = row.querySelector('.kids-web-allergy-status');
        const details = row.querySelector('.kids-web-allergy-details');
        const field = details?.querySelector('textarea');
        if (!status || !field) return;
        const sync = () => {
            const reported = status.value === 'reported';
            details.hidden = !reported;
            field.disabled = !reported;
            field.required = reported;
        };
        status.addEventListener('change', sync);
        sync();
        field.addEventListener('invalid', () => { row.open = true; });
    });
    const add = form.querySelector('.kids-web-add-child');
    if (!add) return;
    const hasData = row => Array.from(row.querySelectorAll('input,select,textarea'))
        .some(field => !field.disabled && field.value !== '' && !(field.name.endsWith('[allergy_status]') && field.value === 'unknown'));
    const last = rows.reduce((n,row,i) => row.open || hasData(row) ? i : n, 0);
    rows.forEach((row,i) => { row.hidden = i > last; if (hasData(row)) row.open = true; });
    add.hidden = !rows.some(row => row.hidden);
    add.addEventListener('click', () => {
        const next = rows.find(row => row.hidden);
        if (!next) return;
        next.hidden = false;
        next.open = true;
        next.querySelector('input')?.focus();
        add.hidden = !rows.some(row => row.hidden);
    });
})();
