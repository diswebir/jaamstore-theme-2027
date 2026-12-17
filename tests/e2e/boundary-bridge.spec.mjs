// Boundary bridge (01/02 §5.2, JS-P1-T21): every transferable breakpoint
// value has a boundary pair; at both widths of each pair there is no
// horizontal overflow and the owning module layout is intact. 27 width pairs
// + 1 height pair, transcribed from the §5.2 table (390 demo-only and
// max-width:960 demo rows have no pair, per canon).
//
// Default: harness page with the owning route's DELIVERED CSS bundle
// (fixture-harness serves assets/css/bundles/*, font variant by font
// presence, exactly like Enqueue).
// Live test WP: JAAM_E2E_BASE_URL=http://127.0.0.1:8080 runs the same pairs
// against the real routes in the table (serialize with the live-WP marker
// /tmp/jaam-live-owner and back up/restore the DB around theme activation —
// see plan/gate-records/G1.md). Rows whose owner is hidden until interaction
// (drawer/tray at 372/373 and 364/365) assert overflow only here; the
// visible-element asserts for those rows are a G1 manual/live check, because
// asserting on a hidden element is not a bridge pass (canon §5.2).
import { expect, test } from '@playwright/test';
import { BASE_URL, HARNESS_ORIGIN, ROUTE_CSS, installHarness } from './fixture-harness.mjs';

// [pair, route] — first route of the §5.2 row.
const PAIRS = [
  [[1330, 1331], '/'], [[1300, 1301], '/shop/'], [[1179, 1180], '/'],
  [[1180, 1181], '/'], [[1160, 1161], '/'], [[1159, 1160], '/'],
  [[1080, 1081], '/blog/'], [[1050, 1051], '/'], [[1040, 1041], '/cart/'],
  [[959, 960], '/'], [[835, 836], '/checkout/'], [[775, 776], '/'],
  [[740, 741], '/compare/'], [[735, 736], '/shop/'], [[730, 731], '/'],
  [[720, 721], '/'], [[650, 651], '/'], [[460, 461], '/'],
  [[425, 426], '/'], [[388, 389], '/'], [[380, 381], '/compare/'],
  [[374, 375], '/'], [[372, 373], '/'], [[370, 371], '/cart/'],
  [[364, 365], '/'], [[354, 355], '/'], [[346, 347], '/'],
];

// Live-route contract (audit r3 QA): every live route, shop included,
// carries the skip-link and #main[tabindex="-1"] — not only the two
// phase-1 templates the unit contract test reads.
async function expectLiveContract(page, label) {
  const contract = await page.evaluate(() => ({
    skipLink: document.querySelector('.skip-link')?.getAttribute('href') ?? null,
    mainTabindex: document.querySelector('#main')?.getAttribute('tabindex') ?? null,
  }));
  expect(contract.skipLink, `${label}: live skip-link`).toBe('#main');
  expect(contract.mainTabindex, `${label}: live #main tabindex`).toBe('-1');
}

async function expectNoOverflow(page, label) {
  const overflow = await page.evaluate(
    () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
  );
  expect(overflow, `${label}: horizontal overflow ${overflow}px`).toBeLessThanOrEqual(1);
}

// Beyond overflow (audit r2 UX §6): the owning layout must actually be
// intact at both widths of the pair — delivered bundle applied, skip
// link contract, visible independent controls >=44px tall, bottom bars
// stacked without overlap, skeleton reserved box present. Harness mode
// only; live routes assert overflow + the skip-link/#main contract
// (audit r3 QA: live /shop/ had neither and no test caught it), because
// phase 4-7 templates (and their controls) do not exist yet. The seven
// data-target44 controls are excluded from the generic scan here —
// their owning module is only in some route bundles — and measured by
// the dedicated test below under the correct bundle.
async function expectLayoutIntact(page, label) {
  const report = await page.evaluate(() => {
    const visible = (el) => {
      const r = el.getBoundingClientRect();
      const style = getComputedStyle(el);
      return r.width > 0 && r.height > 0 && style.display !== 'none'
        && style.visibility !== 'hidden';
    };
    const smallTargets = [];
    for (const el of document.querySelectorAll('button, a[href], summary, select')) {
      if (!visible(el) || el.closest('dialog:not([open])')) continue;
      if (el.hasAttribute('data-target44')) continue; // dedicated test below
      const r = el.getBoundingClientRect();
      if (r.height < 43.5) smallTargets.push(`${el.tagName}.${el.className}:${Math.round(r.height)}`);
    }
    const bars = [...document.querySelectorAll('[data-jaam-bar]')]
      .filter(visible).map((el) => el.getBoundingClientRect());
    let barsOverlap = false;
    for (let i = 0; i < bars.length; i += 1) {
      for (let j = i + 1; j < bars.length; j += 1) {
        if (bars[i].top < bars[j].bottom - 1 && bars[j].top < bars[i].bottom - 1) barsOverlap = true;
      }
    }
    const skeleton = document.querySelector('.jaam-skeleton');
    return {
      // Strong bundle evidence (audit r3 QA: fontFamily alone also
      // matched modular CSS): the delivered bundle stylesheet is the
      // loaded sheet AND its design tokens resolve on :root.
      bundleApplied: [...document.querySelectorAll('link[rel="stylesheet"]')]
        .some((l) => l.getAttribute('href')?.includes('/assets/css/bundles/bundle-'))
        && getComputedStyle(document.documentElement)
          .getPropertyValue('--ink').trim() !== '',
      skipLink: document.querySelector('.skip-link')?.getAttribute('href') ?? null,
      mainTabindex: document.querySelector('#main')?.getAttribute('tabindex') ?? null,
      mainWidth: document.querySelector('main')?.getBoundingClientRect().width ?? 0,
      viewportWidth: document.documentElement.clientWidth,
      smallTargets,
      barsOverlap,
      skeletonHeight: skeleton ? skeleton.getBoundingClientRect().height : 0,
    };
  });
  expect(report.bundleApplied, `${label}: delivered bundle not applied`).toBe(true);
  expect(report.skipLink, `${label}: skip-link`).toBe('#main');
  expect(report.mainTabindex, `${label}: #main tabindex`).toBe('-1');
  expect(report.mainWidth, `${label}: main wider than viewport`).toBeLessThanOrEqual(report.viewportWidth + 1);
  expect(report.smallTargets, `${label}: visible controls under 44px`).toEqual([]);
  expect(report.barsOverlap, `${label}: bottom bars overlap`).toBe(false);
  expect(report.skeletonHeight, `${label}: skeleton reserved box`).toBeGreaterThanOrEqual(72);
}

