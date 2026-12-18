// Phase 2 partials closure — agent B: live-browser witnesses for the
// metabox tasks T28/T29/T31 (product sections + axe + screenshots),
// T32 (row delete-with-confirm + keyboard reorder), T34 (category
// orb preview), T35 (metabox dirty state + leave warning), T40
// (article card preview), T47 (service repeater delete/reorder/dirty
// + working error-summary link) and T36/T48 (axe on the metaboxes).
//
// Live-only, same env contract as phase2-admin.spec.mjs:
// JAAM_E2E_BASE_URL (test WP) + JAAM_E2E_USER / JAAM_E2E_PASS.
// Without them every test skips — a skipped live test is NOT gate
// evidence. Run serially: --workers=1.
// Idempotent: product/category/article edits are never saved. The
// only writes are (a) a throwaway draft service page the T47 test
// creates and trashes itself (or JAAM_E2E_SERVICE_PAGE_ID pointing at
// a coordinator-seeded FAQ-template draft), and (b) that page's own
// draft saves. Screenshots: plan/phase2-partials-closure/screenshots/.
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

async function shotEl(locator, name) {
  mkdirSync(shotDir, { recursive: true });
  await locator.screenshot({ path: join(shotDir, name) });
}

async function login(page) {
  await page.goto(`${base}/wp-login.php`);
  await page.fill('#user_login', process.env.JAAM_E2E_USER);
  await page.fill('#user_pass', process.env.JAAM_E2E_PASS);
  await page.click('#wp-submit');
  await page.waitForLoadState('networkidle');
}

// First real product's edit screen (the 6 imported products); falls
// back to a fresh product draft form. Never saved either way.
async function gotoProductEdit(page) {
  await page.goto(`${base}/wp-admin/edit.php?post_type=product`);
  const first = page.locator('#the-list tr .row-title').first();
  if (await first.count()) {
    await first.click();
  } else {
    await page.goto(`${base}/wp-admin/post-new.php?post_type=product`);
  }
  await page.waitForLoadState('networkidle');
  await expect(page.locator('#jaamstore-product .jaam-metabox')).toBeVisible();
  return page.locator('#jaamstore-product');
}

async function confirmDialog(page, ok) {
  const dialog = page.locator('[data-jaam-confirm]');
  await expect(dialog).toBeVisible();
  await dialog.locator(ok ? '[data-jaam-confirm-ok]' : '[data-jaam-confirm-cancel]')
    .click();
  await expect(dialog).toBeHidden();
}

async function expectAxeClean(page, include, label) {
  const results = await new AxeBuilder({ page })
    .include(include)
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
    .analyze();
  const failures = tracker.check(results.violations);
  expect(failures, `${label}:\n${failures.join('\n')}`).toEqual([]);
}

