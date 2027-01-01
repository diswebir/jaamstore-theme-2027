const all = (selector, root = document) => [...root.querySelectorAll(selector)];
const notify = (detail) => document.dispatchEvent(new CustomEvent('jaam:toast', { detail }));
const key = 'jaam-store-v1';
function state() {
  if (window.jaam?.data) return window.jaam.data;
  const user = document.querySelector('#jaam-api')?.dataset.user;
  const owner = localStorage.getItem('jaam-store-owner');
  if (user && owner && owner !== user) return { favorites: [], compare: [], cart: [] };
  const data = JSON.parse(localStorage.getItem(key) || '{}');
  if (!data || Array.isArray(data) || typeof data !== 'object') throw Error();
  for (const field of ['favorites', 'compare', 'cart']) if (!Array.isArray(data[field])) data[field] = [];
  return data;
}
function refresh() {
  try {
    const data = state();
    for (const btn of all('[data-item]')) {
      const item = JSON.parse(btn.dataset.item);
      btn.setAttribute('aria-pressed', String(data[btn.dataset.list].some((x) => x?.id === item.id)));
    }
  } catch {
    /* Storage may be blocked. */
  }
}
document.addEventListener('click', (event) => {
  const btn = event.target?.closest?.('[data-item]');
  if (!btn) return;
  try {
    if (window.jaam) return window.jaam.toggle(btn.dataset.list, JSON.parse(btn.dataset.item));
    const data = state(),
      item = JSON.parse(btn.dataset.item),
      list = data[btn.dataset.list];
    const i = list.findIndex((x) => x?.id === item.id);
    if (i >= 0) list.splice(i, 1);
    else {
      if (btn.dataset.list === 'compare' && list.length >= 4)
        return notify('حداکثر چهار محصول را می‌توانید مقایسه کنید');
      if (btn.dataset.list === 'favorites' && list.length >= 100) return notify('حداکثر ۱۰۰ علاقه‌مندی');
      list.push(item);
    }
    localStorage.setItem(key, JSON.stringify(data));
    window.dispatchEvent(new Event('jaam:store'));
  } catch {
    notify('ذخیره‌سازی در مرورگر در دسترس نیست');
  }
});
refresh();
for (const event of ['storage', 'jaam:store', 'pageshow']) window.addEventListener(event, refresh);
document.addEventListener('jaam:cart', ({ detail }) => {
  const el = detail?.button;
  if (detail?.action !== 'add' || !el?.closest('.product-card, .offer-card')) return;
  const cart = document.querySelector('.header-actions [data-count=cart]')?.closest('a');
  if (!cart) return;
  el.className = el.closest('.offer-card') ? 'offer-cart added' : 'added';
  el.href = cart.href;
  el.textContent = '✓';
  el.ariaLabel = 'مشاهده سبد خرید';
});
for (const banner of all('.main-banner')) {
  const slides = all('[data-slide]', banner),
    dots = all('.slide-dots button', banner);
  let index = 0,
    start;
  const show = (n) => {
    index = (n + slides.length) % slides.length;
    slides.forEach((s, i) => {
      s.hidden = i !== index;
      dots[i]?.setAttribute('aria-current', String(i === index));
    });
  };
  dots.forEach((b, i) => (b.onclick = () => show(i)));
  all('.slide-arrows button', banner).forEach((b, i) => (b.onclick = () => show(index + (i ? 1 : -1))));
  banner.onkeydown = (e) => {
    if (['ArrowLeft', 'ArrowRight'].includes(e.key)) {
      e.preventDefault();
      show(index + (e.key === 'ArrowLeft' ? 1 : -1));
    }
  };
  banner.ontouchstart = (e) => (start = e.touches[0].clientX);
  banner.ontouchend = (e) => {
    const diff = e.changedTouches[0].clientX - start;
    if (Math.abs(diff) > 45) show(index + (diff > 0 ? 1 : -1));
  };
}
for (const section of all('.rail-section')) {
  const rail = section.querySelector('.product-rail');
  all('.rail-arrows button', section).forEach(
    (btn, i) =>
      (btn.onclick = () => {
        if (!rail || rail.children.length < 2) return;
        const max = rail.scrollWidth - rail.clientWidth,
          x = Math.abs(rail.scrollLeft),
          step = Math.abs(rail.children[1].offsetLeft - rail.children[0].offsetLeft) * 2;
        const target = i
          ? x >= max - 2
            ? 0
            : Math.min(max, x + step)
          : x <= 2
            ? max
            : Math.max(0, x - step);
        rail.scrollTo({ left: -target, behavior: 'smooth' });
      }),
  );
}
const viewer = document.getElementById('image-viewer');
const viewerThumbs = viewer ? all('[data-photo]', viewer) : [];
const viewerCount = viewer?.querySelector('[data-viewer-count]');
const viewerStage = viewer?.querySelector('.image-viewer-stage');
const viewerImg = viewerStage?.querySelector('img[data-current]');
const loadedPhotos = new Set();
const preloadedPhotos = new Set();
let viewerToken = 0;
if (viewerImg?.complete && viewerImg.naturalWidth > 0 && viewerImg.getAttribute('src')) {
  loadedPhotos.add(viewerImg.getAttribute('src'));
}
const preloadPhoto = (url) => {
  if (!url || preloadedPhotos.has(url) || loadedPhotos.has(url) || typeof Image !== 'function') return;
  preloadedPhotos.add(url);
  const img = new Image();
  img.decoding = 'async';
  img.onload = () => loadedPhotos.add(url);
  img.src = url;
};
const preloadNeighbors = () => {
  if (viewerThumbs.length < 2) return;
  const idx = Math.max(0, viewerThumbs.findIndex((t) => t.getAttribute('aria-pressed') === 'true'));
  for (const offset of [1, -1]) {
    const neighbor = viewerThumbs[(idx + offset + viewerThumbs.length) % viewerThumbs.length];
    preloadPhoto(neighbor?.dataset.photo);
  }
};
const syncViewerCount = () => {
  if (!viewerCount || !viewerThumbs.length) return;
  const idx = viewerThumbs.findIndex((t) => t.getAttribute('aria-pressed') === 'true');
  const current = idx >= 0 ? idx + 1 : 1;
  viewerCount.textContent = `${current.toLocaleString('fa-IR')} / ${viewerThumbs.length.toLocaleString('fa-IR')}`;
};
const selectPhoto = (url, scroll = false) => {
  const token = ++viewerToken;
  const switching = viewerImg && viewerImg.getAttribute('src') !== url;
  if (viewerStage && viewerImg && switching && !loadedPhotos.has(url)) {
    viewerStage.dataset.loading = 'true';
    const done = (ok) => {
      if (ok) loadedPhotos.add(url);
      if (token === viewerToken) delete viewerStage.dataset.loading;
    };
    viewerImg.onload = () => done(true);
    viewerImg.onerror = () => done(false);
  } else if (viewerStage) {
    delete viewerStage.dataset.loading;
  }
  for (const img of all('[data-current]')) img.src = url;
  if (viewerStage && viewerImg && viewerImg.complete && viewerImg.naturalWidth > 0) {
    loadedPhotos.add(url);
    delete viewerStage.dataset.loading;
  }
  for (const thumb of all('[data-photo]'))
    thumb.setAttribute('aria-pressed', String(url === thumb.dataset.photo));
  syncViewerCount();
  if (viewer?.open) preloadNeighbors();
  if (scroll && viewer?.open) {
    const active = viewerThumbs.find((t) => t.dataset.photo === url);
    active?.scrollIntoView({ behavior: 'smooth', inline: 'nearest', block: 'nearest' });
  }
};
for (const btn of all('[data-photo]'))
  btn.onclick = () => selectPhoto(btn.dataset.photo, true);
