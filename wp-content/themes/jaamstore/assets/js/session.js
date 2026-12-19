const config = document.querySelector('#jaam-api')?.dataset;
if (config) {
  const key = 'jaam-store-v1',
    owner = 'jaam-store-owner';
  const fa = (n) => Number(n).toLocaleString('fa-IR');
  const toast = (detail) => document.dispatchEvent(new CustomEvent('jaam:toast', { detail }));
  function node(tag, text = '', cls = '') {
    const el = document.createElement(tag);
    el.textContent = text;
    el.className = cls;
    return el;
  }
  function button(text, fn, cls = '') {
    const b = node('button', text, cls);
    b.type = 'button';
    b.onclick = fn;
    return b;
  }
  function image(p) {
    const img = node('img');
    img.src = p.image;
    img.alt = p.title;
    img.loading = 'lazy';
    return img;
  }
  function link(p) {
    const a = node('a', p.title);
    try {
      const url = new URL(p.url, location.href);
      if (p.url && ['https:', 'http:'].includes(url.protocol)) a.href = url;
    } catch { /* Keep the product label usable without a malformed link. */ }
    return a;
  }
  function price(p) {
    return p.mode === 'buy' ? `${fa(p.price)} تومان` : p.mode === 'inquiry' ? 'استعلام قیمت' : 'ناموجود';
  }
  async function api(path, body, params = {}, headers = {}, signal) {
    const url = new URL(config.api + path, location.href);
    for (const [k, v] of Object.entries(params)) url.searchParams.set(k, v);
    const response = await fetch(url, {
      method: body ? 'POST' : 'GET',
      credentials: 'same-origin',
      cache: 'no-store',
      signal,
      headers: {
        'X-WP-Nonce': config.nonce,
        ...(body ? { 'Content-Type': 'application/json' } : {}),
        ...headers,
      },
      body: body ? JSON.stringify(body) : undefined,
    });
    const data = await response.json();
    if (!response.ok) throw Error(data?.message || 'ارتباط برقرار نشد');
    return data;
  }
  const empty = () => ({ favorites: [], compare: [], cart: [] });
  let data = empty(),
    serial = Promise.resolve(),
    revision = 0,
    collapsed = false;
  const tray = document.querySelector('.compare-tray'),
    mini = document.querySelector('.tray-mini');
  function render() {
    const count = data.cart.reduce((n, l) => n + l.quantity, 0);
    for (const [name, n] of Object.entries({
      cart: count,
      compare: data.compare.length,
      wishlist: data.favorites.length,
    }))
      for (const b of document.querySelectorAll(`[data-count="${name}"]`)) {
        b.hidden = !n;
        b.textContent = fa(n);
      }
    if (tray) {
      const items = data.compare;
      tray.hidden = !items.length || collapsed;
      mini.hidden = !items.length || !collapsed;
      mini.textContent = `مقایسه (${fa(items.length)}) ↑`;
      mini.onclick = () => {
        collapsed = false;
        render();
      };
      tray.querySelector('strong').textContent = `${fa(items.length)} از ۴ محصول`;
      tray.querySelector('[data-collapse]').onclick = () => {
        collapsed = true;
        render();
      };
      tray.querySelector('[data-clear]').onclick = () => setList('compare', []);
      const group = tray.querySelector('.tray-products');
      group.replaceChildren();
      for (const p of items) {
        const item = node('div');
        const remove = button('×', () => toggle('compare', p));
        remove.setAttribute('aria-label', `حذف ${p.title} از مقایسه`);
        item.append(image(p), node('span', p.title), remove);
        group.append(item);
      }
    }
    const list = document.querySelector('[data-wishlist]');
    if (list) {
      document.querySelector('[data-fav-count]').textContent = fa(data.favorites.length);
      document.querySelector('[data-no-favorites]').hidden = !!data.favorites.length;
      list.replaceChildren();
      for (const p of data.favorites) {
        const card = node('article', '', 'product-card'),
          a = link(p);
        a.className = 'card-data';
        a.prepend(image(p));
        card.append(
          a,
          node('p', p.caption),
          node('b', price(p)),
          button('حذف', () => toggle('favorites', p)),
          button(data.compare.some((x) => x.id === p.id) ? 'حذف از مقایسه' : 'مقایسه', () =>
            toggle('compare', p),
          ),
        );
        list.append(card);
      }
    }
    window.dispatchEvent(new CustomEvent('jaam:render', { detail: data }));
  }
  function validState(next) {
    const product = p => Number.isSafeInteger(p?.id) && p.id > 0;
    const list = (items, limit) => Array.isArray(items) && items.length <= limit && items.every(product) &&
      new Set(items.map(p => p.id)).size === items.length;
    return list(next?.favorites, 100) && list(next.compare, 4) &&
      Array.isArray(next.cart) && next.cart.every(line => product(line?.product) && Number.isFinite(line.quantity) && line.quantity > 0 && typeof line.key === 'string' && line.key.length > 0);
  }
  function publish(next) {
    if (!validState(next)) throw Error('اطلاعات نامعتبر است');
    data = next;
    try {
      localStorage.setItem(owner, config.user);
      localStorage.setItem(key, JSON.stringify(data));
    } catch {}
    window.dispatchEvent(new Event('jaam:store'));
    render();
  }
  // Never derive a replacement list from an empty placeholder after a failed first GET.
  const pending = [];
  let hydrated = false, loading = false;
  function receive(next) {
    publish(next);
    hydrated = true;
    for (const args of pending.splice(0)) toggle(...args);
  }
  function sync(body) {
    const current = ++revision;
    serial = serial.then(async () => {
      try {
        const next = await api('state', body);
        if (current === revision) receive(next);
      } catch (e) {
        toast(e.message);
        if (body && current === revision) {
          try {
            const restored = await api('state');
            if (current === revision) receive(restored);
          } catch {}
        }
      }
    });
    return serial;
  }
  function setList(name, items) {
    if (items.length > (name === 'compare' ? 4 : 100))
      return toast(name === 'compare' ? 'حداکثر چهار محصول قابل مقایسه است' : 'حداکثر ۱۰۰ علاقه‌مندی');
    const added = items.length > data[name].length;
    publish({ ...data, [name]: items });
    toast((name === 'compare' ? 'مقایسه' : 'علاقه‌مندی‌ها') + (added ? ' · اضافه شد' : ' · حذف شد'));
    sync({ [name]: items.map((p) => p.id) });
  }
  function toggle(name, p) {
    if (!hydrated) {
      pending.push([name, p]);
      if (!loading) hydrate(undefined, false);
      return;
    }
    const items = data[name];
    setList(name, items.some((x) => x.id === p.id) ? items.filter((x) => x.id !== p.id) : [...items, p]);
  }
  window.jaam = {
    api,
    sync,
    toggle,
    setList,
    render,
    fa,
    toast,
    node,
    button,
    image,
    link,
    price,
    get data() {
      return data;
    },
  };
  window.addEventListener('storage', (e) => {
    if (e.key === key && e.newValue) {
      try {
        if (localStorage.getItem(owner) === config.user && localStorage.getItem(key) === e.newValue) {
          const next = JSON.parse(e.newValue);
          if (!validState(next)) return;
          data = next;
          window.dispatchEvent(new Event('jaam:store'));
          render();
        }
      } catch {}
    }
  });
  window.addEventListener('pageshow', (e) => {
    if (e.persisted) sync();
  });
  document.addEventListener('jaam:cart', ({ detail }) => {
    if (!['add', 'remove'].includes(detail?.action)) return;
    toast(detail.action === 'add' ? 'به سبد خرید اضافه شد' : 'از سبد خرید حذف شد');
    sync();
  });
  // WooCommerce can publish native events for changes it handles itself.
  for (const action of ['add', 'remove']) {
    const type = action === 'add' ? 'wc-blocks_added_to_cart' : 'wc-blocks_removed_from_cart';
    document.addEventListener(type, () => {
      document.dispatchEvent(new CustomEvent('jaam:cart', { detail: { action } }));
    });
  }
  let migrate;
  try {
    const previous = localStorage.getItem(owner),
      cached = JSON.parse(localStorage.getItem(key));
    if (!previous && cached && config.user === '0') {
      migrate = {};
      for (const name of ['favorites', 'compare'])
        if (Array.isArray(cached[name])) {
          const ids = cached[name].map(p => p?.id).filter(id => Number.isSafeInteger(id) && id > 0);
          if (ids.length) migrate[name] = [...new Set(ids)].slice(0, name === 'compare' ? 4 : 100);
        }
    }
    if (previous !== config.user) localStorage.removeItem(key);
  } catch {}
  function hydrate(body, retry = true) {
    loading = true;
    sync(body).finally(() => {
      loading = false;
      if (!hydrated && pending.length) {
        if (retry) hydrate(undefined, false);
        else pending.length = 0; // Never replay failed clicks during an unrelated later refresh.
      }
    });
  }
  hydrate(migrate && Object.keys(migrate).length ? migrate : undefined);
  window.dispatchEvent(new Event('jaam:ready'));
}
