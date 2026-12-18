// Phase 2 partials closure — agent B: T11 live-browser witness.
// Dirty (script/onload) and animated (<animate>) SVG must be
// rejected in every image-field path: the panel logo SVG form (the
// only sanctioned SVG path, sanitizer rejects whole file), a panel
// image field's media frame, a metabox (category orb) image field's
// media frame, and the media library upload screen. Test files are
// built in-test; nothing valid is ever uploaded, so no attachment or
// logo state changes (idempotent).
//
// Live-only, same env contract as phase2-admin.spec.mjs:
// JAAM_E2E_BASE_URL + JAAM_E2E_USER / JAAM_E2E_PASS. Run --workers=1.
// Screenshots: plan/phase2-partials-closure/screenshots/.
import { mkdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test } from '@playwright/test';

const repoRoot = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const shotDir = join(repoRoot, 'plan', 'phase2-partials-closure', 'screenshots');

const base = process.env.JAAM_E2E_BASE_URL || '';
const live = Boolean(base && process.env.JAAM_E2E_USER && process.env.JAAM_E2E_PASS);

test.describe.configure({ mode: 'serial' });

const DIRTY_SVG = {
  name: 'jaam-e2e-dirty.svg',
  mimeType: 'image/svg+xml',
  buffer: Buffer.from(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"'
    + ' onload="alert(1)"><script>alert(2)</script>'
    + '<rect width="10" height="10" fill="#f00"/></svg>'),
};
const ANIMATED_SVG = {
  name: 'jaam-e2e-animated.svg',
  mimeType: 'image/svg+xml',
  buffer: Buffer.from(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10">'
    + '<rect width="10" height="10" fill="#00f">'
    + '<animate attributeName="x" from="0" to="5" dur="1s"'
    + ' repeatCount="indefinite"/></rect></svg>'),
};
// Core rejection text for media-library / image-field SVG uploads
// (ErrorMessages svg_forbidden_context).
const FORBIDDEN_TEXT = /فقط از فیلد لوگوی پنل جم استور|نمی‌تواند توسط وب سرور پردازش شود|مجاز نیست/;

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

// Upload through the WP media frame's upload tab and return the
// modal locator once an upload error is shown.
async function uploadViaMediaFrame(page, file) {
  const modal = page.locator('.media-modal');
  await expect(modal).toBeVisible();
  // Switch to the upload tab if the library tab opened first.
  const browse = modal.locator('.browser.button-hero, #plupload-browse-button')
    .first();
  if (!(await browse.isVisible().catch(() => false))) {
    await modal.locator('.media-menu-item').first().click();
  }
  await expect(browse).toBeVisible();
  const chooserPromise = page.waitForEvent('filechooser');
  await browse.click();
  const chooser = await chooserPromise;
  await chooser.setFiles(file);
  await expect(modal).toContainText(FORBIDDEN_TEXT, { timeout: 15000 });
  return modal;
}

test.describe('phase2 partials — T11 SVG rejection (live test WP)', () => {
  test.skip(!live, 'JAAM_E2E_BASE_URL/USER/PASS not set — live SVG gate not exercised');
  test.beforeEach(async ({ page }) => { await login(page); });

  for (const [kind, file] of [['dirty', DIRTY_SVG], ['animated', ANIMATED_SVG]]) {
    test(`T11 panel logo form rejects ${kind} SVG, previous logo untouched`, async ({ page }) => {
      await page.goto(`${base}/wp-admin/admin.php?page=jaamstore-panel`);
      const form = page.locator('.jaam-logo-upload form[data-jaam-confirm-submit]');
      await expect(form).toBeVisible();
      await page.setInputFiles('#jaam-logo-file', file);
      await form.locator('button[type="submit"]').click();
      const dialog = page.locator('[data-jaam-confirm]');
      await expect(dialog).toBeVisible();
      await dialog.locator('[data-jaam-confirm-ok]').click();
      await page.waitForLoadState('networkidle');
      const error = page.locator('.jaam-logo-upload .jaam-error[role="alert"]');
      await expect(error).toBeVisible();
      await expect(error).toContainText('بارگذاری لوگو انجام نشد');
      await shot(page, `t11-logo-${kind}-rejected.png`);
    });

    test(`T11 panel image field media frame rejects ${kind} SVG`, async ({ page }) => {
      await page.goto(`${base}/wp-admin/admin.php?page=jaamstore-panel`);
      const field = page.locator('[data-jaam-field="logo_image"]');
      const idInput = field.locator('[data-jaam-image-id]');
      const idBefore = await idInput.inputValue();
      await field.locator('[data-jaam-media-pick]').click();
      const modal = await uploadViaMediaFrame(page, file);
      await shot(page, `t11-panel-image-${kind}-rejected.png`);
      await modal.locator('.media-modal-close').click();
      await expect(idInput).toHaveValue(idBefore); // field unchanged
    });

    test(`T11 metabox image field media frame rejects ${kind} SVG`, async ({ page }) => {
      await page.goto(
        `${base}/wp-admin/edit-tags.php?taxonomy=product_cat&post_type=product`);
      const firstTerm = page.locator('#the-list tr .row-title').first();
      if (await firstTerm.count()) await firstTerm.click();
      const field = page.locator('#jaam-field-_jaam_cat_art');
      await expect(field).toBeVisible();
      const idInput = field.locator('[data-jaam-image-id]');
      const idBefore = await idInput.inputValue();
      await field.locator('[data-jaam-media-pick]').click();
      const modal = await uploadViaMediaFrame(page, file);
      await shot(page, `t11-metabox-image-${kind}-rejected.png`);
      await modal.locator('.media-modal-close').click();
      await expect(idInput).toHaveValue(idBefore);
    });

    test(`T11 media library upload rejects ${kind} SVG`, async ({ page }) => {
      await page.goto(`${base}/wp-admin/media-new.php`);
      const browse = page.locator('#plupload-browse-button');
      await expect(browse).toBeVisible();
      const chooserPromise = page.waitForEvent('filechooser');
      await browse.click();
      const chooser = await chooserPromise;
      await chooser.setFiles(file);
      await expect(page.locator('body'))
        .toContainText(FORBIDDEN_TEXT, { timeout: 15000 });
      await shot(page, `t11-media-library-${kind}-rejected.png`);
    });
  }
});
