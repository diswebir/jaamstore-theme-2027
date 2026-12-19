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
// Mixed UI types retain exact Woo values and wildcard matching, including a reset of the gallery.
const {window:shop} = new JSDOM(`<div class="detail-layout"><img data-current src="base.jpg"><img data-current src="base.jpg"><bdi data-current-sku>parent</bdi>
<div class="summary"><div class="jaam-color-data"></div><form class="variations_form">
<select name="attribute_pa_tone"><option value=""></option><option value="ocean">نام جدید</option><option value="red">قرمز</option></select>
<select name="attribute_size"><option value=""></option><option value="128 GB">128 GB</option></select>
<select name="attribute_style"><option value=""></option><option value="fabric">پارچه</option></select>
<input name="variation_id"><div class="single_variation"></div><button class="single_add_to_cart_button"></button><a class="reset_variations"></a></form></div></div>`,{runScripts:'outside-only'});
const find = q=>shop.document.querySelector(q);
find('.jaam-color-data').dataset.config=JSON.stringify({gallery:true,sku:true,summary:true,stock:'hide',clear:true,attributes:{
  attribute_pa_tone:{kind:'color',options:{ocean:{color:'#123456',second:'#112233',hint:'مات'}}},
  attribute_size:{kind:'select'},attribute_style:{kind:'image',options:{fabric:{image:'/fabric.webp'}}}
}});
const ocean={...variant,attributes:{attribute_pa_tone:'ocean',attribute_size:'',attribute_style:'fabric'},sku:'OCEAN',image:{full_src:'/ocean.jpg'}};
find('form').dataset.product_variations=JSON.stringify([ocean,{...ocean,attributes:{...ocean.attributes,attribute_pa_tone:'red'},is_in_stock:false}]);
shop.eval(fs.readFileSync('wp-content/themes/jaamstore/assets/js/variations.js','utf8'));
assert.equal(find('.color-options i').style.backgroundColor,'rgb(18, 52, 86)');
assert.match(find('.color-options i').style.backgroundImage,/linear-gradient/);
assert.equal(find('.color-options button:last-child').hidden,true);
assert.equal(find('[name=attribute_size]').hidden,false);
find('.color-options button').click();
find('[name=attribute_size]').value='128 GB';
find('.color-options img').click();
assert.equal(find('[name=variation_id]').value,'12');
assert.equal(find('[data-current-sku]').textContent,'OCEAN');
assert.match(find('.jaam-choices').textContent,/مات/);
assert.deepEqual([...shop.document.querySelectorAll('[data-current]')].map(x=>x.getAttribute('src')),['/ocean.jpg','/ocean.jpg']);
find('.color-options button').click();
assert.equal(find('[name=variation_id]').value,'0');
assert.equal(find('[data-current]').getAttribute('src'),'base.jpg');
assert.equal(find('[data-current-sku]').textContent,'parent');
shop.close();
console.log('Woo native dropdown + wildcard, two-tone, texture, hidden stock, SKU, gallery and clear OK');
