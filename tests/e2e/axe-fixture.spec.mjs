// G1 accessibility gate specs (JS-P1-T17 / JS-P1-T38 / JS-P1-T40):
// axe on the component fixture AND on the real phase-1 page templates
// (index.php, woo-classic.php, woocommerce/archive-product.php,
// woocommerce/single-product.php — audits r3/r4 UX §5), plus WCAG 1.4.12
// text-spacing with no clipped/overflowing text anywhere in body
// (header/bars/toast included, not only main leaves).
// Disposition (canon 01/02 §4.2.1.1): serious/critical always fail;
// moderate/minor fail unless tracked in axe-allowlist.json with a
// named owner and an unexpired date (axe-disposition.mjs).
// Locked tooling only: @axe-core/playwright 4.14.1 + axe-core 4.14.1 +
// Playwright 1.66.0 (package-lock.json; CI installs pinned Chromium
// and runs this spec in the required plan-consistency job).
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { createDispositionTracker, loadAxeAllowlist } from './axe-disposition.mjs';
import { ROUTE_CSS, gotoFixture, gotoTemplate } from './fixture-harness.mjs';

const WIDTHS = [
  { name: 'desktop', width: 1440, height: 900 },
  { name: 'mobile', width: 390, height: 844 },
];

// Suite-level stale ratchet (audit r4 UX §5): one tracker for the
// whole file; serial mode keeps every axe test in one worker so the
// final stale check judges all widths/templates together, instead of
// flagging an entry "stale" in tests where its violation is absent.
test.describe.configure({ mode: 'serial' });
const tracker = createDispositionTracker(
  loadAxeAllowlist(), new Date().toISOString().slice(0, 10));

async function expectAxeClean(page, label) {
  const results = await new AxeBuilder({ page })
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
    .analyze();
  const failures = tracker.check(results.violations);
  expect(failures, `${label}:\n${failures.join('\n')}`).toEqual([]);
}

for (const { name, width, height } of WIDTHS) {
  test(`axe serious/critical = 0, moderate/minor dispositioned, on ui fixture (${name} ${width}px)`, async ({ page }) => {
    await page.setViewportSize({ width, height });
    await gotoFixture(page);
    await expectAxeClean(page, `ui fixture ${name}`);
  });

  test(`axe on index.php template (${name} ${width}px)`, async ({ page }) => {
    await page.setViewportSize({ width, height });
    await gotoTemplate(page, 'index.php', ROUTE_CSS['/blog/']);
    await expectAxeClean(page, `index.php ${name}`);
  });

  test(`axe on woo-classic.php template (${name} ${width}px)`, async ({ page }) => {
    await page.setViewportSize({ width, height });
    await gotoTemplate(page, 'woo-classic.php', ROUTE_CSS['/cart/']);
    await expectAxeClean(page, `woo-classic.php ${name}`);
  });

  test(`axe on shop archive template (${name} ${width}px)`, async ({ page }) => {
    await page.setViewportSize({ width, height });
    await gotoTemplate(page, 'woocommerce/archive-product.php', ROUTE_CSS['/shop/']);
    await expectAxeClean(page, `archive-product.php ${name}`);
  });

  test(`axe on single-product template (${name} ${width}px)`, async ({ page }) => {
    await page.setViewportSize({ width, height });
    await gotoTemplate(page, 'woocommerce/single-product.php', ROUTE_CSS['/shop/']);
    await expectAxeClean(page, `single-product.php ${name}`);
  });

  test(`WCAG 1.4.12 text-spacing: no clipped text in body, no horizontal overflow (${name})`, async ({ page }) => {
    await page.setViewportSize({ width, height });
    await gotoFixture(page);
    // Canon 01/02 §4.2.1.8 forced spacing values.
    await page.addStyleTag({
      content: `* { line-height: 1.5 !important; letter-spacing: 0.12em !important; word-spacing: 0.16em !important; }
        p { margin-bottom: 2em !important; }`,
    });
    const report = await page.evaluate(() => {
      const clipped = [];
      // Whole body, not only main (audit r3 UX §5): header search,
      // bottom bars, toast and skip-link live outside main.
      for (const el of document.querySelectorAll('body *')) {
        if (!el.textContent?.trim() || el.children.length > 0) continue;
        const style = getComputedStyle(el);
        if (style.display === 'none' || style.visibility === 'hidden') continue;
        // Text cut off by a fixed box (line-clamp is exempt: it is the
        // canon truncation contract, and full text stays in the DOM).
        const clamped = style.webkitLineClamp && style.webkitLineClamp !== 'none';
        if (clamped) continue;
        const cutY = style.overflowY === 'hidden' && el.scrollHeight > el.clientHeight + 1;
        const cutX = style.overflowX === 'hidden' && el.scrollWidth > el.clientWidth + 1;
        if (cutY || cutX) clipped.push(`${el.tagName}.${el.className}`);
      }
      return {
        clipped,
        horizontalOverflow: document.documentElement.scrollWidth > document.documentElement.clientWidth + 1,
      };
    });
    expect(report.clipped).toEqual([]);
    expect(report.horizontalOverflow).toBe(false);
  });
}

test('axe allowlist: no stale entries across the whole suite', () => {
  const failures = tracker.finish();
  expect(failures, failures.join('\n')).toEqual([]);
});
