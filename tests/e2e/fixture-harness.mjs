// Fixture harness for phase-1 G1 browser specs (JS-P1-T17/T24/T36/T37/T38/T40/T42).
//
// The T40 component fixture (tests/fixtures/ui-primitives.php) is test-only and
// is never routed in production, so these specs render it exactly the way the
// unit suite does (wp-stubs + fixture include) and serve the real theme CSS/JS
// files from disk through Playwright route interception. No markup, style or
// script is copied into the specs: every byte under test is the shipped file.
//
// Live-WP mode: set JAAM_E2E_BASE_URL=http://127.0.0.1:8080 (the portable test
// WordPress) and the boundary-bridge spec runs against the real routes
// instead of the harness page. Fixture specs always use the harness, because
// the fixture must not become a production route to be testable.
//
// PHP binary: JAAM_PHP, else the portable test-WP PHP, else `php` on PATH.
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const repoRoot = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const themeRoot = join(repoRoot, 'wp-content', 'themes', 'jaamstore');
export const BASE_URL = process.env.JAAM_E2E_BASE_URL || '';
export const HARNESS_ORIGIN = 'http://jaam-e2e.test';

// Delivered bundles, not modular CSS (audit r2 QA): axe/keyboard/boundary
// must run on the exact bytes Enqueue delivers. Variant follows font
// presence exactly like Enqueue::bundlePath().
const FONT_PRESENT = existsSync(join(themeRoot, 'assets/fonts/vazirmatn/vazirmatn-variable.woff2'));
const bundleFor = (route) => `bundles/bundle-${route}${FONT_PRESENT ? '' : '-nofont'}.css`;
export const ROUTE_CSS = {
  '/': bundleFor('home'),
  '/shop/': bundleFor('shop'),
  '/blog/': bundleFor('content'),
  '/compare/': bundleFor('compare'),
  '/cart/': bundleFor('orders'),
  '/checkout/': bundleFor('orders'),
};

function phpBinary() {
  if (process.env.JAAM_PHP) return process.env.JAAM_PHP;
  const portable = join(repoRoot, '..', 'wordpress-test', 'runtime', 'php', 'php');
  return existsSync(portable) ? portable : 'php';
}

let fixtureHtmlCache = null;
export function fixtureHtml() {
  if (fixtureHtmlCache) return fixtureHtmlCache;
  const code = [
    `require ${JSON.stringify(join(repoRoot, 'tests', 'php', 'wp-stubs.php'))};`,
    `require ${JSON.stringify(join(themeRoot, 'inc', 'UI', 'Icons.php'))};`,
    `include ${JSON.stringify(join(repoRoot, 'tests', 'fixtures', 'ui-primitives.php'))};`,
  ].join(' ');
  fixtureHtmlCache = execFileSync(phpBinary(), ['-r', code], { encoding: 'utf8' });
  return fixtureHtmlCache;
}

// Synthetic bottom bars (JS-P1-T42 fixture contract): main.js picks bars up by
// data-jaam-bar; phases 4-6 render the real ones. Heights are fixture-only.
const BARS_HTML = `
<nav data-jaam-bar="nav" aria-label="ناوبری پایینی نمونه" style="position:fixed;inset-inline:0;bottom:0;height:56px;background:var(--surface,#fff)"><a href="#fixture-end" style="display:inline-flex;align-items:center;min-height:44px;min-width:44px">خانه</a></nav>
<div data-jaam-bar="sticky-buy" style="position:fixed;inset-inline:0;bottom:56px;height:64px;background:var(--surface,#fff)"><button type="button" class="button">افزودن به سبد</button></div>
<div data-jaam-bar="tray" style="position:fixed;inset-inline:0;bottom:120px;height:48px;background:var(--surface,#fff)"><button type="button" class="button" data-tray-toggle aria-expanded="false">تری مقایسه</button></div>
<p id="fixture-end"><a href="#fixture-end" style="display:inline-flex;align-items:center;min-height:44px">پیوند انتهای صفحه</a></p>`;

