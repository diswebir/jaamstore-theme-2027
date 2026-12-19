const { JSDOM } = require('jsdom');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { window: w } = new JSDOM(
  `<main data-variation-api="/variation"><div class="summary"><div class="price">base</div><form class="variations_form"><select name="attribute_color"><option value="">choose</option><option value="red">red</option><option value="blue">blue</option></select><input name="variation_id"><input name="quantity" value="4"><div class="single_variation"></div><button class="single_add_to_cart_button"></button><a href="#" class="reset_variations">reset</a></form></div></main>`,
  { runScripts: 'outside-only' },
);
const $ = (q) => w.document.querySelector(q);
const variant = {
  attributes: { attribute_color: 'red' },
  variation_id: 12,
  variation_is_active: true,
  variation_is_visible: true,
  is_in_stock: true,
  is_purchasable: true,
  price_html: 'red price',
  max_qty: 2,
};
$('form').dataset.product_variations = JSON.stringify([
  null, {}, { ...variant, attributes: [], variation_id: 99 }, { ...variant, attributes: {}, variation_is_active: false },
  variant,
  { ...variant, attributes: { attribute_color: 'blue' }, variation_id: 13, is_in_stock: false },
]);
$('.summary').insertAdjacentHTML('afterbegin', '<div class="jaam-color-data" data-key="attribute_color" data-colors="bad"></div>');
$('main').insertAdjacentHTML('afterbegin', '<form class="variations_form" data-product_variations="broken"></form>');
w.eval(fs.readFileSync('wp-content/themes/jaamstore/assets/js/variations.js', 'utf8'));
const buy = $('.single_add_to_cart_button');
assert.ok(buy.disabled);
assert.equal($('.color-options').getAttribute('aria-label'), 'attribute_color');
$('.color-options button').click();
assert.equal($('[name=variation_id]').value, '12');
assert.equal($('.price').textContent, 'red price');
assert.equal($('[name=quantity]').value, '2');
assert.ok(!buy.disabled);
assert.equal($('.color-options button').getAttribute('aria-pressed'), 'true');
$('.color-options button:last-child').click();
assert.ok(buy.disabled);
$('select').value = '';
$('select').dispatchEvent(new w.Event('change', { bubbles:true }));
assert.equal($('[name=quantity]').max, '');
$('.reset_variations').click();
assert.equal($('.price').textContent, 'base');
assert.equal($('[name=variation_id]').value, '0');
assert.equal($('[name=quantity]').value, '4');
assert.equal($('[name=quantity]').max, '');
assert.ok(buy.classList.contains('disabled'));
console.log('Vanilla variation selection, availability, price, quantity, ARIA and reset OK');
w.close();
