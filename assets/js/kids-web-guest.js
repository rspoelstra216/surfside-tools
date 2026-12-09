/* Progressive enhancement; without JavaScript all optional sections remain usable. */
(() => {
    const form = document.querySelector('.kids-web-guest');
    if (!form) return;
    const rows = Array.from(form.querySelectorAll('.kids-web-guest-child'));
    const add = form.querySelector('.kids-web-add-child');
    if (!add) return;
    const hasData = row => Array.from(row.querySelectorAll('input,select,textarea'))
        .some(field => field.value !== '' && !(field.name.endsWith('[allergy_status]') && field.value === 'unknown'));
    const last = rows.reduce((n,row,i) => row.open || hasData(row) ? i : n, 0);
    rows.forEach((row,i) => { row.hidden = i > last; });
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
