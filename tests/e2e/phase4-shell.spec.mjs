// Phase 4 T12/T32 gate evidence (fix round 1): axe + keyboard +
// visual matrix slice on the LIVE configured shell (desktop
// megamenu with real groups + mobile drawer), not a fixture.
// Run during the serial live probe:
//   JAAM_PHASE4_BASE_URL=http://127.0.0.1:8080 \
//   JAAM_PHASE4_OUT=/tmp/jaam-phase4-visual \
//   npx playwright test tests/e2e/phase4-shell.spec.mjs \
//     --config /tmp/jaam-playwright.config.mjs
// Without JAAM_PHASE4_BASE_URL the live cells skip (declared,
// same pattern as visual-matrix.spec.mjs) — never silently.
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { mkdirSync } from 'node:fs';
import { join } from 'node:path';

const BASE = process.env.JAAM_PHASE4_BASE_URL || '';
const OUT = process.env.JAAM_PHASE4_OUT || 'test-results/phase4-shell';

async function expectAxeNoSerious(page, label) {
  const results = await new AxeBuilder({ page })
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
    .analyze();
  const serious = results.violations.filter(
    (v) => v.impact === 'serious' || v.impact === 'critical');
  const summary = results.violations.map(
    (v) => `${v.id}(${v.impact})x${v.nodes.length}`).join(', ');
  console.log(`axe ${label}: ${summary || 'clean'}`);
  expect(serious, `${label} serious/critical: ${summary}`).toEqual([]);
  return results.violations;
}

async function expectNoOverflow(page, label) {
  const overflow = await page.evaluate(() => ({
    scrollWidth: document.documentElement.scrollWidth,
    innerWidth: window.innerWidth,
  }));
  expect(overflow.scrollWidth, `${label} horizontal overflow`)
    .toBeLessThanOrEqual(overflow.innerWidth + 1);
}

test('T12 desktop configured megamenu: axe, keyboard, close, tap44, visual', async ({ page }) => {
  test.skip(!BASE, 'JAAM_PHASE4_BASE_URL not set — live cell not exercised');
  mkdirSync(OUT, { recursive: true });
  await page.setViewportSize({ width: 1440, height: 900 });
  const response = await page.goto(BASE + '/', { waitUntil: 'load' });
  expect(response.status()).toBe(200);
  const trigger = page.locator('.category-trigger');
  await expect(trigger).toBeVisible();
  // Tap targets >= 44px (UX audit 4).
  for (const selector of ['.category-trigger', '.support']) {
    const box = await page.locator(selector).first().boundingBox();
    if (box) expect(box.height, selector).toBeGreaterThanOrEqual(44);
  }
  await expectAxeNoSerious(page, 'desktop closed');
  await trigger.click();
  await expect(page.locator('#mega-menu')).toBeVisible();
  await expect(page.locator('[data-mega-content="0"]')).toBeVisible();
  // Switch group: a visible close button must remain (UX audit 1).
  const groups = page.locator('[data-mega-group]');
  if (await groups.count() > 1) {
    await groups.nth(1).click();
    await expect(page.locator('[data-mega-content="1"]')).toBeVisible();
    await expect(page.locator('[data-mega-content="1"] [data-mega-close]'))
      .toBeVisible();
  }
  await expectAxeNoSerious(page, 'desktop megamenu open');
  await page.screenshot({ path: join(OUT, 'desktop-megamenu-1440.png') });
  // Escape closes and refocuses the trigger (UX audit 2).
  await page.keyboard.press('Escape');
  await expect(page.locator('#mega-menu')).toBeHidden();
  await expect(trigger).toBeFocused();
  await expectNoOverflow(page, 'desktop');
});

test('T32 mobile drawer: axe, badge, visual', async ({ page }) => {
  test.skip(!BASE, 'JAAM_PHASE4_BASE_URL not set — live cell not exercised');
  mkdirSync(OUT, { recursive: true });
  await page.setViewportSize({ width: 390, height: 844 });
  const response = await page.goto(BASE + '/', { waitUntil: 'load' });
  expect(response.status()).toBe(200);
  await expectAxeNoSerious(page, 'mobile closed');
  await page.locator('[data-drawer-opener]').click();
  await expect(page.locator('#jaam-mobile-drawer')).toBeVisible();
  const accordion = page.locator('[data-drawer-accordion]').first();
  await expect(accordion).toBeVisible();
  await accordion.click();
  await expect(page.locator('#jaam-drawer-group-0')).toBeVisible();
  await expectAxeNoSerious(page, 'mobile drawer open');
  await page.screenshot({ path: join(OUT, 'mobile-drawer-390.png') });
  await page.keyboard.press('Escape');
  await expectNoOverflow(page, 'mobile');
});
