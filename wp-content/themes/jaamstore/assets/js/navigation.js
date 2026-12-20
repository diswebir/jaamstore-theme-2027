const fa = (n) => Number(n).toLocaleString('fa-IR');
const node = (tag, cls, text = '') => {
  const el = document.createElement(tag);
  el.className = cls;
  el.textContent = text;
  return el;
};
function link(url, cls, title) {
  const a = node('a', cls, title);
  const href = new URL(url, location.href);
  if (['http:', 'https:'].includes(href.protocol)) a.href = href;
  return a;
}
function cycle(items, target, step) {
  items[(items.indexOf(target) + step + items.length) % items.length]?.focus();
}
function search(box) {
  const input = box.querySelector('input'),
    panel = box.querySelector('.search-panel'),
    results = panel.querySelector('.results'),
    clear = box.querySelector('.icon-button');
  let timer, request;
  function toggle(open) {
    clearTimeout(timer);
    request?.abort();
    box.classList.toggle('is-open', open);
    panel.hidden = clear.hidden = !open;
    box.querySelector('kbd').hidden = open;
    input.setAttribute('aria-expanded', String(open));
  }
  function shop(query) {
    const url = new URL(input.form.action);
    url.searchParams.set('q', query);
    return url.href;
  }
  input.form.onsubmit = (e) => {
    e.preventDefault();
    location.assign(shop(input.value.trim()));
  };
  function render({ categories = [], products, total }, query) {
    results.replaceChildren();
    if (categories.length) {
      const pills = node('div', 'search-pills');
      for (const c of categories.slice(0, 3)) pills.append(link(c.url, '', c.title));
      results.append(pills);
    }
    if (!products.length) results.append(node('p', 'lookup-state', 'نتیجه‌ای پیدا نشد'));
    for (const p of products.slice(0, 5)) {
      const item = link(p.url, 'lookup-item'),
        text = node('span', 'lookup-text');
      if (p.image) {
        const img = new Image();
        img.alt = '';
        img.src = p.image;
        item.append(img);
      }
      const specs = [
        ['storage', 'حافظه'],
        ['ram', 'رم'],
      ]
        .map(([key, label]) => {
          const values = [p[key]].flat().filter((n) => Number(n) > 0);
          return values.length ? `${label} ${values.map(fa).join(' / ')} گیگابایت` : '';
        })
        .filter(Boolean)
        .join(' • ');
      text.append(node('b', '', p.title || p.name), node('small', '', p.caption || specs));
      item.append(
        text,
        node(
          'span',
          'lookup-price',
          p.mode === 'buy' ? `${fa(p.price)} تومان` : p.mode === 'inquiry' ? 'استعلام قیمت' : 'ناموجود',
        ),
      );
      results.append(item);
    }
    results.append(link(shop(query), 'search-all', `مشاهده همه نتایج (${fa(total)})`));
  }
  function update() {
    toggle(true);
    const query = input.value.trim();
    panel.querySelector('.suggestions').hidden = !!query;
    results.replaceChildren();
    if (!query) return;
    results.append(node('p', 'lookup-state loading', 'در حال جستجو…'));
    request = new AbortController();
    const { signal } = request;
    timer = setTimeout(async () => {
      try {
        const url = new URL(box.dataset.api, location.href);
        url.searchParams.set('q', query);
        url.searchParams.set('limit', '5');
        const response = await fetch(url, { signal });
        if (!response.ok) throw Error();
        const data = await response.json();
        if (!signal.aborted) render(data, query);
      } catch {
        if (signal.aborted) return;
        const retry = node('button', 'lookup-state', 'تلاش دوباره');
        retry.onclick = update;
        results.replaceChildren(retry);
      }
    }, 180);
  }
  input.onfocus = input.onclick = () => {
    if (panel.hidden) update();
  };
  input.oninput = update;
  clear.onclick = () => {
    input.value = '';
    toggle(false);
  };
  document.addEventListener('keydown', (e) => {
    if (
      e.key === '/' &&
      ( !box.closest('.frame-item') || input.getClientRects().length ) &&
      !e.ctrlKey &&
      !e.metaKey &&
      !e.altKey &&
      !e.target.closest('input,textarea,select,[contenteditable]') &&
      !document.querySelector('dialog[open]')
    ) {
      e.preventDefault();
      input.focus();
      if (panel.hidden) update();
    }
    if (panel.hidden || !box.contains(e.target)) return;
    if (e.key === 'Escape') {
      input.focus();
      toggle(false);
      input.blur();
    }
    if (['ArrowUp', 'ArrowDown'].includes(e.key)) {
      e.preventDefault();
      cycle(
        [input, ...panel.querySelectorAll('a,button')].filter((el) => !el.closest('[hidden]')),
        e.target,
        e.key === 'ArrowDown' ? 1 : -1,
      );
    }
  });
  for (const type of ['click', 'focusin'])
    document.addEventListener(type, (e) => {
      if (!e.composedPath().includes(box)) toggle(false);
    });
}
function mega(nav) {
  const container = nav.querySelector('.mega-container'),
    shade = document.querySelector('.mega-shade');
  const menu = container.querySelector('.mega-menu'),
    triggers = [...nav.querySelectorAll('.nav-choice')],
    rail = [...nav.querySelectorAll('.mega-rail button')],
    pages = [...nav.querySelectorAll('.mega-content')];
  let timer,
    locked = false,
    owner,
    activeIndex = -1,
    last = scrollY;
  function close() {
    clearTimeout(timer);
    locked = false;
    container.hidden = shade.hidden = true;
    owner?.setAttribute('aria-expanded', 'false');
    owner = null;
    activeIndex = -1;
  }
  function show(btn) {
    clearTimeout(timer);
    const index = Number(btn.dataset.group);
    const changed = container.hidden || activeIndex !== index;
    if (triggers.includes(btn)) {
      owner?.setAttribute('aria-expanded', 'false');
      owner = btn;
      owner.setAttribute('aria-expanded', 'true');
    }
    container.hidden = shade.hidden = false;
    pages.forEach((page, i) => {
      page.hidden = i !== index;
      rail[i].classList.toggle('chosen', i === index);
    });
    // The menu is its own vertical scroller. Never carry one category's scroll offset
    // into another category (or a fresh open), where it looks like the panel jumped.
    if (changed) menu.scrollTop = 0;
    activeIndex = index;
  }
  for (const btn of [...triggers, ...rail]) {
    const side = rail.includes(btn);
    btn.onmouseenter = () => {
      clearTimeout(timer);
      if (!locked || side) timer = setTimeout(() => show(btn), side ? 140 : container.hidden ? 165 : 115);
    };
    btn.onmouseleave = () => clearTimeout(timer);
    btn.onclick = () => {
      if (locked && owner === btn) return close();
      show(btn);
      locked = true;
    };
  }
  nav.onmouseenter = () => clearTimeout(timer);
  nav.onmouseleave = () => {
    clearTimeout(timer);
    if (!locked) timer = setTimeout(close, 220);
  };
  nav.querySelectorAll('.mega-heading button').forEach(
    (btn) =>
      (btn.onclick = () => {
        owner?.focus();
        close();
      }),
  );
  for (const type of ['click', 'focusin'])
    document.addEventListener(type, (e) => {
      if (!nav.contains(e.target)) close();
    });
  window.addEventListener(
    'scroll',
    () => {
      if (scrollY > last) close();
      last = scrollY;
    },
    { passive: true },
  );
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && !container.hidden) {
      owner?.focus();
      close();
      return;
    }
    if (!rail.length || !nav.contains(e.target) || !e.key.startsWith('Arrow')) return;
    const t = e.target,
      down = e.key === 'ArrowDown',
      left = e.key === 'ArrowLeft',
      vertical = down || e.key === 'ArrowUp';
    e.preventDefault();
    if (t.closest('.nav-row')) {
      if (!vertical) cycle([...nav.querySelectorAll('.nav-row a,.nav-row button')], t, left ? 1 : -1);
      else if (triggers.includes(t)) {
        show(t);
        rail[t.dataset.group].focus();
      }
    } else if (t.closest('.mega-rail')) {
      if (vertical) {
        cycle(rail, t, down ? 1 : -1);
        show(document.activeElement);
      } else if (left) nav.querySelector('.mega-content:not([hidden]) a')?.focus();
      else owner?.focus();
    } else if (t.closest('.mega-content')) {
      if (e.key === 'ArrowRight') nav.querySelector('.chosen')?.focus();
      else cycle([...t.closest('.mega-content').querySelectorAll('a,button')], t, down || left ? 1 : -1);
    }
  });
}
// Match keyboard and reading order to the active board without cloning controls.
for (const flow of document.querySelectorAll('.frame-flow')) {
  const viewport = window.matchMedia('(max-width:959px)');
  const items = [...flow.querySelectorAll(':scope > .frame-item')];
  function arrange() {
    const prop = viewport.matches ? '--mobile' : '--desktop';
    const focused = flow.contains(document.activeElement) ? document.activeElement : null;
    const end = flow.querySelector('.frame-break');
    let anchor = flow.firstElementChild;
    for (const item of items.sort((a,b) => Number(a.style.getPropertyValue(prop)) - Number(b.style.getPropertyValue(prop)))) {
      if (item !== anchor) flow.insertBefore(item,anchor || end);
      anchor = item.nextElementSibling;
    }
    if (focused && focused !== document.activeElement) focused.focus({preventScroll:true});
  }
  arrange();
  viewport.addEventListener('change',arrange);
}
const box = document.querySelector('.header-search'),
  nav = document.querySelector('.desktop-nav');