if (viewer && viewerThumbs.length > 1) {
  const stepPhoto = (by) => {
    const idx = viewerThumbs.findIndex((t) => t.getAttribute('aria-pressed') === 'true');
    const next = (idx + by + viewerThumbs.length) % viewerThumbs.length;
    selectPhoto(viewerThumbs[next].dataset.photo, true);
  };
  viewer.querySelector('[data-viewer-prev]')?.addEventListener('click', () => stepPhoto(-1));
  viewer.querySelector('[data-viewer-next]')?.addEventListener('click', () => stepPhoto(1));
  viewer.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') {
      e.preventDefault();
      stepPhoto(e.key === 'ArrowLeft' ? 1 : -1);
    }
  });
}
document.addEventListener('click', (e) => {
  if (e.target.closest?.('[data-modal-open="image-viewer"]')) {
    syncViewerCount();
    preloadNeighbors();
  }
});
syncViewerCount();
all('#specs .segmented-tabs button').forEach(
  (btn, index, tabs) =>
    (btn.onclick = () => {
      tabs.forEach((tab, i) => tab.setAttribute('aria-pressed', String(i === index)));
      all('#specs [data-pane]').forEach((pane, i) => (pane.hidden = index !== i));
    }),
);
const form = document.querySelector('[data-catalog]');
if (form) {
  const media = matchMedia('(max-width:959px)'),
    dialog = form.querySelector('dialog'),
    panel = form.querySelector('.filter-form');
  const move = () => {
    if (dialog?.open) dialog.close();
    const mount = form.querySelector(media.matches ? '.modal-inside' : '.filter-side');
    if (panel && mount) mount.append(panel);
  };
  move();
  media.addEventListener('change', move);
  const [low, high] = all('[data-amount]', form);
  const digits = (s) =>
    s
      .replace(/[۰-۹]/g, (c) => c.charCodeAt(0) - 1776)
      .replace(/[٠-٩]/g, (c) => c.charCodeAt(0) - 1632)
      .replace(/\D/g, '')
      .slice(0, 15);
  for (const input of [low, high].filter(Boolean)) {
    input.oninput = () => {
      const n = digits(input.value);
      input.value = n ? Number(n).toLocaleString('fa-IR') : '';
      if (high) {
        high.setCustomValidity(
          low && high.value && Number(digits(low.value)) > Number(digits(high.value))
            ? 'حداکثر قیمت باید بزرگ‌تر از حداقل باشد'
            : '',
        );
      }
    };
    input.oninput();
  }
  form.addEventListener(
    'invalid',
    () => {
      if (media.matches && dialog && !dialog.open) dialog.showModal();
    },
    true,
  );
  form.addEventListener('formdata', (e) => {
    // FormData iterators are live: deleting a key can skip the next input.
    for (const key of new Set(e.formData.keys())) {
      const values = e.formData.getAll(key);
      if (!values.includes('')) continue;
      e.formData.delete(key);
      for (const value of values) if (value !== '') e.formData.append(key, value);
    }
  });
  let filterController;
  form.addEventListener('change', async (e) => {
    const toggle = e.target;
    if (!(toggle instanceof HTMLInputElement) || toggle.name !== 'available') return;
    const main = form.querySelector('.listing-main');
    if (!main) return;
    const targetUrl = new URL(form.getAttribute('action') || location.href, location.href);
    targetUrl.search = '';
    const fd = new FormData(form);
    for (const [k, v] of fd.entries()) {
      const val = typeof v === 'string' ? v.trim() : '';
      if (val && k !== 'paged') targetUrl.searchParams.append(k, val);
    }
    const activeSort = form.querySelector('.sort-choices button[aria-pressed="true"]')?.value;
    if (activeSort && !targetUrl.searchParams.has('sort')) targetUrl.searchParams.set('sort', activeSort);
    if (toggle.checked) targetUrl.searchParams.set('available', '1');
    else targetUrl.searchParams.delete('available');
    filterController?.abort();
    const controller = (filterController = new AbortController());
    const label = toggle.closest('.toggle-line');
    main.setAttribute('aria-busy', 'true');
    if (label) label.dataset.loading = 'true';
    try {
      const response = await fetch(targetUrl.toString(), {
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'fetch' },
        signal: controller.signal,
      });
      if (!response.ok) throw Error();
      const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
      if (controller.signal.aborted) return;
      const nextMain = doc.querySelector('[data-catalog] .listing-main');
      if (!nextMain) throw Error();
      main.innerHTML = nextMain.innerHTML;
      const count = document.querySelector('main h1 small');
      const nextCount = doc.querySelector('main h1 small');
      if (count && nextCount) count.textContent = nextCount.textContent;
      window.history?.replaceState?.(null, '', targetUrl.toString());
      refresh();
    } catch (error) {
      if (error?.name === 'AbortError') return;
      toggle.checked = !toggle.checked;
      notify('ارتباط برقرار نشد');
    } finally {
      if (filterController === controller) {
        filterController = null;
        main.removeAttribute('aria-busy');
        if (label) delete label.dataset.loading;
      }
    }
  });
}
for (const strip of all('[data-category-marquee]')) {
  const track = strip.querySelector('.category-strip-track');
  const group = track?.querySelector('.category-strip-group');
  if (!track || !group || !group.children.length) continue;
  const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
  const speed = 32;
  let clone = null;
  let lastCycle = 0;
  const disable = () => {
    delete strip.dataset.marquee;
    strip.style.removeProperty('--marquee-shift');
    strip.style.removeProperty('--marquee-duration');
    if (clone) {
      clone.remove();
      clone = null;
    }
    lastCycle = 0;
  };
  const update = () => {
    if (reducedMotion.matches) {
      disable();
      return;
    }
    const viewport = strip.clientWidth;
    if (!viewport) return;
    const active = strip.dataset.marquee === 'true';
    const trailingGap = active ? parseFloat(getComputedStyle(group).paddingInlineEnd) || 0 : 0;
    const naturalWidth = group.getBoundingClientRect().width - trailingGap;
    if (naturalWidth <= viewport + 2) {
      disable();
      return;
    }
    if (!clone) {
      clone = group.cloneNode(true);
      clone.setAttribute('aria-hidden', 'true');
      for (const link of all('a', clone)) {
        link.setAttribute('tabindex', '-1');
        if (link.getAttribute('aria-current') === 'page') {
          link.removeAttribute('aria-current');
          link.classList.add('is-current');
        }
      }
      track.append(clone);
    }
    strip.dataset.marquee = 'true';
    const cycle = group.getBoundingClientRect().width;
    if (!cycle || (active && Math.abs(cycle - lastCycle) < 0.5)) return;
    lastCycle = cycle;
    const direction = getComputedStyle(strip).direction === 'rtl' ? 1 : -1;
    const duration = Math.max(16, cycle / speed);
    strip.style.setProperty('--marquee-shift', `${(direction * cycle).toFixed(2)}px`);
    strip.style.setProperty('--marquee-duration', `${duration.toFixed(2)}s`);
  };
  update();
  if (typeof ResizeObserver === 'function') {
    new ResizeObserver(update).observe(strip);
  } else {
    window.addEventListener('resize', update);
  }
  reducedMotion.addEventListener('change', update);
  document.fonts?.ready.then(update);
}
for (const qty of all('.buy-box form.cart .quantity')) {
  const input = qty.querySelector('input.qty, input[name="quantity"]');
  if (!input || input.type === 'hidden' || qty.dataset.stepper === 'true') continue;
  qty.dataset.stepper = 'true';
  input.setAttribute('inputmode', 'numeric');

  const row = document.createElement('div');
  row.className = 'buy-qty-row';
  const label = document.createElement('span');
  label.className = 'buy-qty-label';
  label.textContent = 'تعداد';
  qty.before(row);
  row.append(label, qty);

  const inc = document.createElement('button');
  inc.type = 'button';
  inc.className = 'qty-btn qty-inc';
  inc.setAttribute('aria-label', 'افزایش تعداد');
  inc.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="M12 5v14"/></svg>';

  const dec = document.createElement('button');
  dec.type = 'button';
  dec.className = 'qty-btn qty-dec';
  dec.setAttribute('aria-label', 'کاهش تعداد');
  dec.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/></svg>';

  qty.prepend(inc);
  qty.append(dec);

  const bounds = () => {
    const rawStep = parseFloat(input.step);
    const step = rawStep > 0 ? rawStep : 1;
    const rawMin = parseFloat(input.min);
    const min = input.min !== '' && !Number.isNaN(rawMin) ? rawMin : 1;
    const rawMax = parseFloat(input.max);
    const max = input.max !== '' && !Number.isNaN(rawMax) ? rawMax : Infinity;
    const rawVal = parseFloat(input.value);
    return { step, min, max, val: Number.isNaN(rawVal) ? min : rawVal };
  };
  const sync = () => {
    const { min, max, val } = bounds();
    dec.disabled = input.disabled || val <= min;
    inc.disabled = input.disabled || val >= max;
  };
  const setVal = (next) => {
    const { min, max } = bounds();
    const clamped = Math.max(min, Math.min(max, next));
    input.value = String(clamped);
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
    sync();
  };
  dec.onclick = () => setVal(bounds().val - bounds().step);
  inc.onclick = () => setVal(bounds().val + bounds().step);
  input.addEventListener('input', sync);
  input.addEventListener('change', sync);
  qty.closest('form')?.addEventListener('change', sync);
  qty.closest('form')?.querySelector('.reset_variations')?.addEventListener('click', () => setTimeout(sync, 0));
  if (typeof MutationObserver === 'function') {
    new MutationObserver(sync).observe(input, { attributes: true, attributeFilter: ['min', 'max', 'step', 'disabled', 'value'] });
  }
  sync();
}
// Special offers showcase: live countdown timer and smooth RTL rail navigation.
for (const section of all('.offers-section')) {
  const timer = section.querySelector('[data-offers-timer]');
  if (timer) {
    const endTs = Number(timer.dataset.endTs || 0);
    const hEl = timer.querySelector('[data-h]');
    const mEl = timer.querySelector('[data-m]');
    const sEl = timer.querySelector('[data-s]');
    const padFa = (n) =>
      String(n)
        .padStart(2, '0')
        .replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[Number(d)]);
    const tick = () => {
      const diff = Math.max(0, endTs - Math.floor(Date.now() / 1000));
      if (diff <= 0) {
        timer.hidden = true;
        return false;
      }
      if (hEl) hEl.textContent = padFa(Math.min(99, Math.floor(diff / 3600)));
      if (mEl) mEl.textContent = padFa(Math.floor((diff % 3600) / 60));
      if (sEl) sEl.textContent = padFa(diff % 60);
      return true;
    };
    if (tick()) {
      const id = setInterval(() => {
        if (!tick()) clearInterval(id);
      }, 1000);
    }
  }
  const rail = section.querySelector('[data-offers-rail]');
  const prevBtn = section.querySelector('[data-offers-dir="prev"]');
  const nextBtn = section.querySelector('[data-offers-dir="next"]');
  if (!rail || (!prevBtn && !nextBtn)) continue;
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const updateArrows = () => {
    const max = Math.max(0, rail.scrollWidth - rail.clientWidth);
    const pos = Math.abs(rail.scrollLeft);
    const hasOverflow = max > 4;
    if (prevBtn) {
      prevBtn.disabled = !hasOverflow || pos <= 2;
      prevBtn.hidden = !hasOverflow;
    }
    if (nextBtn) {
      nextBtn.disabled = !hasOverflow || pos >= max - 2;
      nextBtn.hidden = !hasOverflow;
    }
  };
  let raf = 0;
  rail.addEventListener(
    'scroll',
    () => {
      if (raf) return;
      raf = requestAnimationFrame(() => {
        raf = 0;
        updateArrows();
      });
    },
    { passive: true },
  );
  const stepRail = (forward) => {
    if (rail.children.length < 1) return;
    const max = Math.max(0, rail.scrollWidth - rail.clientWidth);
    const current = Math.abs(rail.scrollLeft);
    const stride =
      rail.children.length >= 2
        ? Math.abs(rail.children[1].offsetLeft - rail.children[0].offsetLeft)
        : Math.max(220, rail.clientWidth * 0.75);
    const delta = stride * (rail.clientWidth >= 640 ? 2 : 1);
    const next = forward ? Math.min(max, current + delta) : Math.max(0, current - delta);
    rail.scrollTo({
      left: -next,
      behavior: reduced.matches ? 'auto' : 'smooth',
    });
  };
  prevBtn?.addEventListener('click', () => stepRail(false));
  nextBtn?.addEventListener('click', () => stepRail(true));
  if (typeof ResizeObserver === 'function') {
    new ResizeObserver(updateArrows).observe(rail);
  } else {
    window.addEventListener('resize', updateArrows);
  }
  updateArrows();
}
// Native Woo endpoint increments quantity atomically relative to the server cart.
document.addEventListener('click', async event => {
  const a = event.target.closest('.ajax_add_to_cart[data-cart-api]');
  if (!a || !window.jaam || window.wc_add_to_cart_params || event.defaultPrevented ||
      event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
  event.preventDefault();
  if (a.ariaBusy === 'true') return;
  a.ariaBusy = 'true';
  try {
    const response = await fetch(a.dataset.cartApi,{method:'POST',body:new URLSearchParams({product_id:a.dataset.product_id,quantity:'1'})});
    const result = await response.json();
    if (!response.ok || result.error || !result.fragments) throw Error();
    document.dispatchEvent(new CustomEvent('jaam:cart', {
      detail: { action: 'add', fragments: result.fragments, button: a },
    }));
  } catch { window.jaam.toast('سبد خرید را بررسی کنید'); }
  finally { a.ariaBusy='false'; }
});
