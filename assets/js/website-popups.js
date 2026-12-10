(() => {
  'use strict';
  const el = (tag, className, text) => {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text) node.textContent = text;
    return node;
  };
  const safeURL = value => {
    try {
      if (!value) return '';
      const url = new URL(value, window.location.origin);
      return ['http:', 'https:'].includes(url.protocol) && !url.username && !url.password ? url.href : '';
    } catch { return ''; }
  };
  function showPopup(item, preview = false) {
    const dialog = el('dialog', 'ss-public-popup');
    if (typeof dialog.showModal !== 'function' || document.querySelector('.ss-public-popup[open]')) return false;
    dialog.setAttribute('aria-labelledby', 'ss-public-popup-title');
    const close = el('button', 'ss-public-popup-close', '×');
    close.type = 'button';
    close.setAttribute('aria-label', 'Close announcement');
    close.addEventListener('click', () => dialog.close());
    const heading = el('h2', 'ss-public-popup-title', item.headline || 'Announcement');
    heading.id = 'ss-public-popup-title';
    const body = el('div', 'ss-public-popup-body');
    body.append(heading);
    if (item.message) body.append(el('p', 'ss-public-popup-message', item.message));
    const imageURL = safeURL(item.image_url);
    if (imageURL) {
      const image = el('img', 'ss-public-popup-image');
      image.src = imageURL; image.alt = item.image_alt || '';
      dialog.append(image);
    }
    const linkURL = safeURL(item.button_url);
    if (item.button_label && linkURL) {
      const link = el('a', 'ss-public-popup-button', item.button_label);
      link.href = linkURL;
      if (preview) link.addEventListener('click', e => e.preventDefault());
      body.append(link);
    }
    dialog.append(body, close);
    const oldFocus = document.activeElement;
    dialog.addEventListener('click', event => { if (event.target === dialog) {
      const r = dialog.getBoundingClientRect();
      if (event.clientX < r.left || event.clientX > r.right || event.clientY < r.top || event.clientY > r.bottom) dialog.close();
    }});
    dialog.addEventListener('close', () => { dialog.remove(); if (oldFocus instanceof HTMLElement) oldFocus.focus(); }, {once:true});
    document.body.append(dialog);
    try { dialog.showModal(); close.focus(); return true; } catch { dialog.remove(); return false; }
  }
  const config = window.surfsidePopupConfig;
  async function loadPublic() {
    if (!config || !config.endpoint || document.visibilityState === 'hidden') return;
    try {
      const response = await fetch(config.endpoint, {cache:'no-store', credentials:'same-origin'});
      if (!response.ok) return;
      const data = await response.json();
      const item = (data.campaigns || []).find(c => c.ends_at * 1000 > Date.now() &&
        (c.placement === 'all' || (c.placement === 'home' && config.home) || (c.placement === 'selected' && c.pages.includes(config.page))));
      if (!item) return;
      const key = 'surfside-popup:' + item.id;
      const mark = item.frequency === 'day' ? data.day : 'seen';
      let storage;
      try {
        storage = item.frequency === 'session' ? sessionStorage : localStorage;
        if (storage.getItem(key + ':' + item.frequency) === mark) return;
      } catch { storage = null; }
      if (showPopup(item) && storage) {
        try { storage.setItem(key + ':' + item.frequency, mark); } catch { /* storage unavailable; do not interrupt */ }
      }
    } catch { /* Banner and website remain usable if the request is blocked. */ }
  }
  function setupEditor() {
    const form = document.querySelector('[data-ss-popup-editor]');
    if (!form) return;
    const field = name => form.elements.namedItem('popup[' + name + ']');
    const image = form.querySelector('[data-ss-popup-image]');
    const pages = form.querySelector('[data-ss-popup-pages]');
    const placement = field('placement');
    const updatePages = () => { pages.hidden = placement.value !== 'selected'; };
    placement.addEventListener('change', updatePages); updatePages();
    form.querySelector('[data-ss-popup-select]').addEventListener('click', () => {
      if (!window.wp || !wp.media) return;
      const frame = wp.media({title:'Choose popup image', button:{text:'Use image'}, library:{type:'image'}, multiple:false});
      frame.on('select', () => {
        const selected = frame.state().get('selection').first().toJSON();
        field('image_id').value = selected.id;
        field('image_alt').value = selected.alt || '';
        image.src = selected.sizes?.large?.url || selected.url; image.hidden = false;
      });
      frame.open();
    });
    form.querySelector('[data-ss-popup-remove]').addEventListener('click', () => {
      field('image_id').value = '0'; field('image_alt').value = ''; image.removeAttribute('src'); image.hidden = true;
    });
    form.querySelector('[data-ss-popup-preview]').addEventListener('click', () => {
      showPopup({headline:field('headline').value, message:field('message').value,
        image_url:image.hidden ? '' : image.src, image_alt:field('image_alt').value,
        button_label:field('button_label').value, button_url:field('button_url').value}, true);
    });
    document.querySelector('[data-ss-popup-delete]')?.addEventListener('submit', e => {
      if (!window.confirm('Delete this popup campaign?')) e.preventDefault();
    });
  }
  function init() { setupEditor(); if (config) {
    if (document.visibilityState === 'hidden') {
      const visible = () => { if (document.visibilityState !== 'hidden') { document.removeEventListener('visibilitychange', visible); void loadPublic(); } };
      document.addEventListener('visibilitychange', visible);
    } else void loadPublic();
  }}
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once:true});
  else init();
})();