if (box) search(box);
if (nav) mega(nav);
for (const button of document.querySelectorAll('.drawer-group > button'))
  button.onclick = () => {
    const child = button.nextElementSibling;
    child.hidden = !child.hidden;
    button.setAttribute('aria-expanded', String(!child.hidden));
  };
function counters() {
  let state;
  try {
    const user = document.querySelector('#jaam-api')?.dataset.user;
    const owner = localStorage.getItem('jaam-store-owner');
    state = window.jaam?.data ?? (user && owner && owner !== user ? null : JSON.parse(localStorage.getItem('jaam-store-v1')));
  } catch {
    state = window.jaam?.data;
  }
  for (const [key, list] of [
    ['wishlist', state?.favorites],
    ['compare', state?.compare],
  ]) {
    const count = Array.isArray(list) ? list.length : 0;
    for (const badge of document.querySelectorAll(`[data-count="${key}"]`)) {
      badge.hidden = !count;
      badge.textContent = fa(count);
    }
  }
}
counters();
window.addEventListener('storage', counters);
window.addEventListener('jaam:store', counters);
document.addEventListener('jaam:cart', ({ detail }) => {
  const fragments = detail?.fragments;
  const selector = 'i[data-count="cart"]';
  if (!fragments?.[selector]) return;
  const badge = new DOMParser().parseFromString(fragments[selector], 'text/html').querySelector(selector);
  if (badge)
    document.querySelectorAll(selector).forEach((el) => {
      el.hidden = badge.hidden;
      el.textContent = badge.textContent;
    });
});
