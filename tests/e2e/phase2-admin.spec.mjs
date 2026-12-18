// Phase 2 admin E2E (JS-P2-T54 + T23/T36/T48 axe surface).
//
// Fix round 1 (QA audit §3): the static fixture is no longer a
// hand-copied <style> block. Markup AND the price editor's inline
// style come from the shipped PriceEditor::html() rendered through
// the PHP harness (wp-stubs, same pattern as fixture-harness.mjs),
// and the panel stylesheet is the delivered admin bundle bytes from
// disk (font variant follows font presence, like Enqueue). Mutating
// the shipped 782px breakpoint therefore turns these tests red —
// the QA mutation probe that previously stayed green.
//
// Wired into the CI e2e gate step and `npm run test:e2e:gate`
// alongside axe/keyboard/boundary (fix round 1).
//
// Live mode: set JAAM_E2E_BASE_URL (test WP) + JAAM_E2E_USER /
// JAAM_E2E_PASS to run against the real panel/metabox. Without it
// the live tests are skipped — a skipped live test is NOT gate
// evidence (G2 admin-evidence item stays open until they run).
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { createDispositionTracker, loadAxeAllowlist } from './axe-disposition.mjs';

const repoRoot = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const themeRoot = join(repoRoot, 'wp-content', 'themes', 'jaamstore');

const base = process.env.JAAM_E2E_BASE_URL || '';
const live = Boolean(base && process.env.JAAM_E2E_USER && process.env.JAAM_E2E_PASS);

function phpBinary() {
  if (process.env.JAAM_PHP) return process.env.JAAM_PHP;
  const portable = join(repoRoot, '..', 'wordpress-test', 'runtime', 'php', 'php');
  return existsSync(portable) ? portable : 'php';
}

// Shipped markup: PriceEditor::html() with two sample rows (one
// simple, one inquiry) — every class/style byte is production code.
let priceHtmlCache = null;
function priceEditorHtml() {
  if (priceHtmlCache) return priceHtmlCache;
  const code = [
    `require ${JSON.stringify(join(repoRoot, 'tests', 'php', 'wp-stubs.php'))};`,
    // PriceEditor::html() references Panel::MENU_SLUG + CoreOptions
    // (fix-r4 held queue); require deps or the fixture fatals
    // (closure G, first real Chromium run).
    `require ${JSON.stringify(join(themeRoot, 'inc', 'Admin', 'Panel.php'))};`,
    `require ${JSON.stringify(join(themeRoot, 'inc', 'Admin', 'CoreOptions.php'))};`,
    `require ${JSON.stringify(join(themeRoot, 'inc', 'Admin', 'PriceEditor.php'))};`,
    `$rows = [`
      + `['id' => 11, 'title' => 'گوشی نمونه', 'sku' => 'SKU-11',`
      + ` 'regular_price' => 1000000, 'sale_price' => 900000,`
      + ` 'stock_status' => 'instock', 'inquiry' => false, 'type' => 'simple'],`
      + `['id' => 12, 'title' => 'ساعت نمونه', 'sku' => 'SKU-12',`
      + ` 'regular_price' => null, 'sale_price' => null,`
      + ` 'stock_status' => 'outofstock', 'inquiry' => true, 'type' => 'simple'],`
      + `];`,
    `echo \\JaamStore\\Admin\\PriceEditor::html(`
      + `['rows' => $rows, 'total' => 2, 'page' => 1, 'pages' => 1], [], null);`,
  ].join(' ');
  priceHtmlCache = execFileSync(phpBinary(), ['-r', code], { encoding: 'utf8' });
  if (!priceHtmlCache.includes('jaam-price-editor')) {
    throw new Error('PriceEditor::html() fixture render produced no editor markup');
  }
  return priceHtmlCache;
}

// Delivered admin bundle bytes (not the modular source).
function adminBundleCss() {
  const fontPresent = existsSync(
    join(themeRoot, 'assets/fonts/vazirmatn/vazirmatn-variable.woff2'));
  const file = join(themeRoot, 'assets', 'css', 'bundles',
    `bundle-admin${fontPresent ? '' : '-nofont'}.css`);
  return readFileSync(file, 'utf8');
}

