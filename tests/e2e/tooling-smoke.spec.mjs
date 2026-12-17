// Tool-lock smoke (G0): proves the pinned Playwright Chromium binary actually
// launches at DPR=1 (README §2.1). Real E2E/visual suites land with
// JS-P0-T49/T53; this spec exists so CI exercises `playwright install
// chromium` + a real browser run on every PR, not just the lockfile.
import { expect, test } from '@playwright/test';

test('pinned chromium launches and renders at DPR=1', async ({ page }) => {
  await page.setContent('<!doctype html><title>jaam-tooling-smoke</title><h1>ok</h1>');
  await expect(page).toHaveTitle('jaam-tooling-smoke');
  await expect(page.locator('h1')).toHaveText('ok');
  expect(await page.evaluate(() => window.devicePixelRatio)).toBe(1);
});
