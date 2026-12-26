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
// Proposal 2: compact swatch-only circles inside .buy-box table.variations with inline active label, tooltip, and compact native <select> for non-swatch attributes.
const {window:buyWin} = new JSDOM(`<div class="detail-layout"><aside class="summary buy-box">
<div class="jaam-color-data" data-key="pa_color"></div>
<form class="variations_form"><table class="variations"><tbody>
<tr><th class="label"><label for="pa_color">رنگ بندی</label></th><td class="value"><select id="pa_color" name="attribute_pa_color"><option value="">choose</option><option value="black" selected>(مشکی)Black</option><option value="orange">Sunset Orange(نارنجی)</option></select></td></tr>
<tr><th class="label"><label for="pa_storage">حافظه</label></th><td class="value"><select id="pa_storage" name="attribute_pa_storage"><option value="">choose</option><option value="64" selected>۶۴ گیگ</option><option value="128">۱۲۸ گیگ</option></select></td></tr>
</tbody></table><input name="variation_id"><div class="single_variation"></div><button class="single_add_to_cart_button"></button><a class="reset_variations"></a></form></aside></div>`,{runScripts:'outside-only'});
const qb = q=>buyWin.document.querySelector(q);
qb('.jaam-color-data').dataset.colors=JSON.stringify([{title:'(مشکی)Black',color:'#242630'},{title:'Sunset Orange(نارنجی)',color:'#ee782d'}]);
qb('.jaam-color-data').dataset.config=JSON.stringify({default:'auto',shape:'round',size:'medium',stock:'show',summary:true,clear:true,attributes:{
  attribute_pa_color:{kind:'auto',label:'رنگ بندی',options:{}},
  attribute_pa_storage:{kind:'auto',label:'حافظه',options:{}}
}});
qb('form').dataset.product_variations=JSON.stringify([
  {...variant,attributes:{attribute_pa_color:'black',attribute_pa_storage:'64'},variation_id:101,is_in_stock:true},
  {...variant,attributes:{attribute_pa_color:'orange',attribute_pa_storage:'64'},variation_id:102,is_in_stock:false}
]);
buyWin.eval(fs.readFileSync('wp-content/themes/jaamstore/assets/js/variations.js','utf8'));
assert.equal(qb('.color-options').classList.contains('has-swatches'),true);
assert.equal(qb('.color-options button').classList.contains('is-swatch-only'),true);
assert.equal(qb('.color-options button bdi').classList.contains('screen-reader-text'),true);
assert.equal(qb('.color-options button').dataset.tip,'(مشکی)Black');
assert.equal(qb('.jaam-selected-value bdi').textContent,'(مشکی)Black');
assert.equal(qb('[name=attribute_pa_storage]').hidden,false,'non-swatch auto attribute stays compact select in buy-box');
assert.equal(qb('[name=attribute_pa_storage]').classList.contains('jaam-compact-select'),true);
qb('.color-options button:last-child').click();
assert.equal(qb('.jaam-selected-value bdi').textContent,'Sunset Orange(نارنجی)');
qb('.reset_variations').click();
assert.equal(qb('.jaam-selected-value').hidden,true);
assert.equal(qb('.reset_variations').hidden,true);
buyWin.close();
console.log('Compact buy-box swatches, active label, tooltip, native select fallback and reset OK');
// Proposal 1: middle-column picker panel with swatch circles, option chips, mirror select, and compact buy-box.
const {window:midWin} = new JSDOM(`<div class="detail-layout" data-variant-layout="middle">
<section class="detail-main"><div class="jaam-variant-slot" data-variant-slot hidden></div></section>
<aside class="summary buy-box"><div class="price">base</div>
<div class="jaam-color-data" data-key="pa_color"></div>
<form class="variations_form"><table class="variations"><tbody>
<tr><th class="label"><label for="m_color">رنگ بندی</label></th><td class="value"><select id="m_color" name="attribute_pa_color"><option value="">choose</option><option value="black" selected>(مشکی)Black</option><option value="blue">Mist Blue(آبی)</option></select></td></tr>
<tr><th class="label"><label for="m_storage">حافظه</label></th><td class="value"><select id="m_storage" name="attribute_pa_storage"><option value="">choose</option><option value="64" selected>۶۴ گیگ</option><option value="128">۱۲۸ گیگ</option></select></td></tr>
<tr><th class="label"><label for="m_warranty">گارانتی</label></th><td class="value"><select id="m_warranty" name="attribute_pa_warranty"><option value="">choose</option><option value="co" selected>شرکتی</option><option value="gold">طلایی</option></select></td></tr>
</tbody></table><input name="variation_id"><div class="single_variation"></div><button class="single_add_to_cart_button"></button><a class="reset_variations">پاک کردن</a></form></aside></div>`,{runScripts:'outside-only'});
const qm = q=>midWin.document.querySelector(q);
qm('.jaam-color-data').dataset.colors=JSON.stringify([{title:'(مشکی)Black',color:'#242630'},{title:'Mist Blue(آبی)',color:'#89bde5'}]);
qm('.jaam-color-data').dataset.config=JSON.stringify({layout:'middle',default:'auto',shape:'round',size:'medium',stock:'show',summary:true,clear:true,attributes:{
  attribute_pa_color:{kind:'auto',label:'رنگ بندی',options:{}},
  attribute_pa_storage:{kind:'auto',label:'حافظه',options:{}},
  attribute_pa_warranty:{kind:'select',label:'گارانتی',options:{}}
}});
qm('form').dataset.product_variations=JSON.stringify([
  {...variant,attributes:{attribute_pa_color:'black',attribute_pa_storage:'64',attribute_pa_warranty:'co'},variation_id:201,price_html:'38M',is_in_stock:true},
  {...variant,attributes:{attribute_pa_color:'blue',attribute_pa_storage:'128',attribute_pa_warranty:'gold'},variation_id:202,price_html:'42M',is_in_stock:true},
  {...variant,attributes:{attribute_pa_color:'black',attribute_pa_storage:'128',attribute_pa_warranty:'co'},variation_id:203,price_html:'41M',is_in_stock:true}
]);
midWin.eval(fs.readFileSync('wp-content/themes/jaamstore/assets/js/variations.js','utf8'));
assert.equal(qm('[data-variant-slot]').hidden,false,'middle variant slot becomes visible');
assert.equal(qm('.buy-box table.variations').classList.contains('is-mirrored'),true,'buy-box table hidden when mirrored');
assert.equal(qm('.buy-box .reset_variations').hidden,true,'buy-box reset hidden when mirrored');
assert.equal(qm('.jaam-picker-panel .color-options.has-swatches button').classList.contains('is-swatch-only'),true);
assert.equal(qm('.jaam-picker-panel .color-options.is-chips button').getAttribute('aria-pressed'),'true');
assert.equal(qm('.jaam-picker-panel .jaam-compact-select').value,'co','mirror select reflects native value');
assert.equal(qm('[name=variation_id]').value,'201');
assert.equal(qm('.price').textContent,'38M');
qm('.jaam-picker-panel .color-options.is-chips button:last-child').click();
assert.equal(qm('[name=attribute_pa_storage]').value,'128');
assert.equal(qm('[name=variation_id]').value,'203');
assert.equal(qm('.price').textContent,'41M');
const mirror = qm('.jaam-picker-panel .jaam-compact-select');
mirror.value='gold';
mirror.dispatchEvent(new midWin.Event('change',{bubbles:true}));
assert.equal(qm('[name=attribute_pa_warranty]').value,'gold');
qm('.jaam-picker-panel .color-options.has-swatches button:last-child').click();
assert.equal(qm('[name=attribute_pa_color]').value,'blue');
assert.equal(qm('[name=variation_id]').value,'202');
assert.equal(qm('.price').textContent,'42M');
assert.equal(mirror.hasAttribute('required'),false,'mirror select must not carry required');
assert.equal(mirror.hasAttribute('data-attribute_name'),false,'mirror select must not copy data-attribute_name');
qm('.jaam-picker-reset').click();
assert.equal(qm('[name=variation_id]').value,'0');
assert.equal(qm('.price').textContent,'base');
assert.equal(qm('.jaam-picker-reset').hidden,true);
midWin.close();
// Empty option selects must not leave a ghost picker panel, and img.onerror must keep data-tip cleared on update().
const {window:edgeWin} = new JSDOM(`<div class="detail-layout" data-variant-layout="middle">
<section class="detail-main"><div class="jaam-variant-slot" data-variant-slot hidden></div></section>
<aside class="summary buy-box"><div class="price">base</div><div class="jaam-color-data"></div>
<form class="variations_form"><table class="variations"><tbody>
<tr><th class="label"><label>خالی:</label></th><td class="value"><select name="attribute_pa_empty"><option value="">choose</option></select></td></tr>
</tbody></table><input name="variation_id"><div class="single_variation"></div><button class="single_add_to_cart_button"></button><a class="reset_variations">پاک کردن</a></form></aside></div>`,{runScripts:'outside-only'});
edgeWin.document.querySelector('.jaam-color-data').dataset.config=JSON.stringify({layout:'middle',stock:'show',attributes:{attribute_pa_empty:{kind:'auto',label:'خالی:',options:{}}}});
edgeWin.eval(fs.readFileSync('wp-content/themes/jaamstore/assets/js/variations.js','utf8'));
assert.equal(edgeWin.document.querySelector('[data-variant-slot]').hidden,true,'empty select leaves slot hidden');
assert.equal(edgeWin.document.querySelector('.buy-box table.variations').classList.contains('is-mirrored'),false);
edgeWin.close();
const {window:imgWin} = new JSDOM(`<div class="detail-layout" data-variant-layout="middle">
<section class="detail-main"><div class="jaam-variant-slot" data-variant-slot hidden></div></section>
<aside class="summary buy-box"><div class="price">base</div><div class="jaam-color-data"></div>
<form class="variations_form"><table class="variations"><tbody>
<tr><th class="label"><label>بافت:</label></th><td class="value"><select name="attribute_pa_tex"><option value="">choose</option><option value="leather">چرم</option></select></td></tr>
<tr><th class="label"><label>سایز:</label></th><td class="value"><select name="attribute_pa_sz"><option value="">choose</option><option value="xl">XL</option></select></td></tr>
</tbody></table><input name="variation_id"><input name="quantity" value="1"><div class="single_variation"></div><button class="single_add_to_cart_button"></button><a class="reset_variations">پاک کردن</a></form></aside></div>`,{runScripts:'outside-only'});
const qi = q=>imgWin.document.querySelector(q);
qi('.jaam-color-data').dataset.config=JSON.stringify({layout:'middle',stock:'show',clear:true,attributes:{
  attribute_pa_tex:{kind:'image',label:'بافت:',options:{leather:{image:'/missing.webp'}}},
  attribute_pa_sz:{kind:'label',label:'سایز:',options:{}}
}});
qi('form').dataset.product_variations=JSON.stringify([{...variant,attributes:{attribute_pa_tex:'leather',attribute_pa_sz:'xl'},variation_id:301}]);
imgWin.eval(fs.readFileSync('wp-content/themes/jaamstore/assets/js/variations.js','utf8'));
assert.equal(qi('.jaam-picker-label').textContent,'بافت','trailing colon stripped');
qi('.jaam-picker-panel img').dispatchEvent(new imgWin.Event('error'));
const texBtn = qi('.jaam-picker-panel .color-options button');
assert.equal(texBtn.classList.contains('is-swatch-only'),false);
assert.equal(texBtn.hasAttribute('data-tip'),false);
texBtn.click();
assert.equal(texBtn.hasAttribute('data-tip'),false,'update() must not re-add data-tip after image error');
let imgQtyChanged = false;
qi('[name=quantity]').addEventListener('change',()=>{imgQtyChanged=true;});
qi('.jaam-picker-reset').click();
assert.equal(imgQtyChanged,true,'panelReset notifies quantity stepper');
imgWin.close();
console.log('Middle-column picker panel (Proposal 1), chips, mirror select, empty guard, img.onerror tip, reset qty sync OK');
// Buy-box Designs 2 & 3 (dark / split): chips for non-swatch attributes + live stock pill/bar/discount updates and reset.
const {window:bbWin} = new JSDOM(`<div class="detail-layout" data-buy-box="dark">
<aside class="summary buy-box bb-dark">
<span data-bb-price-label>قیمت روز</span>
<span class="bb-stock-pill is-ok" data-bb-stock-pill><i></i><span>موجود</span></span>
<span class="bb-disc-badge" data-bb-disc hidden></span>
<div class="price detail-price">base</div>
<div class="bb-stock-bar is-ok" data-bb-stock-bar><i style="width:100%"></i></div>
<div class="jaam-color-data" data-key="pa_color"></div>
<form class="variations_form"><table class="variations"><tbody>
<tr><th class="label"><label for="d_color">رنگ</label></th><td class="value"><select id="d_color" name="attribute_pa_color"><option value="">choose</option><option value="black">مشکی</option></select></td></tr>
<tr><th class="label"><label for="d_mem">حافظه</label></th><td class="value"><select id="d_mem" name="attribute_pa_mem"><option value="">choose</option><option value="128">۱۲۸ گیگ</option><option value="256">۲۵۶ گیگ</option></select></td></tr>
</tbody></table><input name="variation_id"><div class="single_variation"></div><button class="single_add_to_cart_button"></button><a class="reset_variations">پاک کردن</a></form></aside></div>`,{runScripts:'outside-only'});
const qd = q=>bbWin.document.querySelector(q);
qd('.jaam-color-data').dataset.colors=JSON.stringify([{title:'مشکی',color:'#242630'}]);
qd('.jaam-color-data').dataset.config=JSON.stringify({layout:'dark',default:'auto',shape:'round',size:'medium',stock:'show',summary:true,clear:true,attributes:{
  attribute_pa_color:{kind:'auto',label:'رنگ',options:{}},
  attribute_pa_mem:{kind:'auto',label:'حافظه',options:{}}
}});
qd('form').dataset.product_variations=JSON.stringify([
  {...variant,attributes:{attribute_pa_color:'black',attribute_pa_mem:'128'},variation_id:401,price_html:'57M',jaam_stock_tone:'low',jaam_stock_qty:2,jaam_stock_label:'تنها ۲ عدد',jaam_discount:8}
]);
bbWin.eval(fs.readFileSync('wp-content/themes/jaamstore/assets/js/variations.js','utf8'));
assert.equal(qd('[name=attribute_pa_mem]').hidden,true,'non-swatch <=6 auto attribute renders as chips in dark/split buy box');
assert.equal(qd('.color-options.is-chips button').textContent,'۱۲۸ گیگ');
qd('.color-options.has-swatches button').click();
qd('.color-options.is-chips button').click();
assert.equal(qd('[data-bb-stock-pill]').className,'bb-stock-pill is-low');
assert.equal(qd('[data-bb-stock-pill] span').textContent,'تنها ۲ عدد');
assert.equal(qd('[data-bb-disc]').hidden,false);
assert.equal(qd('[data-bb-disc]').textContent,'−۸٪');
assert.equal(qd('[data-bb-stock-bar]').className,'bb-stock-bar is-low');
assert.ok(qd('.color-options.has-swatches .jaam-swatch-check'),'centered checkmark rendered inside swatch');
assert.equal(qd('.color-options.has-swatches .jaam-swatch-tip bdi').textContent,'مشکی');
assert.equal(qd('.color-options.has-swatches .jaam-tip-sub').textContent,'موجود');
assert.ok(qd('.jaam-swatch-pill .jaam-pill-dot'),'active color pill dot rendered in header');
assert.ok(qd('th.label .reset_variations.jaam-inline-clear'),'inline clear button moved to attribute header');
qd('.reset_variations').click();
assert.equal(qd('[data-bb-stock-pill] span').textContent,'موجود');
assert.equal(qd('[data-bb-disc]').hidden,true);
bbWin.close();
console.log('Buy-box dark/split chips, live stock pill/bar, discount badge and reset OK');