async function gotoPriceFixture(page) {
  await page.setContent(
    '<!doctype html><html dir="rtl" lang="fa"><head><meta charset="utf-8">'
    + '<meta name="viewport" content="width=device-width, initial-scale=1">'
    + '<title>ویرایشگر گروهی قیمت</title></head><body>'
    + `<div class="wrap jaam-panel" dir="rtl">${priceEditorHtml()}</div>`
    + '</body></html>',
  );
  await page.addStyleTag({ content: adminBundleCss() });
}

test.describe.configure({ mode: 'serial' });
const tracker = createDispositionTracker(
  loadAxeAllowlist(), new Date().toISOString().slice(0, 10));

// Fix round 1 (B) single markup: one table; at <=782px rows become
// cards via CSS (thead hidden, td block + data-label), inputs unique.
async function priceLayout(page) {
  return page.evaluate(() => {
    const table = document.querySelector('.jaam-price-table');
    const thead = table?.querySelector('thead');
    const row = table?.querySelector('tbody tr');
    const names = [...document.querySelectorAll('input[name^="jaam_regular["]')]
      .map((el) => el.getAttribute('name'));
    return {
      cards: document.querySelectorAll('.jaam-price-card').length,
      theadDisplay: thead ? getComputedStyle(thead).display : null,
      theadBox: thead ? { w: thead.getBoundingClientRect().width,
        pos: getComputedStyle(thead).position,
        clip: getComputedStyle(thead).clipPath } : null,
      rowDisplay: row ? getComputedStyle(row).display : null,
      names, unique: new Set(names).size,
    };
  });
}

for (const width of [390, 364, 320]) {
  test(`price cards at ${width}px: single-markup rows as cards, no h-scroll`, async ({ page }) => {
    await page.setViewportSize({ width, height: 844 });
    await gotoPriceFixture(page);
    await expect(page.locator('.jaam-price-table tbody tr').first()).toBeVisible();
    await expect(page.locator('.jaam-price-applybar')).toBeVisible();
    const layout = await priceLayout(page);
    expect(layout.cards).toBe(0);
    // fix-r4 contract: thead visually hidden (AT keeps it), not
    // display:none — stale spec updated on first real run (closure G).
    expect(layout.theadDisplay).not.toBe('none');
    expect(layout.theadBox.pos).toBe('absolute');
    expect(layout.theadBox.w).toBeLessThanOrEqual(1);
    expect(layout.theadBox.clip).toContain('inset(50%)');
    expect(layout.rowDisplay).toBe('block');
    expect(layout.unique).toBe(layout.names.length);
    const overflow = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    );
    expect(overflow).toBeLessThanOrEqual(0);
    const inputHeight = await page.evaluate(() => {
      const input = document.querySelector('.jaam-price-table input[type="number"]');
      return input ? input.getBoundingClientRect().height : 0;
    });
    expect(inputHeight).toBeGreaterThanOrEqual(44);
  });
}

test('price table on desktop width, single markup', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await gotoPriceFixture(page);
  await expect(page.locator('.jaam-price-table')).toBeVisible();
  const layout = await priceLayout(page);
  expect(layout.cards).toBe(0);
  expect(layout.theadDisplay).not.toBe('none');
  expect(layout.rowDisplay).toBe('table-row');
});

test('shipped breakpoint boundary: cards at 782px, table at 783px', async ({ page }) => {
  await page.setViewportSize({ width: 782, height: 900 });
  await gotoPriceFixture(page);
  let layout = await priceLayout(page);
  expect(layout.theadBox.pos).toBe('absolute'); // visually hidden, AT-kept (fix-r4)
  expect(layout.rowDisplay).toBe('block');
  await page.setViewportSize({ width: 783, height: 900 });
  layout = await priceLayout(page);
  expect(layout.theadDisplay).not.toBe('none');
  expect(layout.rowDisplay).toBe('table-row');
});

