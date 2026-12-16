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
assert.equal(all('[data-tab]').length, 7);
for (const tab of all('[data-tab]')) {
  w.location.hash = tab.dataset.tab;
  w.dispatchEvent(new w.Event('hashchange'));
  assert.deepEqual(all('[data-tab]:not([hidden])'), [tab]);
}
const home = one('[data-tab=home] .jaam-fields > div');
const field = one('[data-tab=home] .jaam-fields > input');
const before = Object.keys(JSON.parse(field.value));
home.prepend(home.lastElementChild);
home.sort.update(null, { item: { parent: () => [home] } });
assert.deepEqual(Object.keys(JSON.parse(field.value)), [before.at(-1), ...before.slice(0, -1)]);
all('[data-tab=brand] button')
  .find((b) => b.textContent === 'گالری استودیویی')
  .click();
assert.equal(all('dialog .j-choice').length, 33);
assert.ok(one('dialog[aria-label]'));
one('dialog .j-choice').click();
assert.match(one('[data-tab=brand] .jaam-fields > input').value, /store\//);
w.close();
console.log('Seven tabs, serialized home order and reference gallery OK');
