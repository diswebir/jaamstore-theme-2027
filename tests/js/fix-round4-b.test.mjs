// Fix round 4, agent B (JS/CSS/tooling/CI): coverage-gate timeout,
// check:version gating + derived JS graph + packager stale refusal,
// preload ?ver= byte-identity, JS minifier semantic safety + parse
// gate, 44px/focus/toast UX edges, CSS rebase blind spots, editor
// fallback double-pull, PHP coverage denominator, axe shop/single
// templates + suite-level stale disposition.
import {
  cpSync, existsSync, mkdtempSync, readFileSync, readdirSync,
  rmSync, writeFileSync, mkdirSync,
} from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { afterEach, describe, expect, it, vi } from 'vitest';
import {
  BUNDLE_DIR, CSS_DIR, buildAll, rebaseCssUrls,
} from '../../scripts/build-css-bundles.mjs';
import {
  assertJsParses, measureGraph, minifyJs, minifyJsChecked,
} from '../../scripts/js-minify-measure.mjs';
import {
  REQUIRED_PACKAGE_ENTRIES, collectPackageFiles, packageTheme,
} from '../../scripts/package-theme.mjs';
import {
  PINNED_WOO_TEMPLATE_VERSIONS, checkWooTemplateVersions,
} from '../../scripts/check-woo-template-versions.mjs';
import {
  JS_GRAPH, checkAssetVersion, deriveJsGraph, parseModulePreload,
  parseStaticImports,
} from '../../scripts/sync-asset-version.mjs';
import { createDispositionTracker } from '../e2e/axe-disposition.mjs';
import { ROUTE_CSS, templateHtml } from '../e2e/fixture-harness.mjs';
import { createToast } from '../../wp-content/themes/jaamstore/assets/js/ui/toast.js';
import { TOAST_TIMINGS } from '../../wp-content/themes/jaamstore/assets/js/timings.js';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const theme = join(root, 'wp-content/themes/jaamstore');
const read = (rel) => readFileSync(join(root, rel), 'utf8');
const tmps = [];
const tmp = () => {
  const dir = mkdtempSync(join(tmpdir(), 'jaam-fix4b-'));
  tmps.push(dir);
  return dir;
};
afterEach(() => {
  vi.useRealTimers();
  while (tmps.length) rmSync(tmps.pop(), { recursive: true, force: true });
});