// The sub-44px selectors audits r3/r4 UX §1 found outside the unit
// 44px list, as real markup so the boundary bridge measures them in a
// browser (agent A owns the CSS fix + unit list; this fixture is the
// browser backstop). Each carries data-target44="<selector>"; the
// dedicated boundary test renders it under the bundle that owns its
// module (shop/content/navigation-in-base), because a selector whose
// module is not in the route bundle is unstyled there by design.
// Accessible names are real so the axe fixture stays honest with them.
const TARGET44_HTML = `
<section aria-label="هدف‌های لمسی مرزی">
  <div class="filter-top"><button type="button" data-target44=".filter-top button">پاک‌کردن فیلترها</button></div>
  <button type="button" class="filter-toggle" data-target44=".filter-toggle">فیلترها</button>
  <form class="picker-form"><label for="picker-fixture">انتخاب محصول</label>
    <select id="picker-fixture" data-target44=".picker-form select"><option>آیفون</option></select></form>
  <div class="amount-inputs"><label data-target44=".amount-inputs label">از قیمت
    <input type="text" inputmode="numeric" aria-label="حداقل قیمت"></label></div>
  <nav class="service-navigation" aria-label="ناوبری خدمات">
    <a href="#fixture-end" data-target44=".service-navigation a">خدمات پس از فروش</a></nav>
  <aside class="read-sidebar"><nav aria-label="فهرست مقاله">
    <a href="#fixture-end" data-target44=".read-sidebar nav a">بخش نخست مقاله</a></nav></aside>
  <h2 class="mega-heading"><a href="#fixture-end" data-target44=".mega-heading > a">دسته‌بندی موبایل</a></h2>
  <button type="button" class="tray-remove" data-target44=".tray-remove">حذف همه</button>
  <article class="product-card"><button type="button" class="add-button" aria-label="افزودن به سبد" data-target44=".product-card .add-button">+</button></article>
</section>`;

export function harnessPage(routeCss = ROUTE_CSS['/']) {
  const cssLinks = `<link rel="stylesheet" href="/assets/css/${routeCss}">`;
  return `<!doctype html>
<html lang="fa" dir="rtl">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>فیکسچر اجزای پایه جم استور</title>
${cssLinks}
</head>
<body>
<a class="skip-link" href="#main">پرش به محتوای اصلی</a>
${fixtureHtml()}
${TARGET44_HTML}
${BARS_HTML}
<script type="module" src="/assets/js/main.js"></script>
</body>
</html>`;
}

