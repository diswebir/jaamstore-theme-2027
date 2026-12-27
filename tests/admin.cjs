// Exercise the rendered classic panel, simulating only WordPress widget APIs.
const fs = require('node:fs');
const assert = require('node:assert/strict');
const { JSDOM } = require('jsdom');
const fixture = process.argv[2];
const { window: w } = new JSDOM(fs.readFileSync(fixture + '.admin', 'utf8'), {
  runScripts: 'outside-only',
  url: 'https://example.test/wp-admin/',
});
const one = (s) => w.document.querySelector(s),
  all = (s) => [...w.document.querySelectorAll(s)];
w.structuredClone = structuredClone;
w.wp = { i18n: { __: (text) => text } };
w.JaamAdmin = { ...JSON.parse(fs.readFileSync(fixture + '.choices')), groups: [], colors: {} };
w.ajaxurl = '/wp-admin/admin-ajax.php';
w.fetch = async () => ({ ok: true, json: async () => ({ success: true, data: {} }) });
w.jQuery = (el) => ({
  hasClass: (name) => el.classList.contains(name),
  empty: () => el.replaceChildren(),
  sortable: (opts) => {
    el.sort = opts;
  },
  wpColorPicker: () => {},
});
w.HTMLDialogElement.prototype.showModal = function () {
  this.open = true;
};
w.HTMLDialogElement.prototype.close = function () {
  this.onclose();
};
w.eval(fs.readFileSync('wp-content/themes/jaamstore/assets/js/admin-panel.js', 'utf8'));
assert.equal(all('[data-tab]').length, 14);
const importInput = one('.j-tools .j-file-button input[type=file]');
assert.ok(importInput && !importInput.hidden, 'JSON import remains keyboard focusable');
assert.equal(importInput.getAttribute('aria-label'), 'درون‌ریزی JSON');
assert.equal(importInput.labels[0]?.classList.contains('j-file-button'), true);
importInput.focus();
assert.equal(w.document.activeElement, importInput, 'JSON import can receive keyboard focus');
const fontUploadInput = one('.j-font-manager .j-file-button input[type=file]');
assert.ok(fontUploadInput && !fontUploadInput.hidden, 'custom font upload remains keyboard focusable');
assert.equal(fontUploadInput.getAttribute('aria-label'), 'انتخاب و آپلود فایل فونت');
assert.equal(fontUploadInput.labels[0]?.classList.contains('j-file-button'), true);
assert.match(
  fs.readFileSync('wp-content/themes/jaamstore/assets/css/admin-panel.css', 'utf8'),
  /\.j-file-button:focus-within\s*\{[^}]*outline:/,
  'keyboard focus is visible on the import control',
);
const fontRoot = '[data-tab=typography] [data-field=base] ';
const family = one(fontRoot+'[data-field=family] select');
family.value='sans'; family.onchange();
assert.match(one(fontRoot+'.j-type-sample').style.fontFamily,/JaamSans/);
assert.ok(one('.j-pending a[href="#typography"]'));
assert.equal(one('[data-tool=bulk]').disabled,false);
one(fontRoot+'.j-type-tools button').click();
assert.equal(family.value,'auto');
assert.equal(one('[data-tool=bulk]').disabled,true);
for (const key of ['masthead','footbuilder']) {
  const panel = one(`[data-tab="${key}"]`);
  const read = () => JSON.parse(panel.querySelector('.jaam-fields > input').value);
  const before = read();
  const board = panel.querySelector('[data-field=desktop]');
  assert.equal(board.querySelectorAll('.j-presets button')[2].getAttribute('aria-pressed'), 'true', key + ' initial preset is marked active');
  const select = board.querySelector('[data-id=brand] select');
  select.value = 'off'; select.onchange();
  assert.ok(read().desktop.off.includes('brand'));
  assert.deepEqual(read().mobile,before.mobile);
  board.querySelector('.j-presets button').click();
  assert.deepEqual(read(),before);
  board.querySelectorAll('.j-presets button')[1].click();
  assert.ok(read().desktop.off.includes('brand'));
  board.querySelector('.j-presets button').click();
  assert.deepEqual(read(),before);
  assert.equal(board.querySelectorAll('.j-wire-row').length, 3, key + ' live preview renders three lanes');
  assert.ok(board.querySelector('.j-wire-item.is-brand'), key + ' live preview renders brand block');
  const brandSelect = board.querySelector('[data-id=brand] select');
  brandSelect.value = 'off'; brandSelect.onchange();
  assert.ok(board.querySelector('.j-board-hints').textContent.includes('لوگو / نام برند'), key + ' brand-off warning');
  const addButton = board.querySelector('[data-id=brand] .j-add-btn');
  assert.ok(addButton, key + ' library quick-add button');
  addButton.click();
  assert.ok(read().desktop.main.includes('brand') && !read().desktop.off.includes('brand'), key + ' library add returns brand to main row');
  const brandSelectAgain = board.querySelector('[data-id=brand] select');
  brandSelectAgain.value = 'off'; brandSelectAgain.onchange();
  const filter = board.querySelector('.j-board-filter');
  assert.ok(filter, key + ' library search');
  filter.value = 'ناموجود'; filter.oninput();
  assert.equal(board.querySelector('[data-id=brand]').hidden, true, key + ' library filter hides non-matching card');
  filter.value = ''; filter.oninput();
  assert.equal(board.querySelector('[data-id=brand]').hidden, false, key + ' library filter restores card');
  board.querySelector('.j-presets button').click();
  assert.ok(read().desktop.main.includes('brand') && !read().desktop.off.includes('brand'), key + ' undo after library edits');
}
for (const tab of all('[data-tab]')) {
  w.location.hash = tab.dataset.tab;
  w.dispatchEvent(new w.Event('hashchange'));
  assert.deepEqual(all('[data-tab]:not([hidden])'), [tab]);
}
const finder=one('#jaam-find');
finder.value='رنگ اصلي'; finder.oninput();
one('#jaam-matches button').click();
assert.equal(w.location.hash,'#appearance');
assert.equal(w.document.activeElement.dataset.field,'yellow');
const home = one('[data-tab=home] .jaam-fields > div');
const field = one('[data-tab=home] .jaam-fields > input');
const before = Object.keys(JSON.parse(field.value));
home.prepend(home.lastElementChild);
home.sort.update(null, { item: { parent: () => [home] } });
assert.deepEqual(Object.keys(JSON.parse(field.value)), [before.at(-1), ...before.slice(0, -1)]);
assert.equal(
  all('button').filter((b) => b.textContent.trim() === 'گالری استودیویی').length,
  0,
  'studio gallery button removed across panel',
);
assert.ok(
  all('[data-tab=brand] [data-field=logo] button').map((b) => b.textContent.trim()).join('|') === 'رسانه وردپرس|حذف',
  'image field shows only WordPress media and remove buttons',
);
all('[data-tab=home] button')
  .find((b) => b.textContent === 'انتخاب آیکون')
  .click();