describe('coverage gate timeout + CI wiring (audit r4 QA #1/#2)', () => {
  it('explicit testTimeout with flaky disposition; modal floor ratcheted to 85', () => {
    const config = read('vitest.config.mjs');
    expect(config).toContain('testTimeout: 30000');
    expect(config).toContain('Flaky-timeout disposition');
    expect(config).toContain('4005ms');
    expect(config).toMatch(/modal\.js': \{ lines: 85 \}/);
  });
  it('check:version gated in required job; coverage job = local command', () => {
    const ci = read('.github/workflows/plan-consistency.yml');
    const required = ci.slice(0, ci.indexOf('\n  coverage:'));
    expect(required).toContain('run: npm run check:version');
    const coverage = ci.slice(ci.indexOf('\n  coverage:'));
    expect(coverage).toContain('run: npm run test:coverage:js');
    const pkg = JSON.parse(read('package.json'));
    expect(pkg.scripts['test:coverage:js'])
      .toBe('vitest run --coverage && node scripts/check-coverage.mjs --js coverage/js/coverage-summary.json');
    expect(pkg.scripts['check:version']).toBe('node scripts/sync-asset-version.mjs --check');
    // Integration leftovers: woo @version gate wired the same way.
    expect(required).toContain('run: npm run check:woo-versions');
    expect(pkg.scripts['check:woo-versions'])
      .toBe('node scripts/check-woo-template-versions.mjs');
  });
});

describe('derived JS graph + stale-version refusal (audit r4 architect #8)', () => {
  it('JS_GRAPH equals Enqueue MODULE_PRELOAD + entry + recursive imports', async () => {
    const derived = await deriveJsGraph(theme);
    expect(JS_GRAPH).toEqual(derived);
    const enqueue = readFileSync(join(theme, 'inc/Setup/Enqueue.php'), 'utf8');
    for (const rel of parseModulePreload(enqueue)) expect(derived).toContain(rel);
    expect(derived).toContain('assets/js/main.js');
    const main = readFileSync(join(theme, 'assets/js/main.js'), 'utf8');
    for (const rel of parseStaticImports(main, 'assets/js/main.js')) {
      expect(derived).toContain(rel);
    }
    // No hardcoded five-file list remains in the sync script.
    expect(read('scripts/sync-asset-version.mjs')).not.toContain("'assets/js/ui/bars.js',");
  });
  it('a new import enters the graph and makes the version stale', async () => {
    const dir = tmp();
    const themeRoot = join(dir, 'theme');
    cpSync(theme, themeRoot, { recursive: true });
    writeFileSync(join(themeRoot, 'assets/js/ui/extra.js'), 'export const extra = 1;\n');
    const modalPath = join(themeRoot, 'assets/js/ui/modal.js');
    writeFileSync(modalPath,
      `import { extra } from './extra.js';\nvoid extra;\n${readFileSync(modalPath, 'utf8')}`);
    const graph = await deriveJsGraph(themeRoot);
    expect(graph).toContain('assets/js/ui/extra.js');
    const { current, version } = await checkAssetVersion(themeRoot);
    expect(version).not.toBe(current);
  });
  it('packager refuses a stale version before zipping', async () => {
    const dir = tmp();
    const themeRoot = join(dir, 'theme');
    cpSync(theme, themeRoot, { recursive: true });
    const toastPath = join(themeRoot, 'assets/js/ui/toast.js');
    writeFileSync(toastPath, `${readFileSync(toastPath, 'utf8')}\n// edited, not synced\n`);
    const manifest = JSON.parse(read('plan/00/assets-manifest.json'));
    await expect(packageTheme({
      themeRoot, derivativesRoot: join(dir, 'derivatives'), manifest,
      outPath: join(dir, 'pkg.zip'),
    })).rejects.toThrow(/stale asset version/);
    expect(existsSync(join(dir, 'pkg.zip'))).toBe(false);
  });
  it('real tree version is fresh (check:version green by construction)', async () => {
    const { current, version, graph } = await checkAssetVersion(theme);
    expect(version).toBe(current);
    expect(graph).toEqual(JS_GRAPH);
  });
});

describe('preload entry URL byte-identical to enqueued src (audit r4 QA #3)', () => {
  it('entry preload rawurlencodes + exactly like WordPress src printing', () => {
    const enqueue = readFileSync(join(theme, 'inc/Setup/Enqueue.php'), 'utf8');
    expect(enqueue).toContain("'/assets/js/main.js?ver=' . rawurlencode(self::ASSET_VERSION)");
    const version = enqueue.match(/ASSET_VERSION = '([^']+)'/)[1];
    // WordPress prints the enqueued script src with '+' percent-encoded.
    const srcUrl = `https://example.test/wp-content/themes/jaamstore/assets/js/main.js?ver=${version.replaceAll('+', '%2B')}`;
    const preloadHref = `https://example.test/wp-content/themes/jaamstore/assets/js/main.js?ver=${encodeURIComponent(version)}`;
    expect(preloadHref).toBe(srcUrl);
    expect(preloadHref).toContain('%2B');
    // Import preloads keep raw '+' to match main.js import specifiers.
    const main = readFileSync(join(theme, 'assets/js/main.js'), 'utf8');
    for (const m of main.matchAll(/from '(\.[^']+)\?ver=([^']+)'/g)) {
      expect(m[2]).toBe(version);
    }
  });
});

