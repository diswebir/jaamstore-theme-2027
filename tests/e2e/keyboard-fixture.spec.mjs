// G1 real-browser keyboard specs (JS-P1-T36 modal/gallery, JS-P1-T37 toast,
// JS-P1-T42 bottom bars). Unit tests use a fake DOM; these run the shipped
// main.js in pinned Chromium with keyboard only (no mouse), per acceptance.
// Screen-reader announcement itself is a manual G1 check (recorded in
// plan/gate-records/G1.md); here we assert the live-region contract a screen
// reader consumes: role=status/alert swap, text present, focus preserved.
import { expect, test } from '@playwright/test';
import { gotoFixture } from './fixture-harness.mjs';

// Real keyboard walk: press Tab until the predicate on document.activeElement
// holds (bounded). No programmatic focus() — reachability and Tab order are
// exactly what is under test (audit r3 UX §5).
async function tabUntil(page, predicate, label, max = 120) {
  for (let i = 0; i < max; i += 1) {
    if (await page.evaluate(predicate)) return i;
    await page.keyboard.press('Tab');
  }
  throw new Error(`Tab walk never reached ${label} in ${max} presses`);
}

test('modal: keyboard open, Tab trap, gallery Escape closes only top layer, focus returns', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await gotoFixture(page);

  const opener = page.locator('[data-modal-open="fixture-modal"]');
  await tabUntil(page,
    () => document.activeElement?.dataset?.modalOpen === 'fixture-modal',
    'modal opener');
  await expect(opener).toBeFocused();
  await page.keyboard.press('Enter');
  const modal = page.locator('#fixture-modal');
  await expect(modal).toHaveJSProperty('open', true);
  // Initial focus lands inside the dialog.
  expect(await page.evaluate(() => document.querySelector('#fixture-modal').contains(document.activeElement))).toBe(true);

  // Tab cycle never leaves the open dialog.
  for (let i = 0; i < 8; i += 1) {
    await page.keyboard.press('Tab');
    expect(await page.evaluate(() => document.querySelector('#fixture-modal').contains(document.activeElement))).toBe(true);
  }
  for (let i = 0; i < 8; i += 1) {
    await page.keyboard.press('Shift+Tab');
    expect(await page.evaluate(() => document.querySelector('#fixture-modal').contains(document.activeElement))).toBe(true);
  }

  // Gallery opens as second dialog; Escape closes only the gallery.
  await tabUntil(page,
    () => document.activeElement?.dataset?.modalOpen === 'fixture-gallery',
    'gallery opener inside modal');
  await page.keyboard.press('Enter');
  await expect(page.locator('#fixture-gallery')).toHaveJSProperty('open', true);
  await page.keyboard.press('Escape');
  await expect(page.locator('#fixture-gallery')).toHaveJSProperty('open', false);
  await expect(modal).toHaveJSProperty('open', true);

  // Escape closes the modal and focus returns to the opener.
  await page.keyboard.press('Escape');
  await expect(modal).toHaveJSProperty('open', false);
  await expect(opener).toBeFocused();
});

test('toast: live region announces, action reachable by keyboard, focus not lost on close', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await gotoFixture(page);

  // Real API (toast.js): show(message, { type:'error', action:{label,onClick} }).
  // The round-1 spec passed {actionLabel}/{error:true}, which the API
  // ignores — action stayed hidden and role stayed status (audit r2 UX §6).
  const opener = page.locator('[data-modal-open="fixture-modal"]');
  await tabUntil(page,
    () => document.activeElement?.dataset?.modalOpen === 'fixture-modal',
    'toast-test opener');
  await page.evaluate(() => window.jaamUi.toast.show('به سبد خرید اضافه شد', { action: { label: 'مشاهده سبد', onClick: () => {} } }));
  const toast = page.locator('#jaam-toast');
  await expect(toast).toBeVisible();
  await expect(toast).toHaveAttribute('role', 'status');
  await expect(toast.locator('.toast-message')).toHaveText('به سبد خرید اضافه شد');
  await expect(toast.locator('.toast-action')).toBeVisible();
  await expect(toast.locator('.toast-action')).toHaveText('مشاهده سبد');

  // Error replaces status with alert role (screen-reader contract, T37).
  await page.evaluate(() => window.jaamUi.toast.show('خطا در افزودن', { type: 'error', action: { label: 'تلاش دوباره', onClick: () => {} } }));
  await expect(toast).toHaveAttribute('role', 'alert');
  await expect(toast.locator('.toast-action')).toHaveText('تلاش دوباره');

  // Action reachable by real Tab traversal from the opener (audit r3
  // UX §5: the old spec used focus(), which proves nothing about Tab
  // order or timer expiry). The error toast stays until manual close
  // (timings canon), so the walk cannot race the success timer; the
  // walk itself is the assertion that keyboard users can reach it.
  const action = toast.locator('.toast-action');
  const presses = await tabUntil(page,
    () => document.activeElement?.classList?.contains('toast-action'),
    'toast action');
  expect(presses).toBeGreaterThan(0);
  await expect(action).toBeFocused();
  await expect(toast).toBeVisible();
  // Continue Tabbing to the close button and close by keyboard;
  // focus must return to the opener, not drop to body.
  await tabUntil(page,
    () => document.activeElement?.classList?.contains('toast-close'),
    'toast close');
  await page.keyboard.press('Enter');
  await expect(toast).toBeHidden();
  await expect(opener).toBeFocused();
});

test('bottom bars (mobile): Tab to end of page, focused link not covered by bars', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await gotoFixture(page);

  const endLink = page.locator('#fixture-end a');
  // Real keyboard walk to the end of the page (not a synthetic focus()).
  await page.locator('body').press('Tab');
  let reached = false;
  for (let i = 0; i < 80 && !reached; i += 1) {
    reached = await page.evaluate(() => document.activeElement?.closest('#fixture-end') !== null);
    if (!reached) await page.keyboard.press('Tab');
  }
  expect(reached).toBe(true);
  await expect(endLink).toBeFocused();
  const covered = await page.evaluate(() => {
    const link = document.querySelector('#fixture-end a').getBoundingClientRect();
    for (const bar of document.querySelectorAll('[data-jaam-bar]')) {
      const r = bar.getBoundingClientRect();
      if (r.height > 0 && link.bottom > r.top && link.top < r.bottom) return bar.dataset.jaamBar;
    }
    return null;
  });
  expect(covered).toBeNull();
  // Coordinator published the stacked height for scroll-padding (T42).
  const pad = await page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--scroll-pad-bottom'));
  expect(pad.trim()).not.toBe('');
});