// Real phase-1 page templates (index.php / woo-classic.php) rendered
// through wp-stubs + harness-only WP function stubs, so axe runs on the
// shipped template markup, not only the component fixture (audit r3
// UX §5). wp_head/wp_footer emit exactly what Enqueue delivers: the
// route bundle stylesheet and the main.js module entry. woo-classic
// runs the real WooCompat class; with no WooCommerce class present it
// takes its honest degrade empty-state branch.
const templateHtmlCache = new Map();
export function templateHtml(template, routeCss) {
  const key = `${template}:${routeCss}`;
  if (templateHtmlCache.has(key)) return templateHtmlCache.get(key);
  const stubs = [
    `function language_attributes() { echo 'lang="fa" dir="rtl"'; }`,
    `function bloginfo($k) { echo 'UTF-8'; }`,
    // ThemeSetup declares title-tag, so real wp_head() emits <title>;
    // the stub must too or axe document-title fails on the harness,
    // not the theme (closure G, first real Chromium run).
    `function wp_head() { echo '<title>جم استور</title><link rel="stylesheet" href="/assets/css/${routeCss}">'; }`,
    `function wp_footer() { echo '<script type="module" src="/assets/js/main.js"></' . 'script>'; }`,
    `function body_class() { echo 'class="jaam-template-fixture"'; }`,
    `function wp_body_open() {}`,
    `function esc_html_e($t, $d = 'default') { echo htmlspecialchars($t, ENT_QUOTES, 'UTF-8'); }`,
    // Phase-4 shell (integration E): templates call get_header()/
    // get_footer(); the harness renders the REAL header.php/footer.php
    // (megamenu DTO absent in harness = empty sections, panel absent =
    // canonical fallbacks) so axe covers the shipped shell markup.
    `function esc_attr_e($t, $d = 'default') { echo htmlspecialchars($t, ENT_QUOTES, 'UTF-8'); }`,
    `function esc_html__($t, $d = 'default') { return htmlspecialchars($t, ENT_QUOTES, 'UTF-8'); }`,
    `function rest_url($p = '') { return '/wp-json/' . ltrim($p, '/'); }`,
    `function sanitize_text_field($t) { return trim((string) $t); }`,
    `function wp_unslash($v) { return $v; }`,
    `define('ABSPATH', '/');`,
    `require ${JSON.stringify(join(themeRoot, 'inc', 'UI', 'Icons.php'))};`,
    `require ${JSON.stringify(join(themeRoot, 'inc', 'Navigation', 'ShellNav.php'))};`,
    `function get_header() { include ${JSON.stringify(join(themeRoot, 'header.php'))}; }`,
    `function get_footer() { include ${JSON.stringify(join(themeRoot, 'footer.php'))}; }`,
    `function home_url($p = '/') { return $p; }`,
    `$GLOBALS['jaam_posts'] = 1;`,
    `function have_posts() { return $GLOBALS['jaam_posts'] > 0; }`,
    `function the_post() { $GLOBALS['jaam_posts']--; }`,
    `function post_class() { echo 'class="post"'; }`,
    `function the_permalink() { echo '/sample/'; }`,
    `function the_title() { echo 'نوشته نمونه'; }`,
    `function the_content() { echo '<p>متن نمونه نوشته برای سنجش دسترس‌پذیری قالب.</p>'; }`,
    `function the_posts_pagination() {}`,
    `function is_cart() { return true; }`,
    `function is_checkout() { return false; }`,
    `function is_singular() { return false; }`,
    `function is_archive() { return false; }`,
    `function is_search() { return false; }`,
    `function get_bloginfo($k) { return 'جم استور'; }`,
    `function get_search_query() { return ''; }`,
    `function get_the_archive_title() { return 'آرشیو نوشته‌ها'; }`,
    `function the_excerpt() { echo '<p>گزیده نمونه نوشته.</p>'; }`,
    ...['is_404', 'is_home', 'is_front_page', 'is_page', 'is_category',
      'is_tag', 'is_author', 'is_date', 'is_product', 'is_shop']
      .map((fn) => `function ${fn}() { return false; }`),
    // Phase-5 template stubs (integration E): archive/single
    // templates call these; degrade paths render (no core/Woo).
    `function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }`,
    `function get_query_var($k) { return 0; }`,
    `function is_product_category() { return false; }`,
    `function is_product_tag() { return false; }`,
    `function get_queried_object() { return null; }`,
    `function get_term_by() { return false; }`,
    `function get_term() { return null; }`,
    `function get_term_link() { return '/shop/'; }`,
    `function get_terms() { return []; }`,
    `function get_ancestors() { return []; }`,
    `function get_children() { return []; }`,
    `function wc_get_cart_url() { return '/cart/'; }`,
    `function wp_json_encode($d, $o = 0) { return json_encode($d, $o); }`,
    `function wp_kses_post($t) { return $t; }`,
    `function wp_strip_all_tags($t) { return strip_tags($t); }`,
    `function wp_create_nonce($a) { return 'nonce'; }`,
    `function get_permalink($id = 0) { return '/product/sample/'; }`,
    `function get_posts() { return []; }`,
    `function get_comments() { return 0; }`,
    `function current_user_can() { return false; }`,
    `function comments_open() { return false; }`,
    `function get_the_ID() { return 1; }`,
    `function wc_get_product() { return null; }`,
    `function wp_get_attachment_image_src() { return false; }`,
    `function wp_get_post_terms() { return []; }`,
    `function add_filter() {} function add_action() {}`,
    `function remove_action($h) { $GLOBALS['jaam_removed_hooks'][$h] = true; } function remove_filter() {}`,
    // WooCommerce classic-loop stubs (audit r4 UX §5: axe must cover
    // the shop archive + single-product shells, not only index/
    // woo-classic). Markup mirrors the classic loop shape: breadcrumb
    // nav, product list with a card, single product with h1 + buy.
    // Default Woo hooked callbacks the shells rely on (fix round 4:
    // templates fire standard hooks; WooCompat removes only the
    // duplicate main#main wrapper, breadcrumb/title/sidebar remain).
    `function do_action($hook) {
       if (!empty($GLOBALS['jaam_removed_hooks'][$hook])) return;
       if ($hook === 'woocommerce_before_main_content') woocommerce_breadcrumb();
       elseif ($hook === 'woocommerce_shop_loop_header') {
         echo '<h1>'; woocommerce_page_title(); echo '</h1>';
         woocommerce_product_archive_description();
       } elseif ($hook === 'woocommerce_before_shop_loop') {
         echo '<p>نمایش ۱ محصول</p><form><label for="orderby-fixture">مرتب‌سازی</label>'
           . '<select id="orderby-fixture"><option>پیش‌فرض</option></select></form>';
       } elseif ($hook === 'woocommerce_after_shop_loop') {
         echo '<nav aria-label="صفحه‌بندی محصولات"><a href="/shop/page/2/">صفحه بعد</a></nav>';
       } elseif ($hook === 'woocommerce_sidebar') {
         echo '<aside aria-label="ناحیه ابزارک فروشگاه"><h2>ابزارک‌ها</h2></aside>';
       }
     }`,
    `function woocommerce_breadcrumb() { echo '<nav aria-label="مسیر صفحه"><a href="/">خانه</a> / فروشگاه</nav>'; }`,
    `function wc_print_notices() {}`,
    `function woocommerce_page_title() { echo 'فروشگاه'; }`,
    `function woocommerce_taxonomy_archive_description() {}`,
    `function woocommerce_product_archive_description() { echo '<p>توضیحات فروشگاه نمونه.</p>'; }`,
    `function woocommerce_product_loop() { return true; }`,
    `function woocommerce_product_loop_start() { echo '<ul class="products">'; }`,
    `function woocommerce_product_loop_end() { echo '</ul>'; }`,
    `function wc_get_loop_prop($k) { return 1; }`,
    `function wc_get_template_part($slug, $name = null) {
       if ($name === 'single-product') {
         echo '<article class="product"><h1>محصول نمونه</h1>'
           . '<p class="price">۱۰۰٬۰۰۰ تومان</p>'
           . '<button type="button" class="button">افزودن به سبد خرید</button></article>';
       } else {
         echo '<li class="product"><h2><a href="/product/sample/">محصول نمونه</a></h2>'
           . '<p class="price">۱۰۰٬۰۰۰ تومان</p>'
           . '<button type="button" class="button">افزودن به سبد</button></li>';
       }
     }`,
  ].join(' ');
  const code = [
    `require ${JSON.stringify(join(repoRoot, 'tests', 'php', 'wp-stubs.php'))};`,
    stubs,
    `require ${JSON.stringify(join(themeRoot, 'inc', 'Setup', 'WooCompat.php'))};`,
    `include ${JSON.stringify(join(themeRoot, template))};`,
  ].join(' ');
  const html = execFileSync(phpBinary(), ['-r', code], { encoding: 'utf8' });
  templateHtmlCache.set(key, html);
  return html;
}

