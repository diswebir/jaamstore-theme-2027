#!/usr/bin/env node
/**
 * ساخت باندل‌های CSS فرانت قالب جم‌استور (بدون وابستگی): به‌هم‌چسبانی فایل‌های
 * ماژول به ترتیب زنجیره import رفرنس + مینیفای محافظه‌کارانه (رشته‌ها و urlها
 * دست‌نخورده، فاصله‌های معنادار سلکتور حفظ می‌شوند).
 *
 * اجرا از ریشه ریپو:  node tools/build-css.mjs
 */
import { readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const cssDir = join(root, 'jaamstore', 'assets', 'css');

/** مینیفای محافظه‌کارانه CSS: حذف کامنت، فشردن فضای خالی بیرون رشته‌ها. */
function minifyCss(input) {
  let out = '';
  let i = 0;
  const n = input.length;
  let pendingSpace = false;

  const flushSpace = () => {
    if (pendingSpace && out.length > 0) out += ' ';
    pendingSpace = false;
  };

  while (i < n) {
    const ch = input[i];

    // کامنت
    if (ch === '/' && input[i + 1] === '*') {
      const end = input.indexOf('*/', i + 2);
      i = end === -1 ? n : end + 2;
      pendingSpace = true;
      continue;
    }

    // رشته‌ها دست‌نخورده کپی می‌شوند (با escape)
    if (ch === '"' || ch === "'") {
      flushSpace();
      let j = i + 1;
      while (j < n) {
        if (input[j] === '\\') { j += 2; continue; }
        if (input[j] === ch) { j += 1; break; }
        j += 1;
      }
      out += input.slice(i, j);
      i = j;
      continue;
    }

    // فضای خالی
    if (ch === ' ' || ch === '\n' || ch === '\r' || ch === '\t' || ch === '\f') {
      pendingSpace = true;
      i += 1;
      continue;
    }

    // نویسه‌های ساختاری: فضای قبل/بعد حذف
    if ('{};,>'.includes(ch)) {
      pendingSpace = false;
      if (ch === '}' && out.endsWith(';')) out = out.slice(0, -1);
      out += ch;
      i += 1;
      continue;
    }

    flushSpace();
    out += ch;
    i += 1;
  }
  return out.trim() + '\n';
}

const bundles = {
  'bundle-core.css': ['fonts.css', 'reset.css', 'navigation.css'],
  'bundle-storefront.css': ['storefront.css'],
  'bundle-shop.css': ['shop.css'],
  'bundle-compare.css': ['compare.css'],
  'bundle-content.css': ['content.css'],
  'bundle-orders.css': ['orders.css'],
  'bundle-globals.css': ['globals.css'],
  'admin-panel.min.css': ['admin-panel.css'],
};

for (const [bundleName, files] of Object.entries(bundles)) {
  const merged = files.map((f) => readFileSync(join(cssDir, f), 'utf8')).join('\n');
  const minified = minifyCss(merged);
  writeFileSync(join(cssDir, bundleName), minified, 'utf8');
  const srcBytes = files.reduce((sum, f) => sum + readFileSync(join(cssDir, f)).length, 0);
  console.log(`${bundleName}: ${files.join(' + ')}  ${srcBytes} -> ${Buffer.byteLength(minified)} bytes`);
}
