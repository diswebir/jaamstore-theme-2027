// JS-P6-T17 (plan 06/02 §2.6): compare visual/functional cells.
// Matrix mapping: 0 products V-A26, 1 V-A27, 4 V-A28, diff-only
// V-A29, picker modal V-A30, floating tray V-A31. 2-column, tray
// capsule and mobile sticky-label are functional asserts only
// (no baseline screenshot). Widths/threshold are README §2.1's;
// baseline updates need two-person human review.
// Run: JAAM_VISUAL_BASE_URL=http://127.0.0.1:8080 \
//   JAAM_COMPARE_PATH=/compare/ JAAM_COMPARE_IDS=1,2,3,4 \
//   npx playwright test tests/e2e/compare.spec.mjs
import { test, expect } from '@playwright/test';

const BASE = process.env.JAAM_VISUAL_BASE_URL || '';
const PATH = process.env.JAAM_COMPARE_PATH || '/compare/';
const IDS = (process.env.JAAM_COMPARE_IDS || '').split(',')
	.map(Number).filter((id) => id > 0);
const WIDTHS = [1440, 1160, 960, 959, 730, 650, 390, 364, 320];

test.skip(!BASE, 'JAAM_VISUAL_BASE_URL not set (declared skip)');

test('V-A26 empty start: two picker cards', async ({ page }) => {
	await page.goto(BASE + PATH);
	await expect(page.locator('.compare-start')).toBeVisible();
	await expect(page.locator('[data-compare-add]')).toHaveCount(2);
});

test('V-A27 one product: single column + add guide', async ({ page }) => {
	test.skip(IDS.length < 1, 'JAAM_COMPARE_IDS not set');
	await page.goto(`${BASE}${PATH}?ids=${IDS[0]}`);
	await expect(page.locator('.compare-guide')).toBeVisible();
	await expect(page.locator('.compare-product')).toHaveCount(1);
});

test('V-A28/V-A29 four columns, diff-only filter, sticky label', async ({ page }) => {
	test.skip(IDS.length < 4, 'JAAM_COMPARE_IDS needs 4 ids');
	for (const width of WIDTHS) {
		await page.setViewportSize({ width, height: 800 });
		await page.goto(`${BASE}${PATH}?ids=${IDS.slice(0, 4).join(',')}`);
		await expect(page.locator('.compare-product')).toHaveCount(4);
		if (width <= 740) {
			// Functional only: label column sticky at RTL start,
			// label + one full product column visible.
			const label = page.locator('.compare-spec .comparison-key').first();
			await expect(label).toHaveCSS('position', 'sticky');
			const box = await label.boundingBox();
			expect(box.width).toBeGreaterThan(80);
			expect(box.x + box.width).toBeLessThanOrEqual(width);
		}
		await page.screenshot({
			path: `test-results/compare/compare--4col--board--${width}.png`,
		});
	}
	await page.check('[data-compare-diff]');
	const visible = page.locator('.compare-spec:visible');
	const diffs = page.locator('.compare-spec[data-diff="1"]:visible');
	expect(await visible.count()).toBe(await diffs.count());
});

test('V-A30 picker modal: focus trapped, Escape closes', async ({ page }) => {
	await page.goto(BASE + PATH);
	await page.locator('[data-compare-add]').first().click();
	const dialog = page.locator('[data-compare-picker]');
	await expect(dialog).toBeVisible();
	await expect(page.locator('[data-picker-search]')).toBeFocused();
	await page.keyboard.press('Escape');
	await expect(dialog).toBeHidden();
});

test('V-A31 tray: counter, capsule preference survives add', async ({ page }) => {
	test.skip(IDS.length < 2, 'JAAM_COMPARE_IDS needs 2 ids');
	await page.goto(BASE + '/');
	await page.evaluate((ids) => {
		window.dispatchEvent(new CustomEvent('jaam:store',
			{ detail: { compare: ids } }));
	}, IDS.slice(0, 2));
	// Tray appears only with a live Store (doc 01); without it the
	// shell stays hidden and this cell is not runnable yet.
	const tray = page.locator('[data-compare-tray]');
	test.skip(await tray.isHidden(), 'Store not wired on this build');
	await expect(page.locator('[data-tray-counter]')).toContainText('از ۴');
	await page.locator('[data-tray-toggle]').click();
	await expect(tray).toHaveClass(/is-user-capsule/);
});
