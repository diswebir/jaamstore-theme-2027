// Phase 2 partials closure — agent B: live-browser witnesses for the
// panel tasks T10 (nested repeater), T13 (in-panel preview, two named
// matrix widths + unsaved data), T15 (megamenu builder), T17 (tab-5
// attribute picker), T54 (bulk-price mobile widths 364/320 + the
// 782/783 boundary on the LIVE panel) and T23 (axe on the panel).
//
// Live-only, same env contract as phase2-admin.spec.mjs:
// JAAM_E2E_BASE_URL (test WP) + JAAM_E2E_USER / JAAM_E2E_PASS.
// Without them every test skips — a skipped live test is NOT gate
// evidence. Run serially against the shared test WP:
//   npx playwright test tests/e2e/phase2-partials-panel.spec.mjs --workers=1
// Idempotent: nothing here clicks Save; panel edits stay unsaved and
// die with the browser context. Screenshots land in
// plan/phase2-partials-closure/screenshots/.
import { mkdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { createDispositionTracker, loadAxeAllowlist } from './axe-disposition.mjs';

const repoRoot = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const shotDir = join(repoRoot, 'plan', 'phase2-partials-closure', 'screenshots');

const base = process.env.JAAM_E2E_BASE_URL || '';
const live = Boolean(base && process.env.JAAM_E2E_USER && process.env.JAAM_E2E_PASS);

test.describe.configure({ mode: 'serial' });
const tracker = createDispositionTracker(
  loadAxeAllowlist(), new Date().toISOString().slice(0, 10));

async function shot(page, name) {
  mkdirSync(shotDir, { recursive: true });
  await page.screenshot({ path: join(shotDir, name), fullPage: false });
}

async function login(page) {
  await page.goto(`${base}/wp-login.php`);
  await page.fill('#user_login', process.env.JAAM_E2E_USER);
  await page.fill('#user_pass', process.env.JAAM_E2E_PASS);
  await page.click('#wp-submit');
  await page.waitForLoadState('networkidle');
}

async function gotoPanel(page) {
  await page.goto(`${base}/wp-admin/admin.php?page=jaamstore-panel`);
  await expect(page.locator('[data-jaam-panel]')).toBeVisible();
}

// Non-first tabs lazy-load on activation (Panel.php lazy_tabs); click
// the tab link and wait for a selector that only exists once loaded.
async function openTab(page, tabId, readySelector) {
  await page.click(`[data-jaam-tab-link="${tabId}"]`);
  await expect(page.locator(
    `[data-jaam-tab-panel="${tabId}"] ${readySelector}`).first()).toBeVisible();
  return page.locator(`[data-jaam-tab-panel="${tabId}"]`);
}

// Direct repeater items only (nested repeaters have their own items).
function directItems(repeater) {
  return repeater.locator(
    ':scope > [data-jaam-repeater-items] > [data-jaam-repeater-item]');
}

async function confirmDialog(page, ok) {
  const dialog = page.locator('[data-jaam-confirm]');
  await expect(dialog).toBeVisible();
  await dialog.locator(ok ? '[data-jaam-confirm-ok]' : '[data-jaam-confirm-cancel]')
    .click();
  await expect(dialog).toBeHidden();
}

test.describe('phase2 partials — panel (live test WP)', () => {
  test.skip(!live, 'JAAM_E2E_BASE_URL/USER/PASS not set — live panel not exercised');
  test.beforeEach(async ({ page }) => { await login(page); });

  test('T10 nested repeater: add/remove/keyboard-reorder a nested row (megamenu group > column > link)', async ({ page }) => {
    await gotoPanel(page);
    const panel = await openTab(page, 'header',
      '[data-jaam-field="megamenu_groups"]');
    const groups = panel.locator('[data-jaam-field="megamenu_groups"] [data-jaam-repeater]').first();
    if (await directItems(groups).count() === 0) {
      await groups.locator(':scope > [data-jaam-repeater-add]').click();
    }
    const group = directItems(groups).first();
    const columns = group.locator('[data-jaam-field="megamenu_groups.columns"] [data-jaam-repeater]').first();
    if (await directItems(columns).count() === 0) {
      await columns.locator(':scope > [data-jaam-repeater-add]').click();
    }
    const column = directItems(columns).first();
    const links = column.locator('[data-jaam-field="megamenu_groups.columns.links"] [data-jaam-repeater]').first();

    const labelInputs = () => links.locator(
      ':scope > [data-jaam-repeater-items] input[name$="[label]"]');
    const before = await directItems(links).count();

    // Add two nested link rows and name them.
    for (const marker of ['پیوند آزمایشی الف', 'پیوند آزمایشی ب']) {
      await links.locator(':scope > [data-jaam-repeater-add]').click();
      await expect(directItems(links)).toHaveCount(
        before + (marker.endsWith('الف') ? 1 : 2));
      await labelInputs().last().fill(marker);
    }
    const values = () => labelInputs().evaluateAll(
      (els) => els.map((el) => el.value));
    expect((await values()).slice(-2))
      .toEqual(['پیوند آزمایشی الف', 'پیوند آزمایشی ب']);

    // Keyboard reorder: focus the last row's up button, press Enter.
    const lastItem = directItems(links).last();
    await lastItem.locator('[data-jaam-repeater-up]').first().focus();
    await page.keyboard.press('Enter');
    expect((await values()).slice(-2))
      .toEqual(['پیوند آزمایشی ب', 'پیوند آزمایشی الف']);
    // Names reindexed depth-aware: sequential link indexes, no dupes.
    const names = await labelInputs().evaluateAll(
      (els) => els.map((el) => el.getAttribute('name')));
    expect(new Set(names).size).toBe(names.length);
    names.forEach((name, i) => {
      expect(name).toContain(`[links][${i}][label]`);
    });

    // Remove with confirm: cancel keeps the row, confirm drops it.
    await directItems(links).last()
      .locator('[data-jaam-repeater-remove]').first().click();
    await confirmDialog(page, false);
    await expect(directItems(links)).toHaveCount(before + 2);
    await directItems(links).last()
      .locator('[data-jaam-repeater-remove]').first().click();
    await confirmDialog(page, true);
    await expect(directItems(links)).toHaveCount(before + 1);
    expect((await values()).at(-1)).toBe('پیوند آزمایشی ب');
    // Unsaved edit is marked dirty on the tab; nothing is saved.
    await expect(page.locator(
      '[data-jaam-tab-link="header"] [data-jaam-dirty-badge]')).toBeVisible();
  });

  test('T15 megamenu builder: create a group with column+link, keyboard-sort groups, screenshot', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await gotoPanel(page);
    const panel = await openTab(page, 'header',
      '[data-jaam-field="megamenu_groups"]');
    const groups = panel.locator('[data-jaam-field="megamenu_groups"] [data-jaam-repeater]').first();
    const titles = () => directItems(groups).evaluateAll(
      (items) => items.map((item) => item.querySelector(
        'input[name$="[title]"]')?.value));
    const before = await directItems(groups).count();
    test.skip(before >= 8, 'megamenu already at the 8-group cap');

    await groups.locator(':scope > [data-jaam-repeater-add]').click();
    await expect(directItems(groups)).toHaveCount(before + 1);
    const fresh = directItems(groups).last();
    await fresh.locator('input[name$="[title]"]').first()
      .fill('گروه آزمایشی مگامنو');
    await fresh.locator('select[name$="[mode]"]').first()
      .selectOption('manual').catch(() => {});
    const columns = fresh.locator(
      '[data-jaam-field="megamenu_groups.columns"] [data-jaam-repeater]').first();
    await columns.locator(':scope > [data-jaam-repeater-add]').click();
    const column = directItems(columns).last();
    await column.locator('input[name$="[title]"]').first()
      .fill('ستون آزمایشی');
    const links = column.locator(
      '[data-jaam-field="megamenu_groups.columns.links"] [data-jaam-repeater]').first();
    await links.locator(':scope > [data-jaam-repeater-add]').click();
    await links.locator('input[name$="[label]"]').last()
      .fill('پیوند آزمایشی مگامنو');

    // Keyboard-sort: move the fresh group up one place (if possible)
    // and prove the submitted order changed, then move it back.
    if (before >= 1) {
      const orderBefore = await titles();
      await fresh.locator('[data-jaam-repeater-up]').first().focus();
      await page.keyboard.press('Enter');
      const orderAfter = await titles();
      expect(orderAfter.at(-2)).toBe('گروه آزمایشی مگامنو');
      expect(orderAfter.at(-1)).toBe(orderBefore.at(-2));
      const moved = directItems(groups).nth(before - 1);
      await moved.locator('[data-jaam-repeater-down]').first().focus();
      await page.keyboard.press('Enter');
      expect((await titles()).at(-1)).toBe('گروه آزمایشی مگامنو');
    }
    await fresh.scrollIntoViewIfNeeded();
    await shot(page, 't15-megamenu-builder-1440.png');
  });

  test('T13 panel preview: 390x844 and 1440x900 named widths apply unsaved data, screenshots', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await gotoPanel(page);
    const panel = await openTab(page, 'header', '[data-jaam-preview]');
    const preview = panel.locator('[data-jaam-preview]').first();
    const frameEl = preview.locator('[data-jaam-preview-frame]');
    await expect(frameEl).toHaveAttribute('src', /jaam_preview=1/);
    const frame = page.frameLocator(
      '[data-jaam-tab-panel="header"] [data-jaam-preview-frame]');
    await preview.scrollIntoViewIfNeeded();
    await expect(frame.locator('[data-preview-placeholder="search_placeholder"]'))
      .toBeVisible({ timeout: 20000 });

    // Unsaved edit must reach the preview document (postMessage).
    const marker = 'جستجوی آزمایشی ذخیره‌نشده';
    await panel.locator('#jaam-field-search_placeholder').fill(marker);
    await expect(frame.locator('[data-preview-placeholder="search_placeholder"]'))
      .toHaveAttribute('placeholder', marker, { timeout: 5000 });

    // Mobile named width 390x844 (default pressed) + screenshot.
    await preview.locator('[data-jaam-preview-viewport="390x844"]').click();
    await expect(preview.locator('[data-jaam-preview-viewport="390x844"]'))
      .toHaveAttribute('aria-pressed', 'true');
    await expect(frameEl).toHaveAttribute('width', '390');
    await expect(frameEl).toHaveAttribute('height', '844');
    await preview.scrollIntoViewIfNeeded();
    await shot(page, 't13-preview-390x844.png');

    // Desktop named width 1440x900 + screenshot; unsaved data persists.
    await preview.locator('[data-jaam-preview-viewport="1440x900"]').click();
    await expect(preview.locator('[data-jaam-preview-viewport="1440x900"]'))
      .toHaveAttribute('aria-pressed', 'true');
    await expect(frameEl).toHaveAttribute('width', '1440');
    await expect(frameEl).toHaveAttribute('height', '900');
    await expect(frame.locator('[data-preview-placeholder="search_placeholder"]'))
      .toHaveAttribute('placeholder', marker, { timeout: 5000 });
    await preview.scrollIntoViewIfNeeded();
    await shot(page, 't13-preview-1440x900.png');

    // View-on-site link exists next to the preview controls.
    await expect(preview.locator('a[target="_blank"]')).toBeVisible();
  });

  test('T17 tab5 attribute picker: real Woo attribute select in the browser', async ({ page }) => {
    await gotoPanel(page);
    const panel = await openTab(page, 'shop', '#jaam-field-attr_color');
    const select = panel.locator('#jaam-field-attr_color');
    await expect(select).toBeVisible();
    const tag = await select.evaluate((el) => el.tagName);
    expect(tag).toBe('SELECT');
    const options = await select.locator('option').evaluateAll(
      (els) => els.map((el) => el.value));
    // Empty option = auto-detect semantics, always first.
    expect(options[0]).toBe('');
    const paOptions = options.filter((v) => v.startsWith('pa_'));
    if (paOptions.length === 0) {
      // No Woo attributes defined: the honest empty state links to
      // the WooCommerce attribute-creation screen (never a dead end).
      await expect(panel.locator(
        'a[href*="page=product_attributes"]').first()).toBeVisible();
    } else {
      const current = await select.inputValue();
      const pick = paOptions.find((v) => v !== current) ?? paOptions[0];
      await select.selectOption(pick);
      await expect(select).toHaveValue(pick);
      await expect(page.locator(
        '[data-jaam-tab-link="shop"] [data-jaam-dirty-badge]')).toBeVisible();
    }
    // The other mapping pickers render as selects too.
    for (const key of ['attr_brand', 'attr_storage', 'attr_ram']) {
      await expect(panel.locator(`#jaam-field-${key}`)).toBeVisible();
    }
    await select.scrollIntoViewIfNeeded();
    await shot(page, 't17-attribute-picker.png');
  });

  for (const width of [364, 320]) {
    test(`T54 live bulk-price mobile cards at ${width}px, no h-scroll, screenshot`, async ({ page }) => {
      await page.setViewportSize({ width, height: 844 });
      await gotoPanel(page);
      const panel = await openTab(page, 'shop', '.jaam-price-editor');
      await expect(panel.locator('.jaam-price-table tbody tr').first())
        .toBeVisible();
      const layout = await page.evaluate(() => {
        const thead = document.querySelector('.jaam-price-table thead');
        const row = document.querySelector('.jaam-price-table tbody tr');
        return {
          cards: document.querySelectorAll('.jaam-price-card').length,
          theadPos: thead ? getComputedStyle(thead).position : null,
          rowDisplay: row ? getComputedStyle(row).display : null,
          overflow: document.documentElement.scrollWidth
            - document.documentElement.clientWidth,
        };
      });
      expect(layout.cards).toBe(0); // single markup, CSS cards
      expect(layout.theadPos).toBe('absolute'); // visually hidden, AT-kept
      expect(layout.rowDisplay).toBe('block');
      expect(layout.overflow).toBeLessThanOrEqual(0);
      await expect(panel.locator('.jaam-price-applybar')).toBeVisible();
      await shot(page, `t54-price-cards-${width}.png`);
    });
  }

  test('T54 live breakpoint boundary: cards at 782px, table at 783px, screenshots', async ({ page }) => {
    await page.setViewportSize({ width: 782, height: 900 });
    await gotoPanel(page);
    await openTab(page, 'shop', '.jaam-price-editor');
    await expect(page.locator('.jaam-price-table tbody tr').first())
      .toBeVisible();
    const rowDisplay = () => page.evaluate(() => getComputedStyle(
      document.querySelector('.jaam-price-table tbody tr')).display);
    expect(await rowDisplay()).toBe('block');
    await shot(page, 't54-price-boundary-782.png');
    await page.setViewportSize({ width: 783, height: 900 });
    expect(await rowDisplay()).toBe('table-row');
    await shot(page, 't54-price-boundary-783.png');
  });

  for (const { name, width, height } of [
    { name: 'desktop', width: 1440, height: 900 },
    { name: 'mobile', width: 390, height: 844 },
  ]) {
    test(`T23 axe serious/critical = 0 on the live panel (${name} ${width}px)`, async ({ page }) => {
      await page.setViewportSize({ width, height });
      await gotoPanel(page);
      // Scope: our panel markup, not WP-admin chrome around it.
      const results = await new AxeBuilder({ page })
        .include('[data-jaam-panel]')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
        .analyze();
      const failures = tracker.check(results.violations);
      expect(failures, `panel ${name}:\n${failures.join('\n')}`).toEqual([]);
      if (name === 'desktop') await shot(page, 't23-panel-1440.png');
      else await shot(page, 't23-panel-390.png');
    });
  }

  test('T23 axe allowlist: no stale entries across the panel suite', () => {
    const failures = tracker.finish();
    expect(failures, failures.join('\n')).toEqual([]);
  });
});