test.describe('phase2 partials — metaboxes (live test WP)', () => {
  test.skip(!live, 'JAAM_E2E_BASE_URL/USER/PASS not set — live metabox not exercised');
  test.beforeEach(async ({ page }) => { await login(page); });

  test('T28 product section 1: live card preview follows short name/caption/price mode, axe, screenshot', async ({ page }) => {
    test.setTimeout(120000);
    const box = await gotoProductEdit(page);
    const preview = box.locator('[data-jaam-card-preview]');
    await box.locator('#jaam-field-_jaam_short_name').fill('نام کوتاه آزمایشی');
    await box.locator('#jaam-field-_jaam_caption').fill('زیرعنوان آزمایشی کارت');
    await expect(preview.locator('strong')).toHaveText('نام کوتاه آزمایشی');
    await expect(preview).toContainText('زیرعنوان آزمایشی کارت');
    await box.locator('#jaam-field-_jaam_price_mode').selectOption('inquiry');
    await expect(preview).toContainText('استعلام از فروشگاه');
    await box.locator('#jaam-field-_jaam_price_mode').selectOption('auto');
    await expect(preview).toContainText('قابل خرید / خودکار');
    await preview.scrollIntoViewIfNeeded();
    await shotEl(box.locator('.jaam-metabox-section').first(),
      't28-product-card-preview.png');
    await expectAxeClean(page, '#jaamstore-product .jaam-metabox',
      'T28/T36 product metabox');
  });

  test('T29 product section 2: colors repeater add + palette color, counter, screenshot', async ({ page }) => {
    const box = await gotoProductEdit(page);
    const colors = box.locator('[data-jaam-repeater="colors"]');
    const rows = colors.locator(':scope > [data-jaam-row]');
    const before = await rows.count();
    const addBtn = box.locator('[data-jaam-add]', { hasText: 'افزودن رنگ' });
    if (await addBtn.isEnabled()) {
      await addBtn.click();
      await expect(rows).toHaveCount(before + 1);
    }
    const row = rows.last();
    await row.locator('input[name$="[name]"]').fill('قرمز آزمایشی');
    await row.locator('input[type="color"]').fill('#c62828');
    await expect(row.locator('input[type="color"]')).toHaveValue('#c62828');
    await expect(box.locator('[data-jaam-repeater-counter]').first())
      .toContainText('از ۱۲');
    await colors.scrollIntoViewIfNeeded();
    await shot(page, 't29-product-colors.png');
  });

  test('T31 product section 4: grouped specs rows, screenshot', async ({ page }) => {
    const box = await gotoProductEdit(page);
    const specs = box.locator('[data-jaam-repeater="specs"]');
    const rows = specs.locator(':scope > [data-jaam-row]');
    const before = await rows.count();
    const addBtn = box.locator('[data-jaam-add]', { hasText: 'افزودن مشخصه' });
    if (await addBtn.isEnabled()) {
      await addBtn.click();
      await expect(rows).toHaveCount(before + 1);
    }
    const row = rows.last();
    await row.locator('input[name$="[group]"]').fill('گروه آزمایشی');
    await row.locator('input[name$="[key]"]').fill('کلید آزمایشی');
    await row.locator('input[name$="[value]"]').fill('مقدار آزمایشی');
    await expect(row.locator('input[name$="[value]"]'))
      .toHaveValue('مقدار آزمایشی');
    await specs.scrollIntoViewIfNeeded();
    await shot(page, 't31-product-specs.png');
  });

  test('T32 metabox rows: delete needs confirm, keyboard reorder swaps values', async ({ page }) => {
    const box = await gotoProductEdit(page);
    const specs = box.locator('[data-jaam-repeater="specs"]');
    const rows = specs.locator(':scope > [data-jaam-row]');
    const addBtn = box.locator('[data-jaam-add]', { hasText: 'افزودن مشخصه' });
    // Two named rows at the end to reorder + delete.
    for (const marker of ['ردیف الف', 'ردیف ب']) {
      if (await addBtn.isEnabled()) await addBtn.click();
      await rows.last().locator('input[name$="[key]"]').fill(marker);
    }
    const keys = () => rows.locator('input[name$="[key]"]')
      .evaluateAll((els) => els.map((el) => el.value));
    expect((await keys()).slice(-2)).toEqual(['ردیف الف', 'ردیف ب']);

    // Keyboard reorder: focus last row's up button, press Enter.
    await rows.last().locator('[data-jaam-move="up"]').focus();
    await page.keyboard.press('Enter');
    expect((await keys()).slice(-2)).toEqual(['ردیف ب', 'ردیف الف']);
    await expect(page.locator('[data-jaam-metabox-live]'))
      .toContainText('جایگاه');

    // Delete: cancel keeps the row, confirm removes it.
    const count = await rows.count();
    await rows.last().locator('[data-jaam-remove]').click();
    await confirmDialog(page, false);
    await expect(rows).toHaveCount(count);
    await rows.last().locator('[data-jaam-remove]').click();
    await confirmDialog(page, true);
    await expect(rows).toHaveCount(count - 1);
    expect((await keys()).at(-1)).toBe('ردیف ب');
    await expect(page.locator('[data-jaam-metabox-live]'))
      .toContainText('حذف شد');
  });

  test('T34 category orb preview follows short label + style, screenshot', async ({ page }) => {
    await page.goto(
      `${base}/wp-admin/edit-tags.php?taxonomy=product_cat&post_type=product`);
    const firstTerm = page.locator('#the-list tr .row-title').first();
    if (await firstTerm.count()) await firstTerm.click();
    await page.waitForLoadState('networkidle');
    const orb = page.locator('[data-jaam-orb-preview]');
    await expect(orb).toBeVisible();
    await page.locator('#jaam-field-_jaam_short_label').fill('گوی آزمایشی');
    await expect(orb.locator('span')).toHaveText('گوی آزمایشی');
    await page.locator('#jaam-field-_jaam_orb_style').selectOption('blue');
    await expect(orb).toHaveClass(/jaam-orb--blue/);
    await orb.scrollIntoViewIfNeeded();
    await shotEl(orb, 't34-category-orb.png');
    await shot(page, 't34-category-form.png');
  });

  test('T35 metabox dirty state: leaving with unsaved metabox edit warns', async ({ page }) => {
    const box = await gotoProductEdit(page);
    // Clean page leaves without a dialog.
    let dialogs = 0;
    page.on('dialog', async (dialog) => {
      dialogs += 1;
      await dialog.dismiss(); // stay on the page
    });
    await box.locator('#jaam-field-_jaam_warranty').click();
    await page.keyboard.type('گارانتی آزمایشی');
    const urlBefore = page.url();
    await page.evaluate(() => { window.location.href = '/wp-admin/'; });
    await page.waitForTimeout(1000);
    expect(dialogs).toBeGreaterThanOrEqual(1);
    expect(page.url()).toBe(urlBefore); // dismiss kept us here
    await shot(page, 't35-metabox-dirty.png');
  });

  test('T40 article card preview follows the post title, axe, screenshot', async ({ page }) => {
    await page.goto(`${base}/wp-admin/post-new.php`);
    await page.waitForLoadState('networkidle');
    const box = page.locator('#jaamstore-article');
    await expect(box.locator('[data-jaam-article-preview]')).toBeVisible();
    await page.locator('#title').fill('عنوان آزمایشی مقاله');
    await expect(box.locator('[data-jaam-article-preview] strong'))
      .toHaveText('عنوان آزمایشی مقاله');
    await box.scrollIntoViewIfNeeded();
    await shotEl(box, 't40-article-card-preview.png');
    await expectAxeClean(page, '#jaamstore-article .jaam-metabox',
      'T40/T48 article metabox');
  });

  test('T36/T48 axe serious/critical = 0 on product + category metabox surfaces', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await gotoProductEdit(page);
    await expectAxeClean(page, '#jaamstore-product .jaam-metabox',
      'T36 product metabox desktop');
    await page.setViewportSize({ width: 390, height: 844 });
    await expectAxeClean(page, '#jaamstore-product .jaam-metabox',
      'T36 product metabox mobile');
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(
      `${base}/wp-admin/edit-tags.php?taxonomy=product_cat&post_type=product`);
    await expect(page.locator('[data-jaam-orb-preview]')).toBeVisible();
    await expectAxeClean(page, '.jaam-metabox', 'T36 category fields');
  });

  test('T47 service repeater: delete-confirm, keyboard reorder, dirty warning, error link works', async ({ page }) => {
    // Service templates ship with the front phases; the metabox keys
    // off _wp_page_template. Prefer a coordinator-seeded draft;
    // otherwise create a throwaway draft page and assign the FAQ
    // template meta through the classic form (option injected —
    // wp_insert_post stores the slug without a template file).
    let pageId = process.env.JAAM_E2E_SERVICE_PAGE_ID || '';
    let created = false;
    if (!pageId) {
      await page.goto(`${base}/wp-admin/post-new.php?post_type=page`);
      await page.locator('#title').fill('برگه خدماتی آزمایشی e2e');
      await page.evaluate(() => {
        const select = document.querySelector('#page_template');
        if (select && !select.querySelector('option[value="page-templates/template-faq.php"]')) {
          const opt = document.createElement('option');
          opt.value = 'page-templates/template-faq.php';
          opt.textContent = 'سوالات متداول';
          select.appendChild(opt);
        }
        if (select) select.value = 'page-templates/template-faq.php';
      });
      await page.click('#save-post');
      await page.waitForLoadState('networkidle');
      pageId = new URL(page.url()).searchParams.get('post') || '';
      created = Boolean(pageId);
    }
    expect(pageId, 'service draft page id').not.toBe('');

    try {
      await page.goto(`${base}/wp-admin/post.php?post=${pageId}&action=edit`);
      const box = page.locator('#jaamstore-service');
      const faq = box.locator('[data-jaam-repeater="faq"]');
      await expect(faq).toBeVisible();
      const sections = faq.locator(':scope > [data-jaam-row]');
      if (await sections.count() === 0) {
        await box.locator('[data-jaam-add]', { hasText: 'افزودن بخش' }).click();
      }
      const section = sections.first();
      await section.locator('input[name$="[title]"]').first()
        .fill('بخش آزمایشی');
      const items = section.locator('[data-jaam-repeater="faq-items"]');
      const itemRows = items.locator(':scope > [data-jaam-row]');
      const addQ = section.locator('[data-jaam-add]', { hasText: 'افزودن پرسش' });
      for (const marker of ['پرسش الف؟', 'پرسش ب؟']) {
        if (await addQ.isEnabled()) await addQ.click();
        await itemRows.last().locator('input[name$="[question]"]').fill(marker);
        await itemRows.last().locator('textarea[name$="[answer]"]')
          .fill('پاسخ آزمایشی');
      }
      const questions = () => itemRows.locator('input[name$="[question]"]')
        .evaluateAll((els) => els.map((el) => el.value));
      expect((await questions()).slice(-2)).toEqual(['پرسش الف؟', 'پرسش ب؟']);

      // Keyboard reorder inside the service repeater.
      await itemRows.last().locator('[data-jaam-move="up"]').focus();
      await page.keyboard.press('Enter');
      expect((await questions()).slice(-2)).toEqual(['پرسش ب؟', 'پرسش الف؟']);

      // Delete with confirm (cancel first).
      const count = await itemRows.count();
      await itemRows.last().locator('[data-jaam-remove]').click();
      await confirmDialog(page, false);
      await expect(itemRows).toHaveCount(count);
      await itemRows.last().locator('[data-jaam-remove]').click();
      await confirmDialog(page, true);
      await expect(itemRows).toHaveCount(count - 1);

      // Dirty warning on leave (metabox-only edit).
      let dialogs = 0;
      page.on('dialog', async (dialog) => {
        dialogs += 1;
        await dialog.dismiss();
      });
      await page.evaluate(() => { window.location.href = '/wp-admin/'; });
      await page.waitForTimeout(1000);
      expect(dialogs).toBeGreaterThanOrEqual(1);
      page.removeAllListeners('dialog');

      // Error-summary link must not be dead: an over-long section
      // title (>120 graphemes, MetaRegistry) fails the meta save and
      // the summary link targets the repeater container.
      await section.locator('input[name$="[title]"]').first()
        .fill('ب'.repeat(121));
      await page.locator('#save-post, #publish').first().click();
      await page.waitForLoadState('networkidle');
      const summary = page.locator(
        '#jaamstore-service [data-jaam-error-summary]');
      await expect(summary).toBeVisible();
      const link = summary.locator('a[href="#jaam-field-_jaam_faq_sections"]');
      await expect(link).toBeVisible();
      await link.click();
      await expect(page.locator('#jaam-field-_jaam_faq_sections'))
        .toBeVisible();
      expect(page.url()).toContain('#jaam-field-_jaam_faq_sections');
      await shot(page, 't47-service-faq-error-link.png');
      await expectAxeClean(page, '#jaamstore-service .jaam-metabox',
        'T47/T48 service metabox');
    } finally {
      if (created) {
        // Trash our throwaway draft (idempotent cleanup).
        await page.goto(`${base}/wp-admin/edit.php?post_type=page`);
        const row = page.locator(`#post-${pageId}`);
        if (await row.count()) {
          await row.hover();
          await row.locator('.submitdelete').click();
          await page.waitForLoadState('networkidle');
        }
      }
    }
  });

  test('T36/T48 axe allowlist: no stale entries across the metabox suite', () => {
    const failures = tracker.finish();
    expect(failures, failures.join('\n')).toEqual([]);
  });
});
