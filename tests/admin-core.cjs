// Offline replay of five complete, disposable wp-admin responses. Never commit their HTML/nonces.
const { chromium } = require('playwright-core');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
(async () => {
  const browser = await chromium.launch({
    executablePath: process.env.CHROMIUM_PATH,
    args: ['--no-sandbox', '--disable-gpu'],
  });
  try {
    const page = await browser.newPage();
    page.setDefaultTimeout(5000);
    const errors = [];
    page.on('pageerror', (e) => errors.push(e.message));
    const core = path.resolve(process.env.WP_CORE_DIR);
    const theme = path.resolve('wp-content/themes/jaamstore');
    const origin = 'http://example.test';
    const screens = ['admin', 'post-new', 'edit-tags', 'page', 'post'];
    await page.route('**/*', (route) => {
      const url = new URL(route.request().url());
      if (url.origin !== origin || !url.pathname.startsWith('/site/')) return route.abort();
      const screen = screens.find((id) => url.pathname === `/site/wp-admin/${id}.php`);
      if (screen && route.request().isNavigationRequest())
        return route.fulfill({ path: path.join(process.argv[2], screen + '.html') });
      const file = url.pathname.slice(6);
      if (!/\.(css|js|png|svg|woff2?|gif|webp|jpg)$/.test(file)) return route.abort();
      const prefix = 'wp-content/themes/jaamstore/';
      const local = file.startsWith(prefix)
        ? path.join(theme, file.slice(prefix.length))
        : path.join(core, file);
      return fs.existsSync(local) ? route.fulfill({ path: local }) : route.abort();
    });
    for (const screen of screens) {
      await page.goto(`${origin}/site/wp-admin/${screen}.php`);
      await page.waitForSelector('.jaam-fields .j-field', { state: 'attached' });
      assert.equal(await page.locator('.jaam-fields:not([hidden] *) > input:disabled').count(), 0);
      if (screen === 'admin') {
        await page.locator('[data-field=logo] button').first().click();
        await page.waitForSelector('.media-modal');
        await page.keyboard.press('Escape');
        await page.waitForSelector('.media-modal', { state: 'hidden' });
        for (const width of [375, 1280]) {
          await page.setViewportSize({ width, height: 850 });
          for (const tab of ['appearance', 'labels', 'placements', 'variants', 'typography', 'masthead', 'footbuilder', 'brand', 'header', 'home', 'shop', 'tools', 'contact', 'orders']) {
            await page.click(`nav a[href="#${tab}"]`);
            await page.waitForSelector(`[data-tab=${tab}]:visible`);
            await page.evaluate(() =>
              document.querySelectorAll('.j-row').forEach((row) => (row.open = true)),
            );
            assert.ok(
              await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
              `${tab} overflow ${width}`,
            );
          }
        }
      } else if (screen === 'post-new') {
        await page.locator('#jaam-product .j-swatch').first().click();
        await page.locator('#jaam-product .j-row summary').first().click();
        await page.click('#jaam-product .wp-color-result');
        await page.waitForSelector('#jaam-product .iris-picker');
        await page.evaluate(() =>
          jQuery('#jaam-product input.wp-color-picker').wpColorPicker('color', '#cc2266'),
        );
        await page.waitForFunction(
          () =>
            JSON.parse(document.querySelector('#jaam-product .jaam-fields > input').value).colors[0].color ===
            '#cc2266',
        );
      } else if (screen === 'page') {
        for (const name of ['contact', 'terms', 'licenses', 'faq']) {
          await page.selectOption('#page_template', `page-templates/template-${name}.php`);
          await page.waitForSelector(`#jaam-${name}`);
          assert.deepEqual(
            await page.evaluate(() =>
              [...new FormData(document.querySelector('form#post')).keys()].filter((key) =>
                key.startsWith('jaam['),
              ),
            ),
            [`jaam[${name}]`],
          );
        }
        await page.click('#jaam-faq [data-field=faq_sections] > button');
        await page.click('#jaam-faq [data-field=questions] > button');
        await page.fill('#jaam-faq textarea', 'پاسخ نمونه');
        await page.selectOption('#page_template', 'default');
        await page.selectOption('#page_template', 'page-templates/template-faq.php');
        assert.equal(await page.locator('#jaam-faq textarea').inputValue(), 'پاسخ نمونه');
      } else if (screen === 'post') {
        await page.fill('#jaam-article [data-field=reading_time] input', '۱۲');
        assert.equal(
          await page.evaluate(
            () =>
              JSON.parse(new FormData(document.querySelector('form#post')).get('jaam[article]')).reading_time,
          ),
          '12',
        );
      } else {
        await page.fill('#addtag [data-field=orb_order] input', '۲٣');
        assert.equal(
          await page.evaluate(
            () => JSON.parse(new FormData(document.querySelector('#addtag')).get('jaam[category]')).orb_order,
          ),
          '23',
        );
      }
      assert.deepEqual(errors, []);
      console.log(`WP core: ${screen} OK`);
    }
  } finally {
    await browser.close();
  }
})().catch((e) => {
  console.error(e);
  process.exitCode = 1;
});