for (const [[a, b], route] of PAIRS) {
  test(`boundary pair ${a}/${b} on ${route}: no horizontal overflow`, async ({ page }) => {
    for (const width of [a, b]) {
      await page.setViewportSize({ width, height: width === 1179 || width === 1180 ? 800 : 900 });
      if (BASE_URL) {
        await page.goto(`${BASE_URL}${route}`);
      } else {
        await installHarness(page, ROUTE_CSS[route]);
        await page.goto(`${HARNESS_ORIGIN}/fixture`);
      }
      await expectNoOverflow(page, `${route} @${width}`);
      if (!BASE_URL) await expectLayoutIntact(page, `${route} @${width}`);
      else await expectLiveContract(page, `${route} @${width}`);
    }
  });
}

test('height pair 825/826 at width 1440: no horizontal overflow', async ({ page }) => {
  for (const height of [825, 826]) {
    await page.setViewportSize({ width: 1440, height });
    if (BASE_URL) {
      await page.goto(`${BASE_URL}/`);
    } else {
      await installHarness(page, ROUTE_CSS['/']);
      await page.goto(`${HARNESS_ORIGIN}/fixture`);
    }
    await expectNoOverflow(page, `/ @1440x${height}`);
    if (!BASE_URL) await expectLayoutIntact(page, `/ @1440x${height}`);
  }
});

test('official boundary: 959 mobile / 960 desktop (matchMedia + bottom bar)', async ({ page }) => {
  await installHarness(page, ROUTE_CSS['/']);
  await page.setViewportSize({ width: 959, height: 900 });
  await page.goto(`${HARNESS_ORIGIN}/fixture`);
  expect(await page.evaluate(() => matchMedia('(max-width: 959px)').matches)).toBe(true);
  expect(await page.evaluate(() => matchMedia('(min-width: 960px)').matches)).toBe(false);
  await page.setViewportSize({ width: 960, height: 900 });
  expect(await page.evaluate(() => matchMedia('(max-width: 959px)').matches)).toBe(false);
  expect(await page.evaluate(() => matchMedia('(min-width: 960px)').matches)).toBe(true);
});

// The sub-44px selectors audits r3/r4 UX §1 found outside the unit
// list, measured in a real browser under the bundle that owns each
// module (shop/content/base-navigation). Widths are per-selector:
// .tray-remove is display:none at <=959px (desktop control), so it is
// measured at 1440/960 where it is visible; the rest at mobile widths
// where their overrides apply. This is the browser backstop that
// catches them if the unit list (53 -> 55, fix round 4) drifts.
const TARGET44 = [
  ['.filter-top button', '/shop/', [390, 320], false],
  ['.filter-toggle', '/shop/', [390, 320], false],
  ['.picker-form select', '/shop/', [390, 320], false],
  ['.amount-inputs label', '/shop/', [390, 320], false],
  ['.service-navigation a', '/blog/', [390, 320], false],
  ['.read-sidebar nav a', '/blog/', [390, 320], false],
  ['.mega-heading > a', '/', [390, 320], false],
  ['.tray-remove', '/', [1440, 960], false],
  ['.product-card .add-button', '/', [390, 320], true],
];
for (const [selector, route, widths, needsWidth] of TARGET44) {
  test(`44px target ${selector} under ${route} bundle (${widths.join('px + ')}px)`, async ({ page }) => {
    for (const width of widths) {
      await page.setViewportSize({ width, height: 844 });
      await installHarness(page, ROUTE_CSS[route]);
      await page.goto(`${HARNESS_ORIGIN}/fixture`);
      const box = await page.evaluate((sel) => {
        const el = document.querySelector(`[data-target44="${sel}"]`);
        if (!el) return null;
        const r = el.getBoundingClientRect();
        const style = getComputedStyle(el);
        return {
          height: r.height, width: r.width,
          display: style.display, visibility: style.visibility,
          matches: el.matches(sel),
        };
      }, selector);
      expect(box, `${selector} fixture markup present`).not.toBeNull();
      expect(box.matches, `${selector} markup really matches the selector`).toBe(true);
      expect(box.display, `${selector} visible @${width}`).not.toBe('none');
      expect(box.height, `${selector} height @${width}`).toBeGreaterThanOrEqual(43.5);
      if (needsWidth) {
        expect(box.width, `${selector} width @${width}`).toBeGreaterThanOrEqual(43.5);
      }
    }
  });
}
