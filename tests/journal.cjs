const fs = require('node:fs');
const assert = require('node:assert/strict');
const { JSDOM } = require('jsdom');
const { window: w } = new JSDOM(fs.readFileSync(process.argv[2], 'utf8'), {
  url: 'http://example.test/',
  runScripts: 'outside-only',
});
const $ = (selector) => w.document.querySelector(selector);
const all = (selector) => [...w.document.querySelectorAll(selector)];
const code = (file) => fs.readFileSync('wp-content/themes/jaamstore/assets/js/' + file + '.js', 'utf8');
const pending = [];
let timer;
w.setTimeout = (fn, ms) => {
  timer = { fn, ms };
  return 1;
};
w.clearTimeout = () => {
  timer = null;
};
w.fetch = (url, { signal }) => new Promise((resolve) => pending.push({ url, signal, resolve }));
w.eval(code('main').replaceAll('export function', 'function'));
w.localStorage.setItem('jaam-reading-size', '20');
w.eval(code('journal'));
const size = () => $('.article-body').style.fontSize;
assert.equal(size(), '20px');
for (let i = 0; i < 10; i++) $('.type-size [data-delta="1"]').click();
assert.equal(size(), '22px');
for (let i = 0; i < 10; i++) $('.type-size [data-delta="-1"]').click();
assert.equal(size(), '15px');
assert.equal(w.localStorage.getItem('jaam-reading-size'), '15');
for (const a of all('.toc a,.toc-mobile a')) assert.ok(w.document.getElementById(a.hash.slice(1)));
const faq = $('[data-faq] input');
const searchFaq = (value) => {
  faq.value = value;
  faq.dispatchEvent(new w.Event('input'));
};
searchFaq('پست پیشتاز');
assert.equal(all('[data-faq] details:not([hidden])').length, 1);
searchFaq('موردی نیست');
assert.equal($('[data-faq] [role=status]').hidden, false);
searchFaq('');
assert.equal(all('[data-faq] details:not([hidden])').length, 2);
const input = $('[data-journal] input[type=search]');
const search = (value) => {
  input.value = value;
  input.oninput();
  assert.equal(timer.ms, 180);
  return timer.fn();
};
const respond = (i, text) =>
  pending[i].resolve({ ok: true, text: async () => `<section id="journal-results">${text}</section>` });
(async () => {
  const first = search('قبل');
  const second = search('دوربین');
  assert.ok(pending[0].signal.aborted);
  assert.equal(pending[1].url.searchParams.get('article_q'), 'دوربین');
  respond(1, 'آخرین نتیجه');
  await second;
  respond(0, 'قدیمی');
  await first;
  const results = $('#journal-results');
  assert.equal(results.textContent, 'آخرین نتیجه');
  const fail = search('خطا');
  pending[2].resolve({ ok: false });
  await fail;
  assert.equal(results.textContent, 'تلاش دوباره');
  results.querySelector('button').click();
  const retry = timer.fn();
  respond(3, 'بازیابی');
  await retry;
  assert.equal(results.textContent, 'بازیابی');
  assert.ok(!results.hasAttribute('aria-busy'));
  console.log(
    'Journal DOM: persisted size, 15–22 bounds, TOC, FAQ, debounce, abort, stale response and retry OK',
  );
  w.close();
})().catch((err) => {
  console.error(err);
  process.exitCode = 1;
});