for (const { name, width, height } of [
  { name: 'desktop', width: 1440, height: 900 },
  { name: 'mobile', width: 390, height: 844 },
]) {
  test(`axe serious/critical = 0 on shipped price editor (${name} ${width}px)`, async ({ page }) => {
    await page.setViewportSize({ width, height });
    await gotoPriceFixture(page);
    const results = await new AxeBuilder({ page })
      .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
      .analyze();
    const failures = tracker.check(results.violations);
    expect(failures, `price editor ${name}:\n${failures.join('\n')}`).toEqual([]);
  });
}

test('axe allowlist: no stale entries across the phase2 suite', () => {
  const failures = tracker.finish();
  expect(failures, failures.join('\n')).toEqual([]);
});

test.describe('live panel + metabox (needs test WP env)', () => {
  test.skip(!live, 'JAAM_E2E_BASE_URL/USER/PASS not set — live panel not exercised');

  test.beforeEach(async ({ page }) => {
    await page.goto(`${base}/wp-login.php`);
    await page.fill('#user_login', process.env.JAAM_E2E_USER);
    await page.fill('#user_pass', process.env.JAAM_E2E_PASS);
    await page.click('#wp-submit');
    await page.waitForLoadState('networkidle');
  });

  test('panel shows tab5 price editor and tab6 notifications, no nested forms', async ({ page }) => {
    await page.goto(`${base}/wp-admin/admin.php?page=jaamstore-panel`);
    // Fix round 3: non-first tabs load lazily on activation.
    await page.click('[data-jaam-tab-link="shop"]');
    await expect(page.locator('.jaam-price-editor')).toBeVisible();
    await page.click('[data-jaam-tab-link="orders"]');
    await expect(page.locator('.jaam-notifications-tab')).toBeVisible();
    // Audit round 1 (WP/UX/merchant): tab5/tab6 slots must not nest
    // forms inside the tab form, and each price input name must be
    // unique so desktop edits are never overwritten by hidden cards.
    const report = await page.evaluate(() => {
      const nested = document.querySelectorAll('form form').length;
      const names = [...document.querySelectorAll('input[name^="jaam_regular["]')]
        .map((el) => el.getAttribute('name'));
      return { nested, names, unique: new Set(names).size };
    });
    expect(report.nested).toBe(0);
    expect(report.unique).toBe(report.names.length);
  });

  test('product metabox renders its sections on product edit', async ({ page }) => {
    await page.goto(`${base}/wp-admin/post-new.php?post_type=product`);
    await expect(page.locator('.jaam-metabox-section').first()).toBeVisible();
  });

  test('mobile price cards on live panel at 390px, no h-scroll', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(`${base}/wp-admin/admin.php?page=jaamstore-panel`);
    await page.click('[data-jaam-tab-link="shop"]');
    await expect(page.locator('.jaam-price-table tbody tr').first()).toBeVisible();
    const layout = await page.evaluate(() => ({
      cards: document.querySelectorAll('.jaam-price-card').length,
      theadDisplay: getComputedStyle(
        document.querySelector('.jaam-price-table thead')).display,
      theadBox: (() => { const t = document.querySelector('.jaam-price-table thead');
        return { w: t.getBoundingClientRect().width,
          pos: getComputedStyle(t).position,
          clip: getComputedStyle(t).clipPath }; })(),
    }));
    expect(layout.cards).toBe(0);
    // fix-r4 contract: thead visually hidden (AT keeps it), not
    // display:none — stale spec updated on first real run (closure G).
    expect(layout.theadDisplay).not.toBe('none');
    expect(layout.theadBox.pos).toBe('absolute');
    expect(layout.theadBox.w).toBeLessThanOrEqual(1);
    expect(layout.theadBox.clip).toContain('inset(50%)');
    const overflow = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    );
    expect(overflow).toBeLessThanOrEqual(0);
  });
});