const MIME = { '.css': 'text/css', '.js': 'text/javascript', '.svg': 'image/svg+xml' };

// Serve harness page + real theme assets. Returns after routes are installed.
export async function installHarness(page, routeCss = ROUTE_CSS['/']) {
  await page.route(`${HARNESS_ORIGIN}/**`, async (route) => {
    const { pathname } = new URL(route.request().url());
    if (pathname === '/' || pathname === '/fixture') {
      return route.fulfill({ contentType: 'text/html; charset=utf-8', body: harnessPage(routeCss) });
    }
    if (pathname.startsWith('/template-')) {
      const slug = pathname.slice('/template-'.length);
      const template = TEMPLATE_FILES[slug];
      if (!template) return route.fulfill({ status: 404, body: 'unknown template' });
      return route.fulfill({
        contentType: 'text/html; charset=utf-8', body: templateHtml(template, routeCss),
      });
    }
    if (pathname.startsWith('/assets/')) {
      const file = join(themeRoot, pathname);
      if (existsSync(file)) {
        const ext = pathname.slice(pathname.lastIndexOf('.'));
        return route.fulfill({ contentType: MIME[ext] || 'application/octet-stream', body: readFileSync(file) });
      }
    }
    return route.fulfill({ status: 404, body: 'not found' });
  });
}

export async function gotoFixture(page, routeCss = ROUTE_CSS['/']) {
  await installHarness(page, routeCss);
  await page.goto(`${HARNESS_ORIGIN}/fixture`);
  await page.waitForFunction(() => Boolean(window.jaamUi));
}

export const TEMPLATE_FILES = {
  index: 'index.php',
  'woo-classic': 'woo-classic.php',
  'archive-product': 'woocommerce/archive-product.php',
  'single-product': 'woocommerce/single-product.php',
};

export async function gotoTemplate(page, template, routeCss = ROUTE_CSS['/']) {
  await installHarness(page, routeCss);
  const slug = Object.keys(TEMPLATE_FILES)
    .find((k) => TEMPLATE_FILES[k] === template);
  if (!slug) throw new Error(`gotoTemplate: unknown template ${template}`);
  await page.goto(`${HARNESS_ORIGIN}/template-${slug}`);
  await page.waitForFunction(() => Boolean(window.jaamUi));
}
