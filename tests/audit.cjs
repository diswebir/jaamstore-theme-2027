// Parallel, deterministic review workers. Run after the disposable WP suite.
// node tests/audit.cjs /path/to/navigation.html [rendered-directory ...]
const fs = require('node:fs');
const path = require('node:path');
const { spawn } = require('node:child_process');
const assert = require('node:assert/strict');
const [fixture, ...folders] = process.argv.slice(2);
function assets() {
  for (const [from, to, count] of [
    ['store', 'store', 23],
    ['images', 'fallbacks', 10],
  ]) {
    const files = fs.readdirSync(`refrence/public/${from}`).filter((f) => /\.(webp|jpg|png)$/.test(f));
    assert.equal(files.length, count);
    for (const f of files)
      assert.ok(
        fs
          .readFileSync(`refrence/public/${from}/${f}`)
          .equals(fs.readFileSync(`wp-content/themes/jaamstore/assets/images/${to}/${f}`)),
        f,
      );
  }
  console.log('Reference: 33 byte-identical images');
}
function markup(dir) {
  const { JSDOM } = require('jsdom');
  const files = fs.readdirSync(dir).filter((f) => f.endsWith('.html'));
  assert.ok(files.length);
  const issues = [];
  for (const file of files) {
    const dom = new JSDOM(fs.readFileSync(path.join(dir, file), 'utf8'));
    const d = dom.window.document;
    const check = (ok, reason) => {
      if (!ok) issues.push(`${file}: ${reason}`);
    };
    check(
      d.querySelectorAll('link[rel=canonical]').length === (d.body.classList.contains('error404') ? 0 : 1),
      'canonical',
    );
    const ids = Array.from(d.querySelectorAll('[id]'), (el) => el.id);
    check(new Set(ids).size === ids.length, 'duplicate IDs');
    for (const el of d.querySelectorAll('dialog'))
      check(
        el.ariaLabel || el.getAttribute('aria-label') || d.getElementById(el.getAttribute('aria-labelledby')),
        `unnamed dialog ${el.id}`,
      );
    for (const el of d.querySelectorAll('[data-modal-open]'))
      check(d.getElementById(el.dataset.modalOpen), `missing ${el.dataset.modalOpen}`);
    for (const el of d.querySelectorAll('script[type="application/ld+json"]')) JSON.parse(el.textContent);
    dom.window.close();
  }
  assert.deepEqual(issues, []);
  console.log(`${files.length} pages: canonical, unique IDs, dialogs, modal targets, JSON-LD OK`);
}
function run(role, ...args) {
  return new Promise((resolve) => {
    const child = spawn(process.execPath, args, { stdio: 'inherit' });
    child.on('close', (status) => {
      console.log(role, status === 0 ? 'PASS' : 'FAIL');
      resolve(status === 0);
    });
  });
}
if (fixture === '--assets') assets();
else if (fixture === '--markup') markup(folders[0]);
else {
  assert.ok(fixture, 'Missing rendered WP fixture');
  const jobs = [
    run('Plan traceability', 'tests/plan-index.cjs'),
    run('Classic admin', 'tests/admin.cjs', fixture),
    run('Advanced admin studio', 'tests/admin.cjs', fixture + '.studio'),
    run('Design assets', __filename, '--assets'),
    run('Keyboard and navigation', 'tests/navigation.cjs', fixture),
    run('Merchandising', 'tests/storefront.cjs', fixture + '.shop'),
    run('Order lifecycle', 'tests/commerce.cjs', fixture + '.commerce'),
    run('Wallet UI', 'tests/wallet-ui.cjs'),
    run('Publishing', 'tests/journal.cjs', fixture + '.journal'),
    run('Session recovery', 'tests/session-recovery.cjs'),
    run('Variations', 'tests/quality.cjs'),
  ];
  if (folders.length) jobs.push(run('Browser interactions', 'tests/interactive.cjs', folders[0], fixture));
  for (const dir of folders) {
    jobs.push(run('Document integrity', __filename, '--markup', dir));
    jobs.push(run('Responsive and accessibility', 'tests/responsive.cjs', dir, process.env.CHROMIUM_PATH));
  }
  Promise.all(jobs).then((results) => {
    if (results.includes(false)) process.exitCode = 1;
  });
}
