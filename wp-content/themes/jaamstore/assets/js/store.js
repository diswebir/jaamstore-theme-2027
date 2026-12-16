(() => {
  const key = 'jaam-store-v1';
  const limits = { favorites: 100, compare: 4 };
  let state = {};
  function load() {
    try { state = JSON.parse(localStorage.getItem(key)) || {}; } catch { /* Keep in-memory selections. */ }
    if (typeof state !== 'object' || Array.isArray(state)) state = {};
    for (const name of Object.keys(limits)) {
      const ids = (Array.isArray(state[name]) ? state[name] : []).map(x => Number(x?.id ?? x));
      state[name] = [...new Set(ids.filter(id => Number.isSafeInteger(id) && id > 0))].slice(0, limits[name]);
    }
  }
  function sync() {
    document.querySelectorAll('[data-store]').forEach(button => {
      const selected = state[button.dataset.store]?.includes(Number(button.dataset.id));
      button.setAttribute('aria-pressed', String(!!selected));
      const label = button.querySelector('span');
      if (label) label.textContent = selected ? 'حذف از مقایسه' : 'افزودن به مقایسه';
    });
    window.dispatchEvent(new CustomEvent('jaam:state', {detail:state}));
  }
  document.addEventListener('click', event => {
    const button = event.target.closest('[data-store]');
    if (!button) return;
    const { store, id } = button.dataset;
    const list = state[store];
    if (!Array.isArray(list) || !limits[store]) return;
    const index = list.indexOf(Number(id));
    if (index >= 0) list.splice(index,1);
    else if (list.length >= limits[store]) {
      window.jaamToast?.(`حداکثر ${limits[store].toLocaleString('fa-IR')} کالا قابل انتخاب است.`);
      return;
    } else list.push(Number(id));
    try { localStorage.setItem(key, JSON.stringify(state)); } catch { /* Storage disabled. */ }
    sync();
  });
  window.addEventListener('storage', e => { if (!e.key || e.key === key) { load(); sync(); } });
  load(); sync();
  if (window.jQuery) window.jQuery(document.body).on('added_to_cart', (_,fragments,hash,button) => {
    const link = button?.[0];
    if (!link?.matches('.product-card .add-button') || !window.JaamShop?.cart) return;
    link.href = JaamShop.cart;
    link.classList.remove('ajax_add_to_cart','add_to_cart_button');
    link.classList.add('added');
    link.setAttribute('aria-label','مشاهده سبد خرید');
    link.textContent = '✓';
  });
})();
