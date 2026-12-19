/**
 * تست واحد نرمال‌ساز جستجوی سمت کلاینت (store.js — JaamStore.normalizeSearch).
 *
 * اجرای: node tools/test-store-js.mjs   (از ریشه ریپو)
 *
 * کیس‌ها عین موارد tests/Unit/NormalizerTest.php (PHP) انتخاب شده‌اند تا
 * برابری PHP↔JS — که در ممیزی BUG-9 به‌عنوان ریسک ثبت شد — دائمی شود.
 * store.js با استاب‌های حداقلی DOM در vm اجرا می‌شود (بدون مرورگر).
 */
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const code = readFileSync(join(root, 'jaamstore/assets/js/store.js'), 'utf8');

function makeElement() {
  return {
    classList: { add() {}, remove() {}, toggle() {}, contains: () => false },
    style: {},
    dataset: {},
    children: [],
    appendChild(c) { this.children.push(c); return c; },
    setAttribute() {},
    getAttribute: () => null,
    addEventListener() {},
    querySelector: () => makeElement(),
    querySelectorAll: () => [],
    remove() {},
    innerHTML: '',
    textContent: '',
    hidden: false,
  };
}

const sandbox = {
  console,
  setTimeout,
  clearTimeout,
  Promise,
  JSON,
  Math,
  Date,
  CustomEvent: class { constructor(type, init) { this.type = type; this.detail = init && init.detail; } },
};
sandbox.window = sandbox;
sandbox.globalThis = sandbox;
sandbox.localStorage = { getItem: () => null, setItem: () => {}, removeItem: () => {} };
sandbox.document = {
  querySelectorAll: () => [],
  querySelector: () => makeElement(),
  createElement: () => makeElement(),
  addEventListener: () => {},
  dispatchEvent: () => true,
  body: makeElement(),
  documentElement: makeElement(),
};
sandbox.addEventListener = () => {};
sandbox.dispatchEvent = () => true;
sandbox.fetch = () => Promise.reject(new Error('offline in test'));

vm.createContext(sandbox);
vm.runInContext(code, sandbox);

const normalizeSearch = sandbox.JaamStore && sandbox.JaamStore.normalizeSearch;
if (typeof normalizeSearch !== 'function') {
  console.error('FAIL: JaamStore.normalizeSearch در دسترس نیست');
  process.exit(1);
}

const cases = [
  ['آیفون۱۳', 'iphone 13'],
  ['iphone17', 'iphone 17'],
  ['ایفونX', 'iphone x'],
  ['ای ۵۶', 'a 56'],
  ['S26Ultra', 's 26 ultra'],
  ['galaxy-s24', 'galaxy s 24'],
  ['ايفون13', 'iphone 13'],
  ['ایرپادپرو', 'airpod pro'],
  ['موبايل', 'موبایل'],
  ['گوشي', 'گوشی'],
  ['ای فون', 'iphone'],
  ['ایر پاد', 'airpod'],
  ['اپل', 'apple'],
  ['ایفون ۱۵ پلاس', 'iphone 15 plus'],
  ['ایفون 15 +', 'iphone 15'],
  ['ایفون 15Plus', 'iphone 15 plus'],
  ['ایفون 15 لایت', 'iphone 15 lite'],
  ['هواوی nova 13', 'huawei nova 13'],
  ['هواووی', 'huawei'],
  ['وایرلس', 'وایرلس'],
  ['آلومینیوم', 'الومینیوم'],
  ['اولتراسونیک', 'اولتراسونیک'],
  ['%D8%A7%DB%8C%D9%81%D9%88%D9%86%20%DB%B1%DB%B5', 'iphone 15'],
  ['iphone%2017', 'iphone 17'],
];

let failures = 0;
for (const [input, expected] of cases) {
  const actual = normalizeSearch(input);
  if (actual !== expected) {
    failures++;
    console.error(`FAIL normalizeSearch(${JSON.stringify(input)}) = ${JSON.stringify(actual)} — expected ${JSON.stringify(expected)}`);
  }
}

if (failures > 0) {
  console.error(`--- ${failures}/${cases.length} cases failed`);
  process.exit(1);
}
console.log(`PASS store.js normalizeSearch — ${cases.length} cases (parity with PHP NormalizerTest)`);
