const assert = require('node:assert/strict');
const fs = require('node:fs');
const { JSDOM } = require('jsdom');
const { window: w } = new JSDOM(fs.readFileSync(process.argv[2], 'utf8'), {
  url: 'https://store.test/',
  runScripts: 'outside-only',
});
const d = w.document,
  $ = (q) => d.querySelector(q),
  all = (q) => [...d.querySelectorAll(q)];
const media = {
  matches: false,
  listeners: [],
  addEventListener(type, fn) {
    if (type === 'change') this.listeners.push(fn);
  },
  change() {
    for (const fn of this.listeners) fn();
  },
};
w.matchMedia = () => media;
assert.equal(w.jQuery, undefined);
w.eval(fs.readFileSync('wp-content/themes/jaamstore/assets/js/store.js', 'utf8'));
const hero = $('.main-banner'),
  active = () => all('[data-slide]').findIndex((el) => !el.hidden);
assert.equal(active(), 0);
hero.dispatchEvent(new w.KeyboardEvent('keydown', { key: 'ArrowRight' }));
assert.equal(active(), 3);
$('.slide-arrows button:last-child').click();
assert.equal(active(), 0);
hero.ontouchstart({ touches: [{ clientX: 50 }] });
hero.ontouchend({ changedTouches: [{ clientX: 170 }] });
assert.equal(active(), 1);
all('.slide-dots button')[2].click();
assert.equal(active(), 2);
const rail = $('.product-rail');
Object.defineProperties(rail, { scrollWidth: { value: 900 }, clientWidth: { value: 500 } });
Object.defineProperty(rail.children[1], 'offsetLeft', { value: -100 });
rail.scrollTo = ({ left }) => (rail.scrollLeft = left);
const next = $('.rail-arrows button:last-child');
next.click();
assert.equal(rail.scrollLeft, -200);
next.click();
next.click();
assert.ok(rail.scrollLeft === 0);
const read = () => JSON.parse(w.localStorage.getItem('jaam-store-v1'));
const compare = [...rail.querySelectorAll('.compare-action')];
compare.forEach((el) => el.click());
assert.equal(read().compare.length, 4);
compare[0].click();
assert.equal(read().compare.length, 3);
$('.favorite-action').click();
assert.equal(read().favorites.length, 1);
$('.segmented-tabs button:last-child').click();
assert.equal($('.about-product').hidden, false);
all('[data-photo]')[1].click();
assert.ok(all('[data-current]').every((img) => img.src.endsWith('/two.jpg')));
const [min, max] = all('[data-amount]');
min.value = '۱۲۳۴۵';
min.oninput();
assert.equal(min.value, '۱۲٬۳۴۵');
max.value = '100';
max.oninput();
assert.ok(!max.validity.valid);
max.value = '20000';
max.oninput();
assert.ok(max.validity.valid);
media.matches = true;
media.change();
assert.ok($('.filter-sheet .filter-form'));
media.matches = false;
media.change();
assert.ok($('.filter-side .filter-form'));
const submit = new w.Event('formdata');
submit.formData = new w.FormData();
for (const [name,value] of [['min',''],['max',''],['brand',''],['brand','A'],['page_id','12']]) {
  submit.formData.append(name,value);
}
$('[data-catalog]').dispatchEvent(submit);
assert.ok(!submit.formData.has('min') && !submit.formData.has('max'));
assert.deepEqual([...submit.formData.getAll('brand')], ['A']);
assert.equal(submit.formData.get('page_id'), '12');
// Exercise the actual native AJAX path without a jQuery shim.
const buy = $('.ajax_add_to_cart');
const fragments = { 'i[data-count="cart"]': '<i data-count="cart">۱</i>' };
const changes = [];
d.addEventListener('jaam:cart', event => changes.push(event.detail));
w.jaam = { toast: assert.fail };
w.fetch = async () => ({ ok: true, json: async () => ({ fragments }) });
const cancelled = new w.MouseEvent('click', { bubbles: true, cancelable: true });
cancelled.preventDefault();
buy.dispatchEvent(cancelled);
assert.notEqual(buy.ariaBusy, 'true', 'respect earlier click cancellation');
buy.click();
setImmediate(async () => {
  assert.equal(changes.length, 1);
  assert.equal(changes[0].button, buy);
  assert.equal(changes[0].fragments, fragments);
  assert.ok(buy.classList.contains('added'));
  assert.equal(buy.textContent, '✓');
  // Exercise AJAX auto-apply on the "available" toggle switch.
  const form = $('[data-catalog]');
  if (form) {
    let toggle = form.querySelector('input[name="available"]');
    if (!toggle) {
      toggle = d.createElement('input');
      toggle.type = 'checkbox';
      toggle.name = 'available';
      toggle.value = '1';
      const lbl = d.createElement('label');
      lbl.className = 'toggle-line';
      lbl.append(toggle);
      form.querySelector('.filter-form').prepend(lbl);
    }
    let main = form.querySelector('.listing-main');
    if (!main) {
      main = d.createElement('div');
      main.className = 'listing-main';
      form.append(main);
    }
    const h1 = d.createElement('h1');
    const count = d.createElement('small');
    count.textContent = '۱۰ محصول';
    h1.append(count);
    form.before(h1);
    let requested = '';
    w.fetch = async (url) => {
      requested = String(url);
      return {
        ok: true,
        text: async () => '<html><body><main><h1>X <small>۲ محصول</small></h1><form data-catalog><div class="listing-main"><div class="product-grid"><article class="product-card" data-ajax="1"></article></div></div></form></main></body></html>',
      };
    };
    toggle.checked = true;
    toggle.dispatchEvent(new w.Event('change', { bubbles: true }));
    await new Promise(resolve => setTimeout(resolve, 20));
    assert.ok(requested.includes('available=1'), 'AJAX toggle includes available=1');
    assert.equal(count.textContent, '۲ محصول', 'AJAX toggle updates product count');
    assert.ok(main.querySelector('[data-ajax="1"]'), 'AJAX toggle replaces listing results');
    assert.equal(main.getAttribute('aria-busy'), null, 'clears aria-busy after AJAX');
    assert.ok(w.location.search.includes('available=1'), 'updates browser URL state');
  }
  console.log('Storefront DOM: slides, swipe, RTL loop, favorites, compare cap, native cart, tabs, gallery, Persian prices, responsive filters and AJAX availability OK');
  w.close();
});
