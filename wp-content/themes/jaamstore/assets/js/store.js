(() => {
  const key = 'jaam-store-v1';
  const limits = { favorites: 100, compare: 4, cart: 50 };
  const qty = { min: 1, max: 20 };
  const empty = () => ({ favorites: [], compare: [], cart: [] });
  let state = empty();
  let touched = false;
  let ready = false;
  let collapsed = '';
  let postTimer = 0;
  let postToken = 0;

  // ---------- helpers shared with compare.js / orders.js ----------
  const fa = value => String(value).replace(/[0-9]/g, d => '۰۱۲۳۴۵۶۷۸۹'[Number(d)]);
  const latin = value => String(value)
    .replace(/[۰-۹]/g, d => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)))
    .replace(/[٠-٩]/g, d => String('٠١٢٣٤٥٦٧٨٩'.indexOf(d)));
  const numberFormat = typeof Intl !== 'undefined' && Intl.NumberFormat
    ? new Intl.NumberFormat('fa-IR') : null;
  const money = amount => `<bdi class="jaam-amount">${numberFormat
    ? numberFormat.format(Number(amount) || 0)
    : fa(Number(amount || 0).toLocaleString('en-US'))}</bdi> <small>تومان</small>`;
  const normalizeSearch = value => latin(value)
    .toLowerCase()
    .replace(/ي|ى/g, 'ی')
    .replace(/ك/g, 'ک')
    .replace(/آ/g, 'ا')
    .replace(/[ً-ٰـ]/g, '')
    .replace(/[-_+|.()،,/]/g, ' ')
    .replace(/\s+/g, ' ')
    .trim();

  const icon = (name, size = 18) => {
    const body = window.JaamIcons?.bodies?.[name];
    if (!body) return '';
    return `<svg width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${body}</svg>`;
  };

  // ---------- state normalization ----------
  const productId = entry => Number(
    typeof entry === 'object' && entry ? entry.id ?? entry.product?.id ?? 0 : entry,
  );
  const validProduct = entry => typeof entry === 'object' && entry
    && Number.isSafeInteger(Number(entry.id)) && Number(entry.id) > 0;

  function normalize(raw) {
    const next = empty();
    if (!raw || typeof raw !== 'object' || Array.isArray(raw)) return next;
    for (const list of ['favorites', 'compare']) {
      const seen = new Set();
      for (const entry of Array.isArray(raw[list]) ? raw[list] : []) {
        const id = productId(entry);
        if (!id || seen.has(id)) continue;
        seen.add(id);
        const product = typeof entry === 'object' && entry ? { ...entry, id } : { id };
        next[list].push(product);
        if (next[list].length >= limits[list]) break;
      }
    }
    const seenCart = new Set();
    for (const entry of Array.isArray(raw.cart) ? raw.cart : []) {
      const id = productId(entry);
      if (!id || seenCart.has(id) || !validProduct(entry)) continue;
      seenCart.add(id);
      const source = typeof entry.product === 'object' && entry.product ? entry.product : entry;
      const quantity = Math.max(qty.min, Math.min(qty.max, Number(entry.quantity) || qty.min));
      next.cart.push({ ...source, id, quantity });
      if (next.cart.length >= limits.cart) break;
    }
    return next;
  }

  const cartCount = () => state.cart.reduce((sum, item) => sum + (item.quantity || 1), 0);

  function persist() {
    try { localStorage.setItem(key, JSON.stringify(state)); } catch { /* Storage disabled. */ }
  }

  function emit() {
    renderWishlist(state);
    syncButtons();
    renderBadges();
    renderTray();
    window.dispatchEvent(new CustomEvent('jaam:state', { detail: state }));
  }

  // The wishlist grid is server-rendered; keep it in step with the session —
  // drop removed hearts and clone the suggestion card for a new one.
  function renderWishlist(state) {
    const grid = document.querySelector('[data-wishlist-grid]');
    if (!grid) return;
    const favorites = Array.isArray(state.favorites) ? state.favorites : [];
    const ids = new Set(favorites.map(item => Number(item.id)));
    grid.querySelectorAll('.product-card[data-product]').forEach(card => {
      let id = 0;
      try { id = Number(JSON.parse(card.dataset.product).id); } catch { id = 0; }
      if (!ids.has(id)) card.remove();
    });
    const rail = document.querySelector('[data-wishlist-rail]');
    ids.forEach(id => {
      const present = Array.from(grid.querySelectorAll('.product-card[data-product]')).some(card => {
        try { return Number(JSON.parse(card.dataset.product).id) === id; } catch { return false; }
      });
      if (present || !rail) return;
      const source = Array.from(rail.querySelectorAll('.product-card[data-product]')).find(card => {
        try { return Number(JSON.parse(card.dataset.product).id) === id; } catch { return false; }
      });
      if (source) grid.prepend(source.cloneNode(true));
    });
    const empty = document.querySelector('[data-wishlist-empty]');
    const nothing = ids.size < 1;
    grid.hidden = nothing;
    if (empty) empty.hidden = !nothing;
    syncButtons();
  }

  function commit() {
    touched = true;
    persist();
    emit();
    schedulePost();
  }

  // ---------- server sync ----------
  const endpoint = path => `${(window.JaamRest?.url || '').replace(/\/$/, '')}/${path}`;
  const headers = () => {
    const out = { 'Content-Type': 'application/json' };
    if (window.JaamRest?.nonce) out['X-WP-Nonce'] = window.JaamRest.nonce;
    return out;
  };

  async function getState(timeoutMs = 3500) {
    const controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    const timer = controller && setTimeout(() => controller.abort(), timeoutMs);
    try {
      const response = await fetch(endpoint('state'), {
        cache: 'no-store',
        headers: headers(),
        signal: controller ? controller.signal : undefined,
      });
      if (!response.ok) return null;
      return await response.json();
    } catch { return null; } finally { clearTimeout(timer); }
  }

  function schedulePost() {
    clearTimeout(postTimer);
    const token = ++postToken;
    postTimer = setTimeout(() => {
      if (token !== postToken || !touched) return;
      fetch(endpoint('state'), {
        method: 'POST',
        headers: headers(),
        body: JSON.stringify({
          favorites: state.favorites.map(p => p.id),
          compare: state.compare.map(p => p.id),
          cart: state.cart.map(item => ({ id: item.id, quantity: item.quantity })),
        }),
      }).catch(() => {});
    }, 180);
  }

  async function restore() {
    let local = null;
    try {
      const cached = JSON.parse(localStorage.getItem(key) || 'null');
      if (cached && typeof cached === 'object' && !Array.isArray(cached)) local = normalize(cached);
    } catch { /* A browser may have disabled storage. */ }
    const remote = await getState();
    if (touched) return; // The customer already acted while we waited.
    const serverState = remote && typeof remote === 'object' ? normalize(remote) : null;
    const serverHasData = serverState
      && (serverState.favorites.length || serverState.compare.length || serverState.cart.length);
    if (serverHasData) {
      // Live server state wins: it carries current prices and stock.
      state = serverState;
    } else if (local) {
      state = local;
      touched = true;
      schedulePost(); // Adopt this device's history into the session.
    } else {
      state = serverState || empty();
    }
    ready = true;
    emit();
  }

  // ---------- rendering: header badges ----------
  function renderBadges() {
    const counts = { favorites: state.favorites.length, cart: cartCount(), compare: state.compare.length };
    document.querySelectorAll('[data-count]').forEach(node => {
      const value = counts[node.dataset.count];
      if (value === undefined) return;
      node.textContent = fa(value);
      node.hidden = value < 1;
    });
    document.querySelectorAll('[data-detail]').forEach(node => {
      const which = node.dataset.detail;
      if (which === 'favorites' || which === 'compare') {
        node.textContent = `${fa(state[which].length)} محصول`;
      } else if (which === 'cart') {
        node.textContent = `${fa(cartCount())} کالا`;
      }
    });
    const wishlistCount = document.querySelector('[data-wishlist-count]');
    if (wishlistCount) wishlistCount.textContent = `${fa(state.favorites.length)} محصول`;
  }

  // ---------- rendering: compare tray ----------
  const trayName = product => String(product.name || `کالا ${product.id}`);

  function renderTray() {
    const tray = document.querySelector('[data-tray]');
    const mini = document.querySelector('[data-tray-mini]');
    if (!tray && !mini) return;
    const count = state.compare.length;
    const hidden = count < 1;
    if (tray) {
      tray.hidden = hidden || collapsed === 'on';
      const counter = tray.querySelector('[data-tray-count]');
      if (counter) counter.textContent = fa(count);
      const holder = tray.querySelector('[data-tray-products]');
      if (holder) {
        holder.innerHTML = state.compare.map(product => `
          <div>
            <img src="${String(product.image || '').replace(/"/g, '&quot;')}" alt="" width="38" height="38" loading="lazy">
            <span>${escapeHtml(trayName(product))}</span>
            <button type="button" data-tray-remove="${product.id}" aria-label="حذف ${escapeHtml(trayName(product))} از مقایسه">${icon('x', 16)}</button>
          </div>`).join('');
      }
    }
    if (mini) {
      mini.hidden = hidden || collapsed !== 'on';
      const counter = mini.querySelector('[data-tray-mini-count]');
      if (counter) counter.textContent = fa(count);
    }
  }

  function escapeHtml(value) {
    return String(value)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  // ---------- rendering: pressed states ----------
  function syncButtons() {
    document.querySelectorAll('[data-store]').forEach(button => {
      const list = state[button.dataset.store];
      const selected = Array.isArray(list) && list.some(item => productId(item) === Number(button.dataset.id));
      button.setAttribute('aria-pressed', String(selected));
      const label = button.querySelector('span');
      if (label) {
        const base = button.dataset.store === 'compare' ? 'مقایسه' : 'علاقه‌مندی';
        label.textContent = selected ? `حذف از ${base}` : `افزودن به ${base}`;
      }
    });
  }

  // ---------- actions ----------
  const find = (list, id) => list.findIndex(item => productId(item) === id);

  function toggleFavorite(product) {
    const id = productId(product);
    if (!id) return;
    const index = find(state.favorites, id);
    if (index < 0 && state.favorites.length >= limits.favorites) {
      window.jaamToast?.('لیست علاقه‌مندی‌ها پر است');
      return;
    }
    if (index >= 0) state.favorites.splice(index, 1);
    else state.favorites.push(typeof product === 'object' ? { ...product, id } : { id });
    window.jaamToast?.(index >= 0 ? 'از علاقه‌مندی‌ها حذف شد' : 'به علاقه‌مندی‌ها اضافه شد');
    commit();
  }

  function toggleCompare(product) {
    const id = productId(product);
    if (!id) return;
    const index = find(state.compare, id);
    if (index < 0 && state.compare.length >= limits.compare) {
      window.jaamToast?.('حداکثر ۴ محصول قابل مقایسه است');
      return;
    }
    if (index >= 0) state.compare.splice(index, 1);
    else state.compare.push(typeof product === 'object' ? { ...product, id } : { id });
    window.jaamToast?.(index >= 0 ? 'از مقایسه حذف شد' : 'به مقایسه اضافه شد');
    commit();
  }

  function clearCompare() {
    if (!state.compare.length) return;
    state.compare = [];
    collapsed = '';
    commit();
  }

  function addCart(product) {
    const id = productId(product);
    if (!id) return false;
    if (!product || product.canOrder === false) {
      window.jaamToast?.('برای این کالا موجودی را استعلام کنید');
      return false;
    }
    if (find(state.cart, id) >= 0) return true;
    state.cart.push({ ...(typeof product === 'object' ? product : {}), id, quantity: qty.min });
    window.jaamToast?.('به سبد خرید اضافه شد');
    commit();
    return true;
  }

  function changeQuantity(id, amount) {
    const index = find(state.cart, id);
    if (index < 0) return;
    const next = Math.max(qty.min, Math.min(qty.max, (state.cart[index].quantity || 1) + amount));
    if (next === state.cart[index].quantity) return;
    state.cart[index].quantity = next;
    commit();
  }

  function removeCart(id) {
    const index = find(state.cart, id);
    if (index < 0) return;
    state.cart.splice(index, 1);
    window.jaamToast?.('از سبد خرید حذف شد');
    commit();
  }

  function clearCart() {
    if (!state.cart.length) return;
    state.cart = [];
    commit();
  }

  // ---------- interaction wiring ----------
  document.addEventListener('click', event => {
    const storeButton = event.target.closest('[data-store]');
    if (storeButton) {
      const { store, id } = storeButton.dataset;
      const card = storeButton.closest('[data-product]');
      let product = null;
      try { product = card ? JSON.parse(card.dataset.product) : null; } catch { product = null; }
      if (!product || productId(product) !== Number(id)) product = { id: Number(id) };
      if (store === 'favorites') toggleFavorite(product);
      else if (store === 'compare') toggleCompare(product);
      else if (store === 'cart') addCart(product);
      return;
    }
    // WooCommerce's own add-to-cart links join the session cart too.
    const wcLink = event.target.closest('a.add_to_cart_button, a.add_to_cart');
    if (wcLink && !wcLink.dataset.jaamSynced) {
      const card = wcLink.closest('[data-product]');
      if (card) {
        try { addCart(JSON.parse(card.dataset.product)); } catch { /* Not our card. */ }
      }
      return;
    }
    const trayRemove = event.target.closest('[data-tray-remove]');
    if (trayRemove) {
      const id = Number(trayRemove.dataset.trayRemove);
      const product = state.compare.find(item => productId(item) === id);
      if (product) toggleCompare(product);
      return;
    }
    if (event.target.closest('[data-tray-clear]')) {
      clearCompare();
      return;
    }
    if (event.target.closest('[data-tray-fold]')) {
      collapsed = 'on';
      renderTray();
      return;
    }
    if (event.target.closest('[data-tray-mini]')) {
      collapsed = '';
      renderTray();
    }
  });

  window.addEventListener('storage', event => {
    if (event.key && event.key !== key) return;
    let raw = null;
    try { raw = JSON.parse(localStorage.getItem(key) || 'null'); } catch { return; }
    if (!raw || typeof raw !== 'object') return;
    state = normalize(raw);
    emit();
  });

  // ---------- public surface for the other bundles ----------
  window.JaamStore = {
    get state() { return state; },
    get ready() { return ready; },
    fa,
    latin,
    money,
    normalizeSearch,
    icon,
    escapeHtml,
    limits,
    qty,
    productId,
    syncButtons,
    toggleFavorite,
    toggleCompare,
    clearCompare,
    addCart,
    changeQuantity,
    removeCart,
    clearCart,
    cartCount,
    normalize,
    emit,
    endpoint,
    headers,
  };

  load();
  sync();
  restore();

  function load() {
    try { state = normalize(JSON.parse(localStorage.getItem(key) || 'null')); }
    catch { state = empty(); }
  }

  function sync() {
    syncButtons();
    renderBadges();
    renderTray();
    window.dispatchEvent(new CustomEvent('jaam:state', { detail: state }));
  }

  if (window.jQuery) window.jQuery(document.body).on('added_to_cart', (_, fragments, hash, button) => {
    const link = button?.[0];
    if (!link?.matches('.product-card .add-button') || !window.JaamShop?.cart) return;
    link.href = JaamShop.cart;
    link.classList.remove('ajax_add_to_cart', 'add_to_cart_link', 'add_to_cart_button');
    link.classList.add('added');
    link.setAttribute('aria-label', 'مشاهده سبد خرید');
    link.dataset.jaamSynced = '1';
    link.textContent = '✓';
  });
})();
