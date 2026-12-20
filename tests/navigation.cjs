// node tests/navigation.cjs <HTML from wordpress-navigation.php> (jsdom 26)
const { JSDOM } = require('jsdom');
const fs = require('node:fs');
const assert = require('node:assert/strict');
const { window: w } = new JSDOM(fs.readFileSync(process.argv[2], 'utf8'), {
  url: 'https://example.test/',
  runScripts: 'outside-only',
});
const d = w.document,
  $ = (selector) => d.querySelector(selector),
  all = (selector) => [...d.querySelectorAll(selector)];
let now = 0,
  id = 0;
const timers = new Map();
w.setTimeout = (fn, ms) => {
  timers.set(++id, { fn, due: now + ms });
  return id;
};
w.clearTimeout = (id) => timers.delete(id);
async function tick(ms) {
  now += ms;
  for (const [id, t] of timers)
    if (t.due <= now) {
      timers.delete(id);
      t.fn();
    }
  await new Promise((resolve) => setImmediate(resolve));
}
const pending = [];
w.fetch = (url, { signal }) => new Promise((resolve) => pending.push({ url, signal, resolve }));
const key = (key, target = d.activeElement) =>
  target.dispatchEvent(new w.KeyboardEvent('keydown', { key, bubbles: true, cancelable: true }));
const input = $('.header-search input'),
  panel = $('.search-panel');
const type = (text) => {
  input.value = text;
  input.dispatchEvent(new w.Event('input'));
};
const reply = (data) => pending.at(-1).resolve({ ok: true, json: async () => data });
w.HTMLDialogElement.prototype.showModal = function () {
  this.open = true;
};
w.HTMLDialogElement.prototype.close = function () {
  this.open = false;
};
w.eval(
  fs
    .readFileSync('wp-content/themes/jaamstore/assets/js/main.js', 'utf8')
    .replaceAll('export function', 'function'),
);
const flow = d.createElement('div');
flow.className = 'frame-flow';
flow.innerHTML = '<button class="frame-item" style="--desktop:0;--mobile:22">A</button><button class="frame-item" style="--desktop:1;--mobile:1">B</button><span class="frame-break"></span>';
d.body.append(flow);
const media = {matches:true,addEventListener:(_,fn)=>{media.change=fn;}};
w.matchMedia=()=>media;
w.eval(fs.readFileSync('wp-content/themes/jaamstore/assets/js/navigation.js', 'utf8'));
assert.equal(flow.textContent,'BA');
media.matches=false; media.change();
assert.equal(flow.textContent,'AB');
flow.remove();
const selector = 'i[data-count="cart"]';
const fragments = { [selector]: '<i data-count="cart">۳</i>' };
w.document.dispatchEvent(new w.CustomEvent('jaam:cart', { detail: { action: 'add', fragments } }));
assert.equal(w.document.querySelector(selector).textContent, '۳');
(async () => {
  key('/');
  assert.equal(d.activeElement, input);
  assert.ok(!panel.hidden);
  key('ArrowUp');
  assert.equal(d.activeElement, $('.suggestions .search-all'));
  key('ArrowDown');
  assert.equal(d.activeElement, input);
  type('a');
  await tick(179);
  assert.equal(pending.length, 0);
  await tick(1);
  assert.equal(pending.length, 1);
  type('گوشی');
  assert.ok(pending[0].signal.aborted);
  await tick(180);
  assert.equal(pending[1].url.searchParams.get('q'), 'گوشی');
  assert.equal(pending[1].url.searchParams.get('limit'), '5');
  reply({
    categories: Array(4).fill({ url: '/category', title: 'دسته' }),
    products: Array(6).fill({ title: '<i>text</i>', url: '/product', mode: 'buy', price: 120 }),
    total: 15,
  });
  await tick(0);
  assert.equal(all('.results .search-pills a').length, 3);
  assert.equal(all('.lookup-item').length, 5);
  assert.equal($('.lookup-text i'), null);
  assert.match($('.lookup-price').textContent, /۱۲۰/);
  assert.match($('.results .search-all').textContent, /۱۵/);
  pending[0].resolve({ ok: true, json: async () => ({ products: [], total: 0 }) });
  await tick(0);
  assert.equal(all('.lookup-item').length, 5);
  type('b');
  await tick(180);
  pending.at(-1).resolve({ ok: false });
  await tick(0);
  $('.results button').click();
  await tick(180);
  reply({ products: [], total: 0 });
  await tick(0);
  assert.match($('.results').textContent, /پیدا نشد/);
  key('Escape', input);
  assert.ok(panel.hidden);
  const trigger = $('.category-trigger'),
    box = $('.mega-container'),
    rail = all('.mega-rail button');
  trigger.onmouseenter();
  await tick(164);
  assert.ok(box.hidden);
  await tick(1);
  assert.ok(!box.hidden);
  const menu = $('.mega-menu');
  menu.scrollTop = 240;
  all('.nav-choice')[2].onmouseenter();
  await tick(114);
  assert.equal($('.chosen'), rail[0]);
  await tick(1);
  assert.equal($('.chosen'), rail[1]);
  assert.equal(menu.scrollTop, 0, 'hovering another category resets the old panel scroll offset');
  menu.scrollTop = 128;
  rail[1].onmouseenter();
  await tick(139);
  assert.equal(menu.scrollTop, 128, 'hovering within the active category preserves intentional scrolling');
  rail[2].onmouseenter();
  await tick(139);
  assert.equal($('.chosen'), rail[1]);
  await tick(1);
  assert.equal($('.chosen'), rail[2]);
  $('.desktop-nav').onmouseleave();
  await tick(219);
  assert.ok(!box.hidden);
  await tick(1);
  assert.ok(box.hidden);
  trigger.click();
  $('.desktop-nav').onmouseleave();
  await tick(300);
  assert.ok(!box.hidden);
  key('ArrowDown', trigger);
  key('ArrowDown');
  assert.equal(d.activeElement, rail[1]);
  key('ArrowLeft');
  assert.ok(d.activeElement.closest('.mega-content'));
  key('Escape');
  assert.ok(box.hidden);
  assert.equal(d.activeElement, trigger);
  menu.scrollTop = 260;
  trigger.click();
  assert.equal(menu.scrollTop, 0, 'a fresh open starts at the top of its menu');
  w.scrollY = 12;
  w.dispatchEvent(new w.Event('scroll'));
  assert.ok(box.hidden);
  $('.mobile-menu-button').click();
  assert.ok($('#phone-menu').open);
  $('#phone-menu [data-modal-close]').click();
  assert.ok(!$('#phone-menu').open);
  $('.mobile-bottom button').click();
  assert.ok($('#phone-menu').open);
  $('.drawer-group button').click();
  assert.ok(!$('.drawer-child').hidden);
  assert.equal(all('.mobile-bottom > *').length, 5);
  assert.equal(all('.drawer-shortcuts a').length, 4);
  w.localStorage.setItem('jaam-store-v1', JSON.stringify({ favorites: [1], compare: [1, 2] }));
  w.dispatchEvent(new w.Event('jaam:store'));
  assert.equal($('[data-count=wishlist]').textContent, '۱');
  assert.ok(all('[data-count=compare]').every((x) => x.textContent === '۲' && !x.hidden));
  console.log(
    'Navigation DOM: debounce, abort, results, retry, keyboard, hover timing, lock, scroll, drawer, counters OK',
  );
  w.close();
})().catch((err) => {
  console.error(err);
  process.exitCode = 1;
});
