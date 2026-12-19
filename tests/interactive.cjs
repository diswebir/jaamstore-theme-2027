// Browser checks on disposable full-catalog snapshots; serve only local theme assets.
const { chromium } = require('playwright-core');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const [dir, fixture] = process.argv.slice(2);
const content = fs.readFileSync(fixture + '.journal', 'utf8').match(/<main\b[\s\S]*?<\/main>/g);
assert.equal(content.length, 3);
const root = path.resolve('wp-content/themes/jaamstore/assets');
(async () => {
  const browser = await chromium.launch({
    executablePath: process.env.CHROMIUM_PATH,
    args: ['--disable-gpu'],
  });
  try {
    const p = await browser.newPage({ viewport: { width: 1440, height: 900 }, serviceWorkers: 'block' });
    p.setDefaultTimeout(4500);
    const errors = [];
    p.on('pageerror', (err) => errors.push(err.message));
    let html,
      products = [];
    const state = { favorites: [], compare: [], cart: [] };
    const origin = new URL(
      fs.readFileSync(path.join(dir, 'home.html'), 'utf8').match(/data-api="(https?:[^" ]+)/)[1],
    ).origin;
    await p.route('**/*', (route) => {
      const req = route.request(),
        url = new URL(req.url());
      if (url.origin !== origin) return route.abort();
      if (req.isNavigationRequest() && req.frame() === p.mainFrame())
        return route.fulfill({ contentType: 'text/html', body: html });
      const resource = url.pathname.split('/themes/jaamstore/assets/')[1];
      if (
        resource &&
        /^[a-zA-Z0-9_./-]+$/.test(resource) &&
        !resource.includes('..') &&
        fs.existsSync(path.join(root, resource))
      )
        return route.fulfill({ path: path.join(root, resource) });
      const rest = url.searchParams.get('rest_route') || url.pathname;
      if (rest.endsWith('/state')) {
        const body = req.postDataJSON() || {};
        for (const key of ['favorites', 'compare'])
          if (body[key]) state[key] = products.filter((item) => body[key].includes(item.id));
        return route.fulfill({ json: state });
      }
      if (rest.endsWith('/catalog'))
        return route.fulfill({ json: { products, total: products.length, pages: 1 } });
      return route.abort();
    });
    async function open(name, main) {
      html = fs
        .readFileSync(path.join(dir, name + '.html'), 'utf8')
        .replace(
          /<script\b(?![^>]*src="[^" ]*\/themes\/jaamstore\/assets\/js\/)[^>]*>[\s\S]*?<\/script>/gi,
          '',
        );
      if (main) html = html.replace(/<main\b[\s\S]*?<\/main>/, () => main);
      await p.goto(`${origin}/audit/${name}`, { waitUntil: 'load' });
      await p.waitForFunction(() => !!window.jaam);
      assert.deepEqual(errors, []);
    }
    const auditState = async (state) => {
      if (!process.env.JAAM_AXE) return;
      if (!(await p.evaluate(() => !!window.axe))) await p.evaluate(require('axe-core').source);
      const issues = await p.evaluate(async () => {
        const report = await window.axe.run({
          runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] },
        });
        return report.violations.map((rule) => [rule.id, rule.nodes.map((n) => n.target.join(' '))]);
      });
      if (issues.length) errors.push({ state, issues });
    };
    const visible = (selector) => p.locator(selector).first().waitFor({ state: 'visible' });
    const click = (selector) => p.locator(selector).first().click();
    const esc = () => p.keyboard.press('Escape');
    await open('cart');
    await visible('[data-empty-cart] .empty-state a[href]');
    await auditState('empty cart');
    await open('wishlist');
    await visible('[data-no-favorites] .empty-state a[href]');
    await auditState('empty wishlist');
    await open('shop');
    products = await p.locator('.product-card [data-list=compare]').evaluateAll((nodes) =>
      nodes.map((n, i) => ({
        ...JSON.parse(n.dataset.item),
        price: i + 1,
        mode: 'buy',
        specs: { تست: { مشترک: 'بله', مقدار: String(i) } },
      })),
    );
    assert.ok(products.length >= 4);
    await open('home');
    const icons = JSON.parse(fs.readFileSync(fixture + '.choices', 'utf8')).icons;
    const count = await p.evaluate(async (icons) => {
      for (const weight of [400, 500, 600, 700, 800, 900])
        for (const text of ['جم', 'Store']) {
          const faces = await document.fonts.load(`${weight} 16px Vazirmatn`, text);
          if (!faces.length || faces.some((face) => face.status !== 'loaded'))
            throw Error(`Font ${weight} ${text}`);
        }
      const parser = new DOMParser();
      for (const [name, item] of Object.entries(icons)) {
        const doc = parser.parseFromString(item.svg, 'image/svg+xml');
        if (
          doc.querySelector('parsererror,script') ||
          !doc.querySelector('svg[viewBox][aria-hidden=true] > *')
        )
          throw Error(name);
      }
      return Object.keys(icons).length;
    }, icons);
    assert.ok(count > 0);
    console.log('Browser: local Persian/Latin font weights and ' + count + ' SVG icons OK');
    await p.keyboard.press('/');
    await visible('.search-panel');
    await p.fill('.header-search input', 'آزمون');
    await visible('.results .search-all');
    await auditState('search');
    await esc();
    await click('.category-trigger');
    await visible('.mega-content:not([hidden])');
    await auditState('mega');
    await p.keyboard.press('ArrowDown');
    assert.ok(await p.evaluate(() => !!document.activeElement.closest('.mega-rail')));
    await esc();
    assert.ok(await p.locator('.mega-container').isHidden());
    const firstSlide = await p.locator('[data-slide]:not([hidden])').innerText();
    await p.locator('.main-banner').press('ArrowRight');
    assert.equal(await p.locator('[data-slide]:not([hidden])').count(), 1);
    assert.notEqual(await p.locator('[data-slide]:not([hidden])').innerText(), firstSlide);
    await p.setViewportSize({ width: 375, height: 850 });
    await click('.mobile-menu-button');
    await visible('#phone-menu[open]');
    await click('.drawer-group button');
    await visible('.drawer-child:not([hidden])');
    await auditState('drawer');
    await esc();
    await visible('.mobile-bottom');
    console.log('Browser: live search, mega, hero, mobile drawer and bottom bar OK');
    await open('shop');
    await click('.filter-toggle');
    await visible('#filters[open] .filter-form');
    await auditState('filters');
    await esc();
    await p.setViewportSize({ width: 1440, height: 900 });
    await visible('.filter-side .filter-form');
    await open('product');
    await click('.detail-zoom');
    await visible('#image-viewer[open]');
    await auditState('gallery');
    await esc();
    await click('#specs .segmented-tabs button:last-child');
    await visible('#specs [data-pane]:not([hidden])');
    await open('daily-price');
    await visible('.daily-line a');
    await click('.daily-line [data-list=compare]');
    await p.waitForFunction(() => window.jaam.data.compare.length === 1);
    await open('compare');
    await visible('.compare-product');
    for (let i = 1; i < 4; i++) {
      await click('.comparison-controls .button');
      await visible('#picker[open] .picker-items button:enabled');
      if (i === 1) await auditState('picker');
      await click('.picker-items button:enabled');
      await p.waitForFunction((n) => document.querySelectorAll('.compare-product').length === n, i + 1);
    }
    const shared = p.locator('.comparison-key').filter({ hasText: 'مشترک' });
    assert.equal(await shared.count(), 1);
    await click('.comparison-controls label');
    assert.equal(await shared.count(), 0);
    for (const width of [375, 900, 1440]) {
      await p.setViewportSize({ width, height: 850 });
      await auditState(`compare-${width}`);
      assert.ok(
        await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
        `comparison overflow ${width}`,
      );
    }
    await open('article', content[1]);
    await click('.toc a');
    assert.equal(new URL(p.url()).hash, '#anchor');
    await p.setViewportSize({ width: 375, height: 850 });
    await click('.toc-mobile summary');
    await visible('.toc-mobile a');
    await auditState('TOC');
    await click('.toc-mobile a');
    await click('[data-delta="1"]');
    await p.reload();
    await p.waitForFunction(() => document.querySelector('.article-body').style.fontSize === '18px');
    // Exercise classic editor markup without contacting any video provider.
    await p.locator('.article-body').evaluate((body) => {
      body.insertAdjacentHTML(
        'beforeend',
        `
        <figure class="wp-caption aligncenter" style="width:1500px"><img width="1500" alt="آزمون"><figcaption>تصویر</figcaption></figure>
        <ul><li>ویژگی‌ها</li></ul><ol><li>مراحل</li></ol>
        <video controls width="1280" height="720"></video>
        <iframe title="ویدیو" width="1280" height="720" src="about:blank"></iframe>`,
      );
    });
    for (const width of [1440, 900, 375]) {
      await p.setViewportSize({ width, height: 850 });
      const media = await p.locator('.article-body').evaluate((body) => {
        const children = [...body.querySelectorAll('video,iframe,figure.wp-caption,table')];
        return {
          fit: children.every((el) => el.offsetWidth <= body.clientWidth + 1),
          ratios: children
            .filter((el) => el.matches('video,iframe'))
            .map((el) => el.offsetWidth / el.offsetHeight),
          markers: ['ul', 'ol'].map((tag) => getComputedStyle(body.querySelector(tag)).listStyleType),
        };
      });
      assert.ok(media.fit, `classic article overflow at ${width}`);
      assert.equal(media.ratios.length, 2);
      assert.ok(media.ratios.every((value) => Math.abs(value - 16 / 9) < 0.02));
      assert.deepEqual(media.markers, ['disc', 'decimal']);
    }
    console.log('Browser: classic captions, lists, table, HTML5 and iframe sizing OK');
    await open('faq', content[2]);
    await p.fill('[data-faq] input', 'پیشتاز');
    assert.equal(await p.locator('[data-faq] details:visible').count(), 1);
    await click('[data-faq] summary');
    await visible('[data-faq] details[open] p');
    await auditState('FAQ');
    await open('compare');
    await click('.comparison-controls button:last-child');
    await visible('.compare-start');
    await visible('.product-rail .product-card');
    await p.setViewportSize({ width: 1100, height: 900 });

    await visible('.rail-arrows button');
    {
      await click('.rail-arrows button:last-child');
      await p.waitForFunction(() => Math.abs(document.querySelector('.product-rail').scrollLeft) > 1);
    }
    assert.deepEqual(errors, []);
    console.log(
      'Browser: filter relocation, gallery, tabs, daily list, four-column compare and reading preference OK',
    );
    if (process.env.WP_CORE_DIR) {
      html = fs.readFileSync(fixture + '.admin', 'utf8') + fs.readFileSync(fixture + '.boxes', 'utf8');
      await p.goto(origin + '/audit/admin');
      await p.addStyleTag({ path: path.join(root, 'css/admin-panel.css') });
      for (const file of ['jquery', 'ui/core', 'ui/mouse', 'ui/sortable'])
        await p.addScriptTag({
          path: path.join(process.env.WP_CORE_DIR, 'wp-includes/js/jquery', file + '.js'),
        });
      await p.evaluate(
        (choices) => {
          window.wp = { i18n: { __: (s) => s } };
          window.JaamAdmin = { ...choices, groups: [] };
          window.ajaxurl = '/ajax';
          window.jQuery.fn.wpColorPicker = function () {
            return this;
          };
        },
        JSON.parse(fs.readFileSync(fixture + '.choices', 'utf8')),
      );
      await p.addScriptTag({ path: path.join(root, 'js/admin-panel.js') });
      for (const id of ['brand', 'contact', 'header', 'shop', 'orders', 'tools', 'appearance', 'labels', 'placements', 'variants', 'typography', 'masthead', 'footbuilder', 'home']) {
        await click(`nav a[href="#${id}"]`);
        await visible(`[data-tab="${id}"]`);
      }
      const grips = p.locator('[data-tab=home] .jaam-fields > div > details > summary > .j-grip');
      const sequence = () =>
        p.locator('[data-tab=home] .jaam-fields > input').evaluate((el) => Object.keys(JSON.parse(el.value)));
      const before = await sequence();
      const firstMove = p
        .locator('[data-tab=home] .jaam-fields > div > details > summary > [data-move=down]')
        .first();
      await firstMove.press('Enter');
      assert.deepEqual(await sequence(), [before[1], before[0], ...before.slice(2)]);
      await firstMove.click();
      assert.deepEqual(await sequence(), before);
      const a = await grips.first().boundingBox(),
        b = await grips.nth(2).boundingBox();
      await p.mouse.move(a.x + 10, a.y + 10);
      await p.mouse.down();
      await p.mouse.move(b.x + 10, b.y + 10, { steps: 18 });
      await p.mouse.up();
      assert.notDeepEqual(await sequence(), before);
      await click('nav a[href="#brand"]');
      await p.locator('[data-tab=brand] button').filter({ hasText: 'گالری استودیویی' }).first().click();
      assert.equal(await p.locator('dialog[open] .j-choice').count(), 33);
      await click('dialog .j-choice');
      assert.match(await p.locator('[data-tab=brand] .jaam-fields > input').inputValue(), /store\//);
      assert.deepEqual(errors, []);
      await click('nav a[href="#shop"]');
      const size = p.locator('[data-field=page_size] input');
      for (const bad of ['0', '501', '1.5', '']) {
        await size.fill(bad);
        await click('[data-tab=shop] [data-tool=save]');
        assert.ok(await size.evaluate((el) => el.matches(':invalid:focus')));
      }
      await size.fill('۲٤');
      assert.equal(await size.inputValue(), '24');
      assert.equal(await p.locator('nav a[href="#shop"][data-unsaved]').count(), 0);
      await click('nav a[href="#header"]');
      const navRow = p.locator('[data-field=desktop] details').first();
      await navRow.locator('summary').click();
      const readLink = () =>
        p.locator('[data-tab=header] .jaam-fields > input').evaluate((el) => JSON.parse(el.value).desktop[0]);
      await navRow.locator('[data-field=url] input').fill('/custom');
      assert.equal((await readLink()).route, '');
      await navRow.locator('[data-field=route] select').selectOption('shop');
      assert.equal((await readLink()).url, '');
      await p.evaluate(() => {
        window.fetch = async (_, { body }) =>
          Response.json({ success: true, data: { [body.get('id')]: 'انتخاب' } });
      });
      await navRow.locator('[data-field=page] input').fill('#۴۲');
      await navRow.locator('.j-results button').click();
      assert.equal((await readLink()).page, 42);
      assert.equal((await readLink()).route, '');
      await navRow.locator('[data-field=url] input').fill('/new');
      assert.equal((await readLink()).page, 0);
      assert.equal(await navRow.locator('.j-selected button').count(), 0);
      await click('nav a[href="#home"]');
      await grips.first().click();
      await p.evaluate(() => {
        window.fetch = async (_, { body }) => {
          const tab = body.get('tab');
          const settings = { [tab]: JSON.parse(body.get('json')) };
          return Response.json({ success: true, data: { revision: 'saved', settings } });
        };
      });
      await click('[data-tab=home] [data-tool=save]');
      await p.waitForFunction(() => JaamAdmin.revision === 'saved');
      assert.equal(await p.locator('nav a[href="#home"][data-unsaved]').count(), 0);
      assert.equal(await p.locator('nav a[href="#header"][data-unsaved]').count(), 1);
      assert.ok(await grips.first().evaluate((el) => el.closest('details').open));
      const values = (key) =>
        p.locator(`#jaam-${key} .jaam-fields > input`).evaluate((el) => JSON.parse(el.value));
      const choose = (key) => p.selectOption('#page_template', `page-templates/template-${key}.php`);
      await click('#jaam-product .j-swatch');
      await p.selectOption('#jaam-product [data-field=price_mode] select', 'inquiry');
      assert.equal((await values('product')).price_mode, 'inquiry');
      assert.equal((await values('product')).colors[0].color, '#242630');
      await click('#jaam-category [data-field=show_orb] input');
      await p.fill('#jaam-category [data-field=orb_order] input', '8');
      assert.ok((await values('category')).show_orb);
      assert.equal(Number((await values('category')).orb_order), 8);
      await click('#jaam-article [data-field=enable_toc] input');
      assert.equal((await values('article')).enable_toc, false);
      for (const key of ['terms', 'contact', 'faq', 'licenses']) {
        await choose(key);
        await visible('#jaam-' + key);
        for (const other of ['terms', 'contact', 'faq', 'licenses']) {
          assert.equal(await p.locator('#jaam-' + other).isVisible(), key === other);
        }
      }
      await click('#jaam-licenses .j-icon button');
      await click('dialog .j-choice');
      const icon = (await values('licenses')).license_icon;
      assert.ok(icon);
      await choose('terms');
      await choose('licenses');
      assert.equal((await values('licenses')).license_icon, icon);
      assert.deepEqual(errors, []);
      console.log('Browser: product, category, article and service metaboxes OK');
      console.log('Browser: fourteen admin tabs, WP jQuery UI drag and gallery selection OK');
    }
  } finally {
    await browser.close();
  }
})().catch((err) => {
  console.error(err);
  process.exitCode = 1;
});
