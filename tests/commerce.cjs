const assert = require('node:assert/strict'),
  fs = require('node:fs'),
  { JSDOM } = require('jsdom');
const markup = fs.readFileSync(process.argv[2], 'utf8');
const source = (name) => fs.readFileSync(`wp-content/themes/jaamstore/assets/js/${name}.js`, 'utf8');
const tick = () => new Promise((resolve) => setImmediate(resolve));
async function run(checkout) {
  const { window: w } = new JSDOM(markup, { url: 'https://example.test/', runScripts: 'outside-only' });
  const d = w.document,
    $ = (s) => d.querySelector(s),
    all = (s) => [...d.querySelectorAll(s)];
  if (checkout) $('[data-order-page=cart]').remove();
  else $('[data-order-page=checkout]').remove();
  const tray = d.createElement('aside');
  tray.className = 'compare-tray';
  tray.innerHTML =
    '<button data-collapse></button><button data-clear></button><strong></strong><div class="tray-products"></div>';
  d.body.append(tray, d.createElement('button'));
  tray.nextSibling.className = 'tray-mini';
  w.HTMLDialogElement.prototype.showModal = function () {
    this.open = true;
  };
  w.HTMLDialogElement.prototype.close = function () {
    this.open = false;
  };
  const products = [1, 2, 3, 4].map((id) => ({
    id,
    price: id * 100,
    title: 'مدل ' + id,
    name: 'آزمون',
    url: '/product',
    image: '/item.jpg',
    mode: id === 3 ? 'unavailable' : 'buy',
    brand: 'الف',
    specs: { ویژگی: { باتری: String(id), مشترک: 'بله', صفر: 0, ...(id === 1 ? {constructor:'نمونه'} : {}) } },
  }));
  const data = {
    favorites: [products[0]],
    compare: products.slice(0, 2),
    cart: [{ key: 'item', quantity: 1, parent: 1, product: products[0] }],
  };
  let pages = [],
    code;
  w.fetch = async (url, options) => {
    assert.ok(options.headers['X-WP-Nonce']);
    const path = url.searchParams.get('rest_route') || url.pathname;
    const body = JSON.parse(options.body || '{}');
    let response;
    if (path.endsWith('state')) {
      for (const field of ['compare', 'favorites'])
        if (body[field]) data[field] = products.filter((p) => body[field].includes(p.id));
      if (body.cart) {
        if (body.cart[0].quantity) data.cart[0].quantity = body.cart[0].quantity;
        else data.cart = [];
      }
      response = structuredClone(data);
    } else if (path.endsWith('catalog')) {
      assert.equal(url.searchParams.get('limit'), '20');
      pages.push(url.searchParams.get('page'));
      response = { products, pages: 2 };
    } else {
      if (options.method === 'GET') {
        assert.ok(!url.searchParams.has('mobile'));
        assert.equal(options.headers['X-Jaam-Mobile'], '09123456789');
      } else {
        assert.equal(body.first_name, 'خریدار');
        assert.equal(body.last_name, 'تست');
        assert.equal(body.national_code, '0079028748');
        data.cart = [];
      }
      response = { code: 'JM123', status: 'تکمیل شده', total: 123, date: 1704067200, mobile: '09123456789', national_code: '0079028748' };
    }
    return { ok: true, json: async () => response };
  };
  let renders = 0;
  w.addEventListener('jaam:render', () => renders++);
  w.eval(source('session'));
  w.eval(source('compare'));
  w.eval(source('orders'));
  await tick();
  const initial = renders;
  d.body.dispatchEvent(new w.CustomEvent('wc-blocks_removed_from_cart', { bubbles: true }));
  await tick();
  assert.equal(renders, initial + 1, 'one refresh per native Woo cart change');
  assert.equal(all('[data-wishlist] article').length, 1);
  assert.equal(all('.compare-product').length, 2);
  assert.equal(all('.compare-product small').length, 1);
  const same = () => all('.compare-spec').some((el) => el.textContent.includes('مشترک'));
  assert.ok(same());
  assert.ok(all('.compare-value').some(cell => cell.textContent === '0'));
  assert.ok(!$('.comparison-controls').parentElement.textContent.includes('[native code]'));
  $('.comparison-controls input[type=checkbox]').click();
  assert.ok(!same());
  const input = $('.comparison-controls input');
  input.value = 'باتری';
  input.oninput();
  assert.equal(all('.compare-spec').length, 1);
  $('[data-collapse]').click();
  assert.ok(tray.hidden);
  $('.tray-mini').click();
  assert.ok(!tray.hidden);
  $('.comparison-controls button').click();
  await tick();
  $('.picker-end button').click();
  await tick();
  assert.deepEqual(pages, ['1', '2']);
  all('.picker-items button')[2].click();
  await tick();
  assert.equal(all('.compare-product').length, 3);
  $('.comparison-controls button').click();
  await tick();
  all('.picker-items button')[3].click();
  await tick();
  assert.equal(all('.compare-product').length, 4);
  assert.equal(all('.comparison-controls button').length, 1);
  assert.equal(all('.compare-product button[aria-label]').length, 4);
  assert.ok($('.comparison-controls [role=switch]').checked);
  $('[data-clear]').click();
  await tick();
  assert.equal(all('.compare-start button').length, 2);
  assert.ok(tray.hidden);
  if (!checkout) {
    $('.cart-actions .quantity button').click();
    await tick();
    assert.equal(data.cart[0].quantity, 2);
    assert.match($('[data-total] .cost-line b').textContent,/۲۰۰/);
    assert.ok($('[data-empty-cart]').hidden);
    $('.cart-actions > button:last-child').click();
    await tick();
    assert.ok(!$('[data-empty-cart]').hidden && $('[data-order-page=cart]').hidden);
    assert.ok($('[data-empty-cart] .empty-state a[href]'));
  } else {
    const form = $('#inquiry');
    for (const [k, v] of Object.entries({
      first_name: 'خریدار',
      last_name: 'تست',
      national_code: '۰۰۷۹۰۲۸۷۴۸',
      mobile: '09123456789',
      email: 'buyer@example.test',
      country: 'IR',
      state: 'ESF',
      city: 'اصفهان',
      postcode: '۸۱۶۵۴۳۲۱۰۹',
      address_1: 'خیابان اصلی شهر، پلاک ۱۲',
    }))
      form.elements[k].value = v;
    Object.defineProperty(w.navigator, 'clipboard', { value: { writeText: async (text) => (code = text) } });
    await form.onsubmit({ preventDefault() {} });
    assert.equal($('.success-box bdi').textContent, 'JM123');
    assert.match($('[data-success-meta]').textContent, /۰۰۷۹۰۲۸۷۴۸/);
    $('.success-box button').click();
    assert.equal(code, 'JM123');
  }
  const track = $('#tracking');
  track.elements.mobile.value = '۰۹۱۲۳۴۵۶۷۸۹';
  track.elements.code.value = 'JM123';
  await track.onsubmit({ preventDefault() {} });
  assert.match($('.tracking-result').textContent, /تکمیل شده/);
  assert.match($('.tracking-result').textContent, /۱۴۰۲/);
  let finishOld;
  w.jaam.api = () => new Promise(resolve => { finishOld = resolve; });
  const older = track.onsubmit({ preventDefault() {} });
  w.jaam.api = async () => ({ status: 'جدید', date: 1700000000, total: 10 });
  await track.onsubmit({ preventDefault() {} });
  finishOld({ status: 'قدیمی', date: 1700000000, total: 5 });
  await older;
  assert.equal($('.tracking-result strong').textContent, 'جدید');
  w.close();
}
run(false)
  .then(() => run(true))
  .then(() =>
    console.log(
      'Commerce DOM: state, tray, comparison, picker, wishlist, cart, checkout, clipboard and Persian tracking OK',
    ),
  )
  .catch((e) => {
    console.error(e);
    process.exitCode = 1;
  });
