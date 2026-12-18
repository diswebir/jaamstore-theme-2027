// Visual matrix spec (fix round 5, audit r5 QA §5: 567-cell
// matrix unexecuted, manifest missing; seo-perf §7: font CLS
// unmeasured). Builder-runnable evidence on the installed
// Chromium: every runnable cell of the manifest
// (tests/e2e/visual-matrix-manifest.mjs, parsed from the
// governing plan/00/page-state-matrix.md) is opened on the test
// WP at its matrix width/height (README §2.1, DPR=1), its
// anchor_selector is asserted present, horizontal overflow is
// asserted absent, and a viewport screenshot is written. When
// JAAM_VISUAL_BASELINE points at a previous run's screenshot
// directory, each cell is pixel-diffed (pixelmatch threshold
// 0.1, README §2.1) and the diff pixel count recorded; the full
// 567-cell manifest with per-cell results (runnable /
// not-runnable-phase / diff) is written as manifest.json beside
// the screenshots. Not-runnable cells are recorded, never
// silently skipped: CI completes the matrix by growing RUNNABLE
// as phases 4-7 land their templates.
//
// Run (local Chromium, channel config as in closure H):
//   JAAM_VISUAL_BASE_URL=http://127.0.0.1:8080 \
//   JAAM_VISUAL_OUT=/tmp/jaam-visual \
//   npx playwright test tests/e2e/visual-matrix.spec.mjs \
//     --config /tmp/jaam-playwright.config.mjs
// Without JAAM_VISUAL_BASE_URL the live cells skip (declared)
// and only the manifest-shape test runs.
import { test, expect } from '@playwright/test';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import pixelmatch from 'pixelmatch';
import { PNG } from 'pngjs';
import { visualManifest } from './visual-matrix-manifest.mjs';

const BASE = process.env.JAAM_VISUAL_BASE_URL || '';
const OUT = process.env.JAAM_VISUAL_OUT || 'test-results/visual-matrix';
const BASELINE = process.env.JAAM_VISUAL_BASELINE || '';
// README §2.1 fixed viewport height per matrix width, DPR=1.
const HEIGHTS = {
  1440: 900, 1160: 800, 960: 800, 959: 800, 730: 900,
  650: 900, 390: 844, 364: 800, 320: 700,
};

const { states, cells } = visualManifest();
const results = new Map();

test('visual manifest is the full 70-state / 567-cell matrix', () => {
  expect(states).toHaveLength(70);
  expect(cells).toHaveLength(567);
  for (const state of states) {
    expect(state.widths, state.id).toHaveLength(state.cells);
  }
});

for (const cell of cells.filter((c) => c.runnable)) {
  test(`visual ${cell.id} @${cell.width}`, async ({ page }) => {
    test.skip(!BASE, 'JAAM_VISUAL_BASE_URL not set — live cell not exercised');
    await page.setViewportSize({ width: cell.width, height: HEIGHTS[cell.width] });
    const response = await page.goto(BASE + cell.path, { waitUntil: 'load' });
    // V-A47 is the real-404 state; every other runnable route is 200.
    expect(response.status(), `${cell.id} ${cell.path}`)
      .toBe(cell.id === 'V-A47' ? 404 : 200);
    await page.evaluate(() => document.fonts.ready);
    const anchor = page.locator(cell.anchor).first();
    await expect(anchor, `${cell.id} anchor ${cell.anchor}`).toBeVisible();
    await anchor.scrollIntoViewIfNeeded();
    const overflow = await page.evaluate(() => ({
      scrollWidth: document.documentElement.scrollWidth,
      innerWidth: window.innerWidth,
    }));
    expect(overflow.scrollWidth, `${cell.id} horizontal overflow`)
      .toBeLessThanOrEqual(overflow.innerWidth);
    mkdirSync(OUT, { recursive: true });
    const shot = join(OUT, `${cell.id}-${cell.width}.png`);
    await page.screenshot({ path: shot });
    let diffPixels = null;
    const baselineShot = BASELINE && join(BASELINE, `${cell.id}-${cell.width}.png`);
    if (baselineShot && existsSync(baselineShot)) {
      const a = PNG.sync.read(readFileSync(baselineShot));
      const b = PNG.sync.read(readFileSync(shot));
      expect([b.width, b.height]).toEqual([a.width, a.height]);
      diffPixels = pixelmatch(a.data, b.data, null, a.width, a.height,
        { threshold: 0.1 });
    }
    results.set(`${cell.id}@${cell.width}`, {
      ...cell, result: 'pass', screenshot: shot, diffPixels,
    });
  });
}

test.afterAll(() => {
  if (!BASE) return;
  mkdirSync(OUT, { recursive: true });
  const manifest = {
    generatedAt: new Date().toISOString(),
    baseUrl: BASE,
    totalCells: cells.length,
    runnableCells: cells.filter((c) => c.runnable).length,
    cells: cells.map((cell) => results.get(`${cell.id}@${cell.width}`) ?? {
      ...cell, result: 'not-runnable', reason: 'phase 4-7 template not built yet',
    }),
  };
  writeFileSync(join(OUT, 'manifest.json'), JSON.stringify(manifest, null, 2));
});

// Font CLS (seo-perf §7): layout-shift sum on home/shop with the
// shipped Vazirmatn swap, desktop + mobile widths. The value is
// recorded as a test annotation and asserted under the 0.1
// good-CLS bound; a red here is a real font-swap defect, not a
// threshold to relax silently.
for (const [path, width] of [['/', 1440], ['/', 390], ['/shop/', 1440], ['/shop/', 390]]) {
  test(`font CLS ${path} @${width}`, async ({ page }, testInfo) => {
    test.skip(!BASE, 'JAAM_VISUAL_BASE_URL not set — CLS not measured');
    await page.addInitScript(() => {
      window.__jaamCls = 0;
      new PerformanceObserver((list) => {
        for (const entry of list.getEntries()) {
          if (!entry.hadRecentInput) window.__jaamCls += entry.value;
        }
      }).observe({ type: 'layout-shift', buffered: true });
    });
    await page.setViewportSize({ width, height: HEIGHTS[width] });
    await page.goto(BASE + path, { waitUntil: 'load' });
    await page.evaluate(() => document.fonts.ready);
    await page.waitForTimeout(1000);
    const cls = await page.evaluate(() => window.__jaamCls);
    testInfo.annotations.push({
      type: 'cls', description: `${path} @${width} CLS=${cls}`,
    });
    console.log(`CLS ${path} @${width}: ${cls}`);
    expect(cls, `CLS ${path} @${width}`).toBeLessThan(0.1);
  });
}