assert.ok(one('dialog[aria-label]'));
one('dialog .j-choice').click();
(async () => {
  w.location.hash = 'brand';
  w.dispatchEvent(new w.Event('hashchange'));
  const hidden = one('[data-tab=brand] .jaam-fields > input');
  const original = hidden.value;
  w.JaamAdmin.revision = 'original';
  for (const [ok, settings] of [[false, {brand:JSON.parse(original)}], [true, {}], [true, {brand:[]}], [true, {brand:{}}]]) {
    w.fetch = async () => ({ ok, json: async () => ({ success: true, data: {
      revision: 'unexpected', settings,
    } }) });
    await one('[data-tab=brand] [data-tool=save]').onclick();
    assert.equal(w.JaamAdmin.revision, 'original');
    assert.equal(hidden.value, original);
    assert.equal(one('.j-layout').inert, false);
    assert.equal(one('.j-status').hidden, false);
  }
  w.fetch = async () => ({ok:true, json:async () => ({success:true, data:{revision:"saved", settings:{brand:JSON.parse(original)}}})});
  await one("[data-tab=brand] [data-tool=save]").onclick();
  assert.equal(w.JaamAdmin.revision, "saved");
  console.log('Fourteen tabs, serialized home order, gallery and failed saves OK');
})().catch(error => { console.error(error); process.exitCode = 1; }).finally(() => w.close());