describe('JS minifier semantic safety (audit r4 architect #2 / SEO #2)', () => {
  const run = (code, ...args) => new Function(...args.map((_, i) => `a${i}`), minifyJs(code));
  it('regex after return keeps inner spaces; division before regex survives', () => {
    const f = new Function('s', minifyJs('return /a  b/.test(s);'));
    expect(f('a  b')).toBe(true);
    expect(f('a b')).toBe(false);
    expect(new Function('a', minifyJs('return a / /re/.source.length;'))(10)).toBe(5);
    expect(new Function('u', minifyJs('return /https?:\\/\\//.test(u);'))('https://x')).toBe(true);
    expect(new Function('t', minifyJs('return typeof /x/ === t;'))('object')).toBe(true);
  });
  it('ASI without semicolons is preserved', () => {
    expect(new Function(minifyJs('let a=1\nlet b=2\nreturn a+b'))()).toBe(3);
    expect(new Function(minifyJs('let a=1\na++\nlet b=a\nreturn b'))()).toBe(2);
    expect(new Function(minifyJs('let a=1, b=1\na\n++b\nreturn [a,b]'))()).toEqual([1, 2]);
    expect(new Function(minifyJs('function f(){\nreturn\n42;\n}\nreturn f();'))()).toBeUndefined();
  });
  it('operator-merging traps keep their separator', () => {
    expect(new Function('a', 'b', minifyJs('return a + +b;'))(1, '2')).toBe(3);
    expect(new Function('a', 'b', minifyJs('return a - -b;'))(1, 2)).toBe(3);
    expect(new Function(minifyJs('let/**/x = 1; return x;'))()).toBe(1);
    expect(new Function(minifyJs('let a=1, b=1; a/**/\n++b; return [a,b];'))()).toEqual([1, 2]);
  });
  it('nested template literal is byte-preserved', () => {
    const code = 'return `x ${`y /*z*/`} w`;';
    expect(minifyJs(code)).toContain('`x ${`y /*z*/`} w`');
    expect(new Function(minifyJs(code))()).toBe('x y /*z*/ w');
    expect(new Function('y', minifyJs('return `x ${y}  z`;'))('!')).toBe('x !  z');
  });
  it('division after value tokens is not read as regex', () => {
    expect(new Function('a', minifyJs('return (a + 2) / 2;'))(6)).toBe(4);
    expect(new Function('a', minifyJs('return a.length / 2;'))('abcd')).toBe(2);
    expect(new Function(minifyJs('return "abcd".length / 2;'))()).toBe(2);
  });
  it('parse gate fails loudly on corrupt output; current graph parses + fits cap', async () => {
    expect(() => assertJsParses('const =;', 'bad.js')).toThrow(/does not parse \(bad\.js\)/);
    expect(() => minifyJsChecked('let a = ;', 'bad2.js')).toThrow(/refusing to ship/);
    for (const rel of JS_GRAPH) {
      const source = readFileSync(join(theme, rel), 'utf8');
      expect(() => minifyJsChecked(source, rel), rel).not.toThrow();
    }
    // Phase 5 E: graph = main + route entries; caps are
    // per-route, never the whole graph vs the tightest cap.
    const { rows } = await measureGraph();
    const byPath = Object.fromEntries(rows.map((r) => [r.path, r.minGzip]));
    // Static first-load main graph; dynamic chunks deferred.
    const mainGraph = ['main', 'timings', 'navigation']
      .reduce((sum, n) => sum + byPath[`assets/js/${n}.js`], 0)
      + ['modal', 'toast', 'bars'].reduce(
        (sum, n) => sum + byPath[`assets/js/ui/${n}.js`], 0);
    const route = (extra) => mainGraph + extra.reduce(
      (sum, n) => sum + byPath[`assets/js/${n}.js`], 0);
    expect(route(['hero-slider', 'product-card', 'sliders']))
      .toBeLessThanOrEqual(20 * 1024); // home
    expect(route(['archive-filters', 'product-card']))
      .toBeLessThanOrEqual(22 * 1024); // archive
    expect(route(['variation-picker', 'gallery', 'sticky-buy',
      'reviews', 'product-card'])).toBeLessThanOrEqual(22 * 1024); // single
    expect(route(['daily-price', 'variation-picker']))
      .toBeLessThanOrEqual(22 * 1024); // daily imports picker statically
    expect(route(['compare', 'compare-picker', 'compare-store',
      'catalog-client'])).toBeLessThanOrEqual(20 * 1024); // compare
    expect(route(['orders'])).toBeLessThanOrEqual(20 * 1024); // orders
  });
  it('packager collect refuses unparseable shipped JS', async () => {
    const dir = tmp();
    const themeRoot = join(dir, 'theme');
    mkdirSync(join(themeRoot, 'assets/js'), { recursive: true });
    writeFileSync(join(themeRoot, '.distignore'), '/assets-src/\n');
    writeFileSync(join(themeRoot, 'assets/js/bad.js'), 'const =;\n');
    const manifest = JSON.parse(read('plan/00/assets-manifest.json'));
    await expect(collectPackageFiles({
      themeRoot, derivativesRoot: join(dir, 'derivatives'), manifest,
    })).rejects.toThrow(/does not parse \(assets\/js\/bad\.js\)/);
  });
});

