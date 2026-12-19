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
for (const btn of all('[data-item]'))
  btn.onclick = () => {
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
  };
refresh();
for (const event of ['storage', 'jaam:store', 'pageshow']) window.addEventListener(event, refresh);
document.addEventListener('jaam:cart', ({ detail }) => {
  const el = detail?.button;
  if (detail?.action !== 'add' || !el?.closest('.product-card')) return;
  const cart = document.querySelector('.header-actions [data-count=cart]')?.closest('a');
  if (!cart) return;
  el.className = 'added';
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
for (const btn of all('[data-photo]'))
  btn.onclick = () => {
    for (const img of all('[data-current]')) img.src = btn.dataset.photo;
    for (const thumb of all('[data-photo]'))
      thumb.setAttribute('aria-pressed', String(btn.dataset.photo === thumb.dataset.photo));
  };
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
    if (dialog.open) dialog.close();
    form.querySelector(media.matches ? '.modal-inside' : '.filter-side').append(panel);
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
  for (const input of [low, high]) {
    input.oninput = () => {
      const n = digits(input.value);
      input.value = n ? Number(n).toLocaleString('fa-IR') : '';
      high.setCustomValidity(
        high.value && Number(digits(low.value)) > Number(digits(high.value))
          ? 'حداکثر قیمت باید بزرگ‌تر از حداقل باشد'
          : '',
      );
    };
    input.oninput();
  }
  form.addEventListener(
    'invalid',
    () => {
      if (media.matches && !dialog.open) dialog.showModal();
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