describe('UX edges: 44px, focus ring, editor fallback (audit r4 UX §1/§4, SEO §5)', () => {
  const css = (m) => readFileSync(join(root, CSS_DIR, `${m}.css`), 'utf8');
  it('.tray-remove and add-button/added/go-detail reach 44px', () => {
    expect(css('navigation')).toMatch(/\.tray-remove \{[^}]*min-height: 44px/);
    // In the accessibility-layer 44px lists (same lists .icon-button
    // uses), so the card allocation slice stays under its cap.
    const globals = css('globals');
    const a11y = globals.slice(globals.indexOf('/* Accessibility'));
    expect(a11y).toMatch(/\.product-card \.add-button,[^}]*min-height: 44px/);
    expect(a11y).toMatch(/\.product-card \.go-detail \{[^}]*min-width: 44px/);
    const targets = read('tests/js/fix-round2-a.test.mjs');
    expect(targets).toContain("['tray-remove'");
    expect(targets).toContain("['product-card add-button'");
  });
  it('three input focus rings are solid --focus, no alpha ring remains', () => {
    for (const m of ['globals', 'shop', 'orders']) {
      expect(css(m), m).not.toContain('box-shadow: 0 0 0 3px var(--c-ffdd2833)');
      expect(css(m), m).toContain('box-shadow: 0 0 0 3px var(--focus)');
    }
  });
  it('editor fallback pulls tokens once (no @import double-pull)', () => {
    expect(css('editor-style').replace(/\/\*[\s\S]*?\*\//g, '')).not.toMatch(/@import/);
    const classic = readFileSync(join(theme, 'inc/Setup/ClassicMode.php'), 'utf8');
    expect(classic).toContain("versioned_editor_style('assets/css/tokens.css')");
    expect(classic).toContain("versioned_editor_style('assets/css/editor-style.css')");
    const { files } = buildAll((m) => css(m));
    const editor = files.get('bundle-editor-nofont.css');
    expect(editor.match(/--focus:/g)).toHaveLength(1);
  });
});

describe('CSS rebase blind spots (audit r4 SEO §2)', () => {
  const rebase = (s) => rebaseCssUrls(s, CSS_DIR, BUNDLE_DIR);
  it('type("image/webp") inside image-set is never rebased', () => {
    expect(rebase('a{background:image-set("../a.webp" type("image/webp") 1x)}'))
      .toBe('a{background:image-set("../../a.webp" type("image/webp") 1x)}');
    expect(rebase("a{background:-webkit-image-set('../a.webp' type('image/webp') 1x, url(../b.webp) 2x)}"))
      .toBe("a{background:-webkit-image-set('../../a.webp' type('image/webp') 1x, url(../../b.webp) 2x)}");
  });
  it('@import no-space and comment-separated forms rebase', () => {
    expect(rebase('@import"../y.css";')).toBe('@import"../../y.css";');
    expect(rebase('@import/*c*/"../x.css";')).toBe('@import/*c*/"../../x.css";');
    expect(rebase('@import/*c*/url("../z.css");')).toBe('@import/*c*/url("../../z.css");');
  });
  it('image() and cross-fade() bare strings rebase', () => {
    expect(rebase('a{background:image("../images/a.webp")}'))
      .toBe('a{background:image("../../images/a.webp")}');
    expect(rebase('a{background:cross-fade("../a.webp" 50%, url(../b.webp) 50%)}'))
      .toBe('a{background:cross-fade("../../a.webp" 50%, url(../../b.webp) 50%)}');
    expect(rebase('a{background:image(url(../a.webp))}'))
      .toBe('a{background:image(url(../../a.webp))}');
  });
});

describe('PHP coverage denominator 257/292 (phase-6 fix round 2 recount: +1 denominator seam Orders/OrderMeta, IdempotencyStore Api->Session count unchanged; was 256/291 at phase-6 fix round 1 recount: +2 denominator seams Api/OrderRoutes + Setup/ClientConfig; was 254/289 at phase-6 integration recount: +36 denominator files A/B/C/E +19 shells compare/wishlist/tracing + 16 woo overrides; was 218/234 at phase-5 fix3 recount: +1 ADR-027 seam PriceGuardGroupedState; was 217/233 at phase-5 fix1 recount: +4 ADR-027 seams InquiryWall/DailyPriceCache/ReviewPolicy/HomepageBrandTiles; was 213/229 at phase-5 integration E recount: +23 denominator files A-D +3 shells front-page/categories/daily-price; was 190/203 at phase-4 fix round 1 recount: +1 PriceGuardHookManifest seam; was 189/202 at phase-4 integration recount: +10 denominator files — MegaMenuResolver/MegaMenuCache/ShellNav/PageUrl + 6 navigation template-parts — and +2 shells header.php/footer.php; was 179/190 at phase-3 fix round 4: +1 guard seam PriceGuardClassicArchive; was 178/189 at phase-3 fix round 2 integration recount: +17 denominator files from builders C/D typed+landing+self-heal and the 7 guard seams; was 161/172 at phase-3 fix round 1 integration recount: +13 denominator files from builders A/B/D + Api/RestBootstrap, +4 service page-template shells; was 148/155 at phase-3 integration E; GW21 phase-3-entry recount: A RestDispatchGuard split added TypeClearSync/PostSavePriceReview/GroupedChildSync/ParentPriceSync/ProductTypeSlug.php; was 85/92 at GW8: B Panel split added PanelOnboarding.php + PanelSearch.php; was 83/90 at phase-2 fix round 10 integration E: A added Pricing/RestDispatchGuard.php; was 82/89 at fix round 9, 81/88 at fix round 7, 80/87 at fix round 6, 76/83 at fix round 5, 75/82 at fix round 1, 61/68 at integration, 20/27 at phase-1 close)', () => {
  it('every production PHP file is in denominator or a named shell', () => {
    const walk = (dir, base = dir, out = []) => {
      for (const e of readdirSync(dir, { withFileTypes: true })) {
        const abs = join(dir, e.name);
        if (e.isDirectory()) walk(abs, base, out);
        else if (e.name.endsWith('.php')) out.push(abs.slice(base.length + 1));
      }
      return out;
    };
    const all = walk(join(root, 'wp-content')).sort();
    const denominator = all.filter((rel) =>
      rel.startsWith('plugins/jaamstore-core/src/')
      || rel.startsWith('themes/jaamstore/inc/')
      || rel.startsWith('themes/jaamstore/template-parts/'));
    const shells = [
      'plugins/jaamstore-core/jaamstore-core.php',
      'themes/jaamstore/functions.php',
      'themes/jaamstore/index.php',
      'themes/jaamstore/woo-classic.php',
      'themes/jaamstore/woocommerce/archive-product.php',
      'themes/jaamstore/woocommerce/single-product.php',
      'themes/jaamstore/sidebar-shop.php',
      // Service page templates (T47, phase-3 fix round 1):
      // routing shells like index.php, live/e2e covered.
      'themes/jaamstore/page-templates/template-faq.php',
      'themes/jaamstore/page-templates/template-terms.php',
      'themes/jaamstore/page-templates/template-licenses.php',
      'themes/jaamstore/page-templates/template-contact.php',
      // Phase-4 shell (integration E): header/footer fragments,
      // live-probe + wiring-contract covered like index.php.
      'themes/jaamstore/header.php',
      'themes/jaamstore/footer.php',
      // Phase-5 shells (integration E): routing templates,
      // live-probe covered like index.php.
      'themes/jaamstore/front-page.php',
      'themes/jaamstore/page-templates/template-categories.php',
      'themes/jaamstore/page-templates/template-daily-price.php',
      // Phase-6 shells: routing templates + woo overrides,
      // live-probe covered like index.php.
      'themes/jaamstore/page-templates/template-compare.php',
      'themes/jaamstore/page-templates/template-wishlist.php',
      'themes/jaamstore/page-templates/template-tracing.php',
      'themes/jaamstore/woocommerce/cart/cart.php',
      'themes/jaamstore/woocommerce/cart/cart-empty.php',
      'themes/jaamstore/woocommerce/checkout/form-checkout.php',
      'themes/jaamstore/woocommerce/checkout/form-pay.php',
      'themes/jaamstore/woocommerce/checkout/thankyou.php',
      'themes/jaamstore/woocommerce/myaccount/my-account.php',
      'themes/jaamstore/woocommerce/myaccount/dashboard.php',
      'themes/jaamstore/woocommerce/myaccount/orders.php',
      'themes/jaamstore/woocommerce/myaccount/view-order.php',
      'themes/jaamstore/woocommerce/myaccount/downloads.php',
      'themes/jaamstore/woocommerce/myaccount/form-edit-account.php',
      'themes/jaamstore/woocommerce/myaccount/form-edit-address.php',
      'themes/jaamstore/woocommerce/myaccount/form-login.php',
      'themes/jaamstore/woocommerce/myaccount/form-lost-password.php',
      'themes/jaamstore/woocommerce/myaccount/payment-methods.php',
      'themes/jaamstore/woocommerce/myaccount/form-add-payment-method.php',
    ];
    expect(all).toHaveLength(292); // phase-6 fix round 2 recount
    expect(denominator).toHaveLength(257);
    expect([...denominator, ...shells].sort()).toEqual(all);
    const config = read('phpunit.xml.dist');
    expect(config).toContain('257 of 292');
    for (const name of ['jaamstore-core.php', 'functions.php', 'index.php',
      'woo-classic.php', 'woocommerce/archive-product.php',
      'woocommerce/single-product.php', 'sidebar-shop.php',
      'page-templates/template-faq.php',
      'page-templates/template-terms.php',
      'page-templates/template-licenses.php',
      'page-templates/template-contact.php',
      'header.php', 'footer.php', 'front-page.php',
      'page-templates/template-categories.php',
      'page-templates/template-daily-price.php',
      'page-templates/template-compare.php',
      'page-templates/template-wishlist.php',
      'page-templates/template-tracing.php',
      'woocommerce/cart/cart.php', 'woocommerce/checkout/form-checkout.php',
      'woocommerce/myaccount/orders.php']) {
      expect(config, name).toContain(name);
    }
  });
});

describe('axe shop/single templates + suite stale disposition (audit r4 UX §5)', () => {
  it('harness renders both woo shells with skip-link/#main/one h1', () => {
    for (const tpl of ['woocommerce/archive-product.php', 'woocommerce/single-product.php']) {
      const html = templateHtml(tpl, ROUTE_CSS['/shop/']);
      expect(html, tpl).toContain('class="skip-link" href="#main"');
      expect(html, tpl).toMatch(/<main id="main" class="site-main[^"]*" tabindex="-1">/);
      expect(html.match(/<h1/g), tpl).toHaveLength(1);
    }
    // Integration leftovers: theme-color in every template head,
    // pinned woo @version comparison (green + unequal/missing/
    // unrecorded red), required package entries complete.
    // Phase-4 integration: head (theme-color) lives in header.php;
    // every front template pulls it via get_header().
    const headerSrc = readFileSync(join(theme, 'header.php'), 'utf8');
    expect(headerSrc).toContain('<meta name="theme-color"');
    expect(headerSrc).toContain("apply_filters('jaamstore_theme_color', '#ffda20')");
    for (const tpl of ['index.php', 'woo-classic.php',
      'woocommerce/archive-product.php', 'woocommerce/single-product.php']) {
      const src = readFileSync(join(theme, tpl), 'utf8');
      expect(src, tpl).toContain('get_header()');
      expect(src, tpl).toContain('get_footer()');
    }
    expect(PINNED_WOO_TEMPLATE_VERSIONS).toMatchObject({
      'woocommerce/archive-product.php': '8.6.0',
      'woocommerce/single-product.php': '1.6.4',
      'woocommerce/cart/cart.php': '11.3.0',
    });
    expect(Object.keys(PINNED_WOO_TEMPLATE_VERSIONS)).toHaveLength(18);
    expect(checkWooTemplateVersions(theme)).toEqual([]);
    const neg = tmp();
    mkdirSync(join(neg, 'woocommerce'), { recursive: true });
    for (const tpl of Object.keys(PINNED_WOO_TEMPLATE_VERSIONS)) {
      mkdirSync(join(neg, dirname(tpl)), { recursive: true });
      writeFileSync(join(neg, tpl), readFileSync(join(theme, tpl), 'utf8'));
    }
    writeFileSync(join(neg, 'woocommerce/archive-product.php'),
      readFileSync(join(neg, 'woocommerce/archive-product.php'), 'utf8')
        .replace('@version 8.6.0', '@version 8.5.0'));
    expect(checkWooTemplateVersions(neg).join(' ')).toContain('8.5.0 != pinned');
    writeFileSync(join(neg, 'woocommerce/archive-product.php'),
      readFileSync(join(theme, 'woocommerce/archive-product.php'), 'utf8'));
    writeFileSync(join(neg, 'woocommerce/single-product.php'),
      readFileSync(join(neg, 'woocommerce/single-product.php'), 'utf8')
        .replace(/@version[^\n]*\n/, ''));
    expect(checkWooTemplateVersions(neg).join(' ')).toContain('@version header missing');
    writeFileSync(join(neg, 'woocommerce/single-product.php'),
      readFileSync(join(theme, 'woocommerce/single-product.php'), 'utf8'));
    writeFileSync(join(neg, 'woocommerce/cart.php'), '<?php // override\n');
    expect(checkWooTemplateVersions(neg).join(' ')).toContain('no pinned upstream');
    for (const required of ['woocommerce/archive-product.php',
      'woocommerce/single-product.php', 'sidebar-shop.php', 'index.php',
      'functions.php', 'style.css', 'assets/js/main.js',
      'assets/js/admin-panel.js']) {
      expect(REQUIRED_PACKAGE_ENTRIES, required).toContain(required);
    }
    // 30 since fix round 2: bundle-search* dropped (C, search
    // delivers the shop bundle) but admin-shared/admin-metabox
    // split entries added (B). 34 since fix-round-2 integration:
    // timings.js + ui/modal/toast/bars (imported by main/panel)
    // are required by name too.
    for (const required of ['assets/js/timings.js',
      'assets/js/ui/modal.js', 'assets/js/ui/toast.js',
      'assets/js/ui/bars.js', 'assets/js/admin-shared.js',
      'assets/js/admin-metabox.js']) {
      expect(REQUIRED_PACKAGE_ENTRIES, required).toContain(required);
    }
    // Fix round 3 B: + assets/js/timings-admin.js (panel split).
    // Fix round 4 C: + admin-price/picker/tools lazy chunks.
    // Phase-1 closure F: + Vazirmatn woff2 + OFL.txt (ADR-029).
    for (const required of ['assets/fonts/vazirmatn/vazirmatn-variable.woff2',
      'assets/fonts/vazirmatn/OFL.txt']) {
      expect(REQUIRED_PACKAGE_ENTRIES, required).toContain(required);
    }
    // Fix round 5 C: + admin-apply.js chunked-apply chunk.
    expect(REQUIRED_PACKAGE_ENTRIES).toContain('assets/js/admin-apply.js');
    expect(REQUIRED_PACKAGE_ENTRIES).toHaveLength(41);
    const spec = read('tests/e2e/axe-fixture.spec.mjs');
    expect(spec).toContain('woocommerce/archive-product.php');
    expect(spec).toContain('woocommerce/single-product.php');
    expect(spec).toContain('tracker.finish()');
  });
  it('entry used in only one test is not stale at suite level', () => {
    const entries = [{ rule: 'color-contrast', owner: 'qa', expires: '2099-01-01', reason: 'tracked' }];
    const tracker = createDispositionTracker(entries, '2026-12-17');
    expect(tracker.check([])).toEqual([]); // desktop: no violation
    expect(tracker.check([{
      id: 'color-contrast', impact: 'moderate', nodes: [{ target: ['.a'] }],
    }])).toEqual([]); // mobile: dispositioned
    expect(tracker.finish()).toEqual([]); // not stale suite-wide
    const unused = createDispositionTracker(entries, '2026-12-17');
    unused.check([]);
    expect(unused.finish()).toHaveLength(1);
    expect(unused.finish()[0]).toContain('whole axe suite');
  });
});

// --- Toast fake DOM (minimal surface createToast uses) ---
class FakeEl {
  constructor(tag, doc) {
    this.tagName = tag.toUpperCase();
    this.ownerDocument = doc;
    this.children = [];
    this.parentNode = null;
    this._classes = new Set();
    this._attrs = {};
    this._listeners = {};
    this.hidden = false;
    this.disabled = false;
    this.isConnected = true;
    this._text = '';
    this.classList = {
      add: (...n) => n.forEach((c) => this._classes.add(c)),
      remove: (...n) => n.forEach((c) => this._classes.delete(c)),
      contains: (c) => this._classes.has(c),
      toggle: (c, force) => (force ? this._classes.add(c) : this._classes.delete(c)),
    };
  }
  get className() { return [...this._classes].join(' '); }
  set className(v) { this._classes = new Set(String(v).split(/\s+/).filter(Boolean)); }
  get textContent() { return this._text; }
  set textContent(v) { this._text = String(v); }
  setAttribute(k, v) { this._attrs[k] = String(v); }
  getAttribute(k) { return k in this._attrs ? this._attrs[k] : null; }
  append(...nodes) { for (const n of nodes) { n.parentNode = this; this.children.push(n); } }
  contains(node) {
    return node === this || this.children.some((c) => c.contains(node));
  }
  addEventListener(type, fn) { (this._listeners[type] ||= []).push(fn); }
  dispatch(type, event = {}) {
    event.target ??= this;
    for (const fn of [...(this._listeners[type] || [])]) fn(event);
  }
  focus() { this.ownerDocument.activeElement = this; }
  getBoundingClientRect() {
    return { left: 0, top: 0, right: 0, bottom: 0, width: 0, height: 0 };
  }
  matches(sel) { return sel === ':popover-open' ? Boolean(this._open) : false; }
  showPopover() { this._open = true; }
  hidePopover() { this._open = false; }
  querySelector(sel) {
    const cls = sel.replace('.', '');
    const walk = (el) => {
      for (const c of el.children) {
        if (c._classes.has(cls)) return c;
        const found = walk(c);
        if (found) return found;
      }
      return null;
    };
    return walk(this);
  }
}
function makeToastEnv() {
  const docListeners = {};
  const registry = {};
  const doc = {
    activeElement: null,
    createElement: (tag) => new FakeEl(tag, doc),
    getElementById: () => null,
    querySelector: (sel) => registry[sel] || null,
    addEventListener: (type, fn) => { (docListeners[type] ||= []).push(fn); },
  };
  doc.body = new FakeEl('body', doc);
  doc.activeElement = doc.body;
  const win = {
    getComputedStyle: (el) => ({
      display: el._display || 'block',
      visibility: el._visibility || 'visible',
    }),
  };
  const toast = createToast({
    document: doc, window: win, timings: TOAST_TIMINGS,
    requestAnimationFrame: (cb) => cb(),
  });
  const fireFocusIn = (target) => {
    for (const fn of docListeners.focusin || []) fn({ target });
  };
  return { doc, win, toast, registry, fireFocusIn };
}

describe('toast success-with-action duration + css-hidden return (audit r4 UX §4)', () => {
  it('success with action stays >= 5000ms; plain success keeps 2250ms', () => {
    vi.useFakeTimers();
    const { toast } = makeToastEnv();
    expect(TOAST_TIMINGS.errorMinMs).toBeGreaterThanOrEqual(5000);
    toast.show('انجام شد', { action: { label: 'واگردانی', onClick: () => {} } });
    vi.advanceTimersByTime(TOAST_TIMINGS.successMs);
    expect(toast.isVisible()).toBe(true); // not gone at plain-success time
    vi.advanceTimersByTime(TOAST_TIMINGS.errorMinMs - TOAST_TIMINGS.successMs - 1);
    expect(toast.isVisible()).toBe(true);
    vi.advanceTimersByTime(1);
    expect(toast.isVisible()).toBe(false);
    toast.show('انجام شد');
    vi.advanceTimersByTime(TOAST_TIMINGS.successMs - 1);
    expect(toast.isVisible()).toBe(true);
    vi.advanceTimersByTime(1);
    expect(toast.isVisible()).toBe(false);
  });
  it('hover pauses the success-with-action timer', () => {
    vi.useFakeTimers();
    const { toast } = makeToastEnv();
    toast.show('انجام شد', { action: { label: 'واگردانی', onClick: () => {} } });
    toast.element.dispatch('mouseenter');
    vi.advanceTimersByTime(60000);
    expect(toast.isVisible()).toBe(true);
    toast.element.dispatch('mouseleave');
    vi.advanceTimersByTime(TOAST_TIMINGS.errorMinMs - 1);
    expect(toast.isVisible()).toBe(true);
    vi.advanceTimersByTime(1);
    expect(toast.isVisible()).toBe(false);
  });
  it('focus return skips CSS-hidden target (checkVisibility + computed style)', () => {
    vi.useFakeTimers();
    const { doc, toast, registry, fireFocusIn } = makeToastEnv();
    const main = new FakeEl('main', doc);
    main.setAttribute('tabindex', '-1');
    registry['#main'] = main;
    const hiddenBtn = new FakeEl('button', doc);
    hiddenBtn.checkVisibility = () => false; // CSS-hidden
    doc.body.append(hiddenBtn, main);
    fireFocusIn(hiddenBtn);
    toast.show('خطا', { type: 'error', action: { label: 'تلاش', onClick: () => {} } });
    toast.element.querySelector('.toast-action').focus();
    toast.close();
    expect(doc.activeElement).toBe(main); // never body, never hidden btn

    // Computed-style fallback: ancestor display:none, no checkVisibility.
    const wrap = new FakeEl('div', doc);
    wrap._display = 'none';
    const btn2 = new FakeEl('button', doc);
    wrap.append(btn2);
    doc.body.append(wrap);
    fireFocusIn(btn2);
    toast.show('خطا', { type: 'error', action: { label: 'تلاش', onClick: () => {} } });
    toast.element.querySelector('.toast-action').focus();
    toast.close();
    expect(doc.activeElement).toBe(main);
  });
});
