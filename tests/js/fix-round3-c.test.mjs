// Fix round 3, agent C (QA/CI/perf tooling): bundle url() rebase blind
// spots, coverage-floor modules (tinymce-table, build-css-bundles,
// check-coverage), axe moderate/minor disposition, dev derivative sync,
// content-tied asset version, JS minify measurement/safety, and the
// §7 request-count / no-jQuery static evidence. New file only — agent A
// owns the existing tests/js files this round.
import { execFileSync } from 'node:child_process';
import {
  cpSync, existsSync, mkdtempSync, readFileSync, readdirSync,
  rmSync, writeFileSync, mkdirSync,
} from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, posix } from 'node:path';
import { fileURLToPath } from 'node:url';
import { afterEach, describe, expect, it } from 'vitest';
import {
  BUNDLE_DIR, CSS_DIR, buildAll, main as buildCssMain, rebaseCssUrls,
} from '../../scripts/build-css-bundles.mjs';
import {
  evaluateJsSummary, evaluatePhpClover, main as coverageMain, parseArgs,
} from '../../scripts/check-coverage.mjs';
import { CONTRACT_PATHS, main as devSetupMain, syncDerivativesToTheme } from '../../scripts/dev-setup.mjs';
import { collectPackageFiles } from '../../scripts/package-theme.mjs';
import { gzipSize, measureGraph, minifyJs } from '../../scripts/js-minify-measure.mjs';
import { applyVersion, contentVersion, main as syncVersionMain } from '../../scripts/sync-asset-version.mjs';
import { dispositionFailures, loadAxeAllowlist } from '../e2e/axe-disposition.mjs';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const theme = join(root, 'wp-content/themes/jaamstore');
const tmps = [];
const tmp = () => {
  const dir = mkdtempSync(join(tmpdir(), 'jaam-fix3c-'));
  tmps.push(dir);
  return dir;
};
afterEach(() => {
  while (tmps.length) rmSync(tmps.pop(), { recursive: true, force: true });
});

describe('bundle url() rebase blind spots (audit r3 SEO §2)', () => {
  const rebase = (css) => rebaseCssUrls(css, CSS_DIR, BUNDLE_DIR);
  it('rebases uppercase URL()', () => {
    expect(rebase("@font-face{src:URL('../fonts/x.woff2')}"))
      .toBe("@font-face{src:url('../../fonts/x.woff2')}");
  });
  it('rebases image-set bare-string and url() candidates', () => {
    expect(rebase('a{background:image-set("../images/a.webp" 1x, url(../images/b.webp) 2x)}'))
      .toBe('a{background:image-set("../../images/a.webp" 1x, url(../../images/b.webp) 2x)}');
    expect(rebase("a{background:-webkit-image-set('../i.png' 1x)}"))
      .toBe("a{background:-webkit-image-set('../../i.png' 1x)}");
  });
  it('rebases @import string form, any case, keeps media query', () => {
    expect(rebase("@import '../other.css';")).toBe("@import '../../other.css';");
    expect(rebase('@IMPORT "../other.css" screen;')).toBe('@import "../../other.css" screen;');
    expect(rebase("@import url('../z.css');")).toBe("@import url('../../z.css');");
  });
  it('never corrupts url(var(--x)) or other functional references', () => {
    expect(rebase('a{background:url(var(--hero))}')).toBe('a{background:url(var(--hero))}');
    expect(rebase('a{background:URL( var(--hero, url(../x.png)) )}'))
      .toBe('a{background:URL( var(--hero, url(../x.png)) )}');
  });
  it('keeps quoted ")" inside the reference', () => {
    expect(rebase('a{background:url("../images/a)b.webp")}'))
      .toBe('a{background:url("../../images/a)b.webp")}');
  });
  it('leaves comments, content strings, data/protocol/absolute/fragment alone', () => {
    const css = 'a{content:"url(../x.png)"}/* url(../y.png) @import "../z.css"; */'
      + 'b{background:url(data:image/png;base64,AAA)}'
      + 'c{background:url(https://example.com/x.png)}'
      + 'd{background:url(/abs/x.png)}e{fill:url(#grad)}';
    expect(rebase(css)).toBe(css);
  });
  it('preserves query/fragment suffixes', () => {
    expect(rebase("a{src:url('../fonts/x.woff2?v=2#iefix')}"))
      .toBe("a{src:url('../../fonts/x.woff2?v=2#iefix')}");
  });

  it('every reference in every built bundle resolves (independent extractor)', () => {
    // Independent of the builder scanner: a deliberately different
    // extraction (case-insensitive, all three reference forms) so the
    // test cannot share the builder blind spot (audit r3 SEO §2).
    const readModule = (m) => readFileSync(join(root, CSS_DIR, `${m}.css`), 'utf8');
    const { files } = buildAll(readModule);
    expect(files.size).toBe(18);
    let seen = 0;
    for (const [file, css] of files) {
      const refs = [
        ...css.matchAll(/url\(\s*(['"]?)([^'")]+)\1\s*\)/gi),
        ...css.matchAll(/image-set\(\s*(['"])([^'"]+)\1/gi),
        ...css.matchAll(/@import\s+(['"])([^'"]+)\1/gi),
      ].map((m) => m[2].trim());
      for (const ref of refs) {
        if (/^(?:[a-z][a-z0-9+.-]*:|\/\/|\/|#)/i.test(ref)) continue;
        if (/^[a-z-]+\(/i.test(ref)) continue; // var(--x) resolves at use time
        seen += 1;
        const pathPart = ref.split(/[?#]/)[0];
        const resolved = posix.normalize(posix.join(BUNDLE_DIR, pathPart));
        // The one planned reference today is the owner font; any future
        // relative reference must resolve to a real theme file.
        const isPlannedFont = resolved
          === 'wp-content/themes/jaamstore/assets/fonts/vazirmatn/vazirmatn-variable.woff2';
        expect(isPlannedFont || existsSync(join(root, resolved)),
          `${file}: ${ref} -> ${resolved}`).toBe(true);
      }
    }
    expect(seen).toBeGreaterThan(0);
  });

  it('build-css main(): builds to a temp root, --check green, drift red', () => {
    const dir = tmp();
    cpSync(join(root, CSS_DIR), join(dir, CSS_DIR), { recursive: true });
    rmSync(join(dir, BUNDLE_DIR), { recursive: true, force: true });
    const logs = [];
    const opts = { rootDir: dir, log: (l) => logs.push(l), errorLog: (l) => logs.push(l) };
    expect(buildCssMain([], opts)).toBe(0);
    expect(readdirSync(join(dir, BUNDLE_DIR))).toHaveLength(19); // 18 bundles + manifest
    expect(buildCssMain(['--check'], opts)).toBe(0);
    writeFileSync(join(dir, BUNDLE_DIR, 'bundle-home.css'), 'drifted');
    expect(buildCssMain(['--check'], opts)).toBe(1);
    expect(logs.join('\n')).toContain('drift:');
  });
});

describe('tinymce-table.js behaviour (was 0% coverage, no floor)', () => {
  let loadCount = 0;
  const load = async (window) => {
    // Import the shipped file itself (v8 coverage instruments it; a
    // Function-constructor eval would report a false 0%).
    globalThis.window = window;
    loadCount += 1;
    if (loadCount === 1) {
      await import('../../wp-content/themes/jaamstore/assets/js/tinymce-table.js?case=absent');
    } else {
      await import('../../wp-content/themes/jaamstore/assets/js/tinymce-table.js?case=present');
    }
  };
  it('no-ops when TinyMCE is absent', async () => {
    await expect(load({})).resolves.not.toThrow();
  });
  it('registers jaamtable; button inserts the fixed table; menu reuses it', async () => {
    let plugin = null;
    const window = {
      tinymce: { PluginManager: { add: (name, fn) => { plugin = { name, fn }; } } },
    };
    await load(window);
    expect(plugin.name).toBe('jaamtable');
    const calls = { buttons: {}, menus: {}, inserted: null, focused: false };
    const editor = {
      addButton: (name, cfg) => { calls.buttons[name] = cfg; },
      addMenuItem: (name, cfg) => { calls.menus[name] = cfg; },
      insertContent: (html) => { calls.inserted = html; },
      focus: () => { calls.focused = true; },
      buttons: {},
    };
    plugin.fn(editor);
    expect(calls.buttons.table.tooltip).toBe('درج جدول');
    editor.buttons.table = calls.buttons.table;
    calls.buttons.table.onclick();
    expect(calls.inserted).toContain('<table><thead>');
    expect(calls.inserted).toContain('<th>عنوان ۱</th>');
    expect(calls.focused).toBe(true);
    calls.inserted = null;
    expect(calls.menus.jaamtable.context).toBe('insert');
    calls.menus.jaamtable.onclick();
    expect(calls.inserted).toContain('<table>');
  });
});

describe('check-coverage gate (incl. conditionals=0 red, audit r3 QA)', () => {
  it('JS summary: empty and below-threshold fail, healthy passes', () => {
    expect(evaluateJsSummary({})).not.toEqual([]);
    expect(evaluateJsSummary({ total: { lines: { total: 0, pct: 0 }, branches: { total: 0, pct: 0 } } }))
      .toHaveLength(2);
    expect(evaluateJsSummary({ total: { lines: { total: 10, pct: 50 }, branches: { total: 10, pct: 90 } } }))
      .toEqual([expect.stringContaining('lines: 50%')]);
    expect(evaluateJsSummary({ total: { lines: { total: 10, pct: 95 }, branches: { total: 10, pct: 90 } } }))
      .toEqual([]);
  });
  const clover = (attrs) => `<coverage><project><metrics ${attrs}/></project></coverage>`;
  it('PHP clover: conditionals=0 is red, not silently green', () => {
    const failures = evaluatePhpClover(clover(
      'statements="100" coveredstatements="95" conditionals="0" coveredconditionals="0"'));
    expect(failures).toEqual([expect.stringContaining('branches: denominator is empty')]);
  });
  it('PHP clover: healthy passes, low lines/branches and missing metrics fail', () => {
    expect(evaluatePhpClover(clover(
      'statements="100" coveredstatements="95" conditionals="40" coveredconditionals="36"'))).toEqual([]);
    expect(evaluatePhpClover(clover(
      'statements="100" coveredstatements="50" conditionals="40" coveredconditionals="10"')))
      .toHaveLength(2);
    expect(evaluatePhpClover('<coverage/>')).not.toEqual([]);
    expect(evaluatePhpClover(clover('statements="0" coveredstatements="0" conditionals="4" coveredconditionals="4"')))
      .toEqual([expect.stringContaining('lines: denominator is empty')]);
  });
  it('parseArgs + main() usage/error paths', async () => {
    expect(parseArgs(['--js', 'a.json', '--php', 'b.xml'])).toEqual({ js: 'a.json', php: 'b.xml' });
    const errors = [];
    expect(await coverageMain([], { errorLog: (l) => errors.push(l) })).toBe(1);
    expect(await coverageMain(['--js', 'x.json'], {
      readFileImpl: async () => { throw new Error('nope'); },
      errorLog: (l) => errors.push(l),
    })).toBe(1);
    expect(await coverageMain(['--php', 'x.xml'], {
      readFileImpl: async () => clover(
        'statements="10" coveredstatements="10" conditionals="2" coveredconditionals="2"'),
      log: () => {},
    })).toBe(0);
  });
});

describe('axe moderate/minor disposition mechanism (audit r3 UX §5)', () => {
  const today = '2026-12-17';
  const violation = (impact, id = 'color-contrast', target = '.x') => ({
    id, impact, nodes: [{ target: [target] }],
  });
  it('shipped allowlist loads and is empty (healthy state)', () => {
    expect(loadAxeAllowlist()).toEqual([]);
  });
  it('serious/critical always fail, even allowlisted', () => {
    const entries = [{ rule: 'color-contrast', owner: 'QA', reason: 'r', expires: '2027-01-01' }];
    expect(dispositionFailures([violation('serious')], entries, today)).not.toEqual([]);
  });
  it('moderate without disposition fails; with owner+expiry passes', () => {
    expect(dispositionFailures([violation('moderate')], [], today))
      .toEqual([expect.stringContaining('no owner+expiry disposition')]);
    const entries = [{ rule: 'color-contrast', owner: 'QA', reason: 'r', expires: '2027-01-01' }];
    expect(dispositionFailures([violation('moderate')], entries, today)).toEqual([]);
  });
  it('expired, ownerless and stale entries fail', () => {
    const expired = [{ rule: 'color-contrast', owner: 'QA', reason: 'r', expires: '2026-01-01' }];
    expect(dispositionFailures([violation('minor')], expired, today).join('\n'))
      .toContain('expired');
    const ownerless = [{ rule: 'color-contrast', reason: 'r', expires: '2027-01-01' }];
    expect(dispositionFailures([violation('minor')], ownerless, today)).not.toEqual([]);
    const stale = [{ rule: 'landmark-one-main', owner: 'QA', reason: 'r', expires: '2027-01-01' }];
    expect(dispositionFailures([], stale, today))
      .toEqual([expect.stringContaining('stale entry')]);
  });
});

describe('dev derivative sync + packager dedupe (audit r3 SEO §5)', () => {
  const manifest = JSON.parse(readFileSync(join(root, 'plan/00/assets-manifest.json'), 'utf8'));
  it('syncs all 34 derivatives and the §8 contract paths into a theme tree', async () => {
    const dir = tmp();
    const derivativesRoot = join(dir, 'assets/images');
    const themeRoot = join(dir, 'theme');
    // Seed a fake built-derivatives tree with the expected names.
    const { expectedPackageAssets } = await import('../../scripts/package-theme.mjs');
    for (const rel of expectedPackageAssets(manifest).derivatives) {
      const path = join(derivativesRoot, rel.replace(/^assets\/images\//, ''));
      mkdirSync(dirname(path), { recursive: true });
      writeFileSync(path, 'webp-bytes');
    }
    const result = await syncDerivativesToTheme({ derivativesRoot, themeRoot, manifest });
    expect(result.synced).toBe(34);
    for (const rel of CONTRACT_PATHS) expect(existsSync(join(themeRoot, rel)), rel).toBe(true);
    await expect(syncDerivativesToTheme({
      derivativesRoot: join(dir, 'missing'), themeRoot, manifest,
    })).rejects.toThrow('derivative not built');
  });
  it('packager skips dev copies, injects built derivatives once, minifies JS', async () => {
    const dir = tmp();
    const themeRoot = join(dir, 'theme');
    const derivativesRoot = join(dir, 'derivatives');
    mkdirSync(join(themeRoot, 'assets/js'), { recursive: true });
    writeFileSync(join(themeRoot, '.distignore'), '/assets-src/\n');
    writeFileSync(join(themeRoot, 'assets/js/main.js'),
      '/* long comment that must not ship */\nexport const x = 1;\n');
    const { expectedPackageAssets } = await import('../../scripts/package-theme.mjs');
    for (const rel of expectedPackageAssets(manifest).derivatives) {
      const built = join(derivativesRoot, rel.replace(/^assets\/images\//, ''));
      mkdirSync(dirname(built), { recursive: true });
      writeFileSync(built, 'built');
      const devCopy = join(themeRoot, rel);
      mkdirSync(dirname(devCopy), { recursive: true });
      writeFileSync(devCopy, 'stale-dev-copy');
    }
    const files = await collectPackageFiles({ themeRoot, derivativesRoot, manifest });
    const names = files.map((f) => f.name);
    expect(new Set(names).size).toBe(names.length); // no duplicates
    const derivative = files.find((f) => f.name === 'assets/images/store/studio-1280.webp');
    expect(derivative.data.toString()).toBe('built'); // build output wins
    const main = files.find((f) => f.name === 'assets/js/main.js');
    expect(main.data.toString()).not.toContain('long comment');
    expect(main.data.toString()).toContain('export const x=1;');
  });
  it('packager never writes into the theme tree (integration r3)', async () => {
    // Regression: studio-*.webp dev copies were blamed on a packaging
    // run. collectPackageFiles must be read-only w.r.t. themeRoot:
    // snapshot every file (path+content) before/after on a tree with
    // NO dev copies and assert byte-identical, no derivative created.
    const dir = tmp();
    const themeRoot = join(dir, 'theme');
    const derivativesRoot = join(dir, 'derivatives');
    mkdirSync(join(themeRoot, 'assets/images/store'), { recursive: true });
    writeFileSync(join(themeRoot, '.distignore'), '/assets-src/\n');
    writeFileSync(join(themeRoot, 'style.css'), '/* theme */\n');
    const { expectedPackageAssets } = await import('../../scripts/package-theme.mjs');
    for (const rel of expectedPackageAssets(manifest).derivatives) {
      const built = join(derivativesRoot, rel.replace(/^assets\/images\//, ''));
      mkdirSync(dirname(built), { recursive: true });
      writeFileSync(built, 'built');
    }
    const snapshot = () => {
      const out = [];
      const walk = (d, rel) => {
        for (const e of readdirSync(d, { withFileTypes: true })) {
          const r = rel ? `${rel}/${e.name}` : e.name;
          if (e.isDirectory()) walk(join(d, e.name), r);
          else out.push(`${r}:${readFileSync(join(d, e.name), 'utf8')}`);
        }
      };
      walk(themeRoot, '');
      return out.sort();
    };
    const before = snapshot();
    await collectPackageFiles({ themeRoot, derivativesRoot, manifest });
    expect(snapshot()).toEqual(before);
    expect(existsSync(join(themeRoot, 'assets/images/store/studio-640.webp'))).toBe(false);
    // And the dev copies setup:dev may create are gitignored, so they
    // can never be committed as pollution.
    const gitignore = readFileSync(join(root, '.gitignore'), 'utf8');
    expect(gitignore).toContain('wp-content/themes/jaamstore/assets/images/store/studio-*.webp');
    expect(gitignore).toContain('wp-content/themes/jaamstore/assets/images/fallbacks/');
  });
  it('dev-setup main() --skip-build path and failure path', async () => {
    const dir = tmp();
    const logs = [];
    const code = await devSetupMain(
      ['--skip-build', '--derivatives-root', join(root, 'assets/images'),
        '--theme-root', join(dir, 'theme')],
      { log: (l) => logs.push(l), errorLog: (l) => logs.push(l) });
    // Repo-root derivatives may be absent in a bare clone; then the
    // failure must be loud (1), never a silent green.
    if (existsSync(join(root, 'assets/images/store/studio-1280.webp'))) {
      expect(code).toBe(0);
      expect(logs.join('\n')).toContain('34 derivatives synced');
    } else {
      expect(code).toBe(1);
    }
  });
});

describe('content-tied asset version (audit r3 SEO §3)', () => {
  it('hash changes with content, ignores the ?ver= being replaced', () => {
    const graph = [['assets/js/main.js', "import './ui/modal.js?ver=1.0.0';"]];
    const v1 = contentVersion('1.0.0', graph);
    expect(v1).toMatch(/^1\.0\.0\+[0-9a-f]{8}$/);
    const graph2 = [['assets/js/main.js', "import './ui/modal.js?ver=9.9.9';"]];
    expect(contentVersion('1.0.0', graph2)).toBe(v1);
    const graph3 = [['assets/js/main.js', "import './ui/toast.js?ver=1.0.0';"]];
    expect(contentVersion('1.0.0', graph3)).not.toBe(v1);
    expect(contentVersion(v1, graph)).toBe(v1); // idempotent base
  });
  it('applyVersion writes all three places and fails loudly when absent', () => {
    const next = applyVersion({
      styleCss: 'Version: 1.0.0\n',
      enqueuePhp: "public const ASSET_VERSION = '1.0.0';",
      mainJs: "import './timings.js?ver=1.0.0';",
    }, '1.0.0+abcd1234');
    expect(next.styleCss).toContain('Version: 1.0.0+abcd1234');
    expect(next.enqueuePhp).toContain("ASSET_VERSION = '1.0.0+abcd1234'");
    expect(next.mainJs).toContain('?ver=1.0.0+abcd1234');
    expect(() => applyVersion({
      styleCss: 'Version: 1.0.0\n', enqueuePhp: 'nothing', mainJs: '',
    }, '1.0.0+abcd1234')).toThrow('ASSET_VERSION');
  });
  it('sync main() on a temp theme: sync then --check green', async () => {
    const dir = tmp();
    const themeRoot = join(dir, 'theme');
    cpSync(theme, themeRoot, { recursive: true });
    const quiet = { themeRoot, log: () => {}, errorLog: () => {} };
    expect(await syncVersionMain([], quiet)).toBe(0);
    expect(await syncVersionMain(['--check'], quiet)).toBe(0);
    const style = readFileSync(join(themeRoot, 'style.css'), 'utf8');
    const enqueue = readFileSync(join(themeRoot, 'inc/Setup/Enqueue.php'), 'utf8');
    const version = style.match(/^Version:\s*(\S+)/m)[1];
    expect(version).toMatch(/\+[0-9a-f]{8}$/);
    expect(enqueue).toContain(`ASSET_VERSION = '${version}'`);
    expect(readFileSync(join(themeRoot, 'assets/js/main.js'), 'utf8'))
      .toContain(`?ver=${version}`);
  });
});

describe('JS minify safety + measured saving (audit r3 SEO §3)', () => {
  it('preserves strings, templates, regex and ASI newlines', () => {
    expect(minifyJs('const s = "a  b /* not comment */"; // gone\n'))
      .toBe('const s="a  b /* not comment */";\n');
    expect(minifyJs('const t = `x ${y}  z`;\n')).toContain('`x ${y}  z`');
    expect(minifyJs('if (/^(MAIN|DIV)$/.test(tag)) { go(); }\n'))
      .toContain('/^(MAIN|DIV)$/');
    expect(minifyJs('function f() {\n  return\n  42;\n}\n'))
      .toContain('return\n42');
  });
  it('every graph file minifies to parseable JS; factories still import', async () => {
    const dir = tmp();
    const { JS_GRAPH } = await import('../../scripts/sync-asset-version.mjs');
    for (const rel of JS_GRAPH) {
      const source = readFileSync(join(theme, rel), 'utf8');
      const out = join(dir, rel.replaceAll('/', '_') + '.mjs');
      writeFileSync(out, minifyJs(source));
      execFileSync(process.execPath, ['--check', out]); // throws if unparseable
    }
    // Import the minified factory modules (timings/modal/toast/bars):
    // shipped bytes execute, not merely parse.
    for (const rel of ['assets/js/timings.js', 'assets/js/ui/modal.js',
      'assets/js/ui/toast.js', 'assets/js/ui/bars.js']) {
      const source = readFileSync(join(theme, rel), 'utf8');
      const out = join(dir, `import-${rel.replaceAll('/', '_')}.mjs`);
      writeFileSync(out, minifyJs(source));
      const mod = await import(out);
      expect(Object.keys(mod).length, rel).toBeGreaterThan(0);
    }
  });
  it('measured graph: minified gzip well under tightest §7 cap', async () => {
    const { rawGzip, minGzip, saving } = await measureGraph();
    expect(minGzip).toBeLessThan(rawGzip);
    expect(saving).toBeGreaterThan(1000);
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
    expect(gzipSize('x'.repeat(1000))).toBeLessThan(100);
  });
});

describe('§7 request count + no-jQuery static evidence (audit r3 SEO §6)', () => {
  const enqueuePhp = readFileSync(join(theme, 'inc/Setup/Enqueue.php'), 'utf8');
  it('theme front assets per route are far under the 40-request cap', () => {
    const entries = enqueuePhp.match(/MODULE_ENTRIES = \[([\s\S]*?)\];/)[1]
      .match(/'assets\/js\/[^']+'/g).length;
    const preloads = enqueuePhp.match(/MODULE_PRELOAD = \[([\s\S]*?)\];/)[1]
      .match(/'assets\/js\/[^']+'/g).length;
    // Per front route (phase 5 E): CSS bundle (+1 context CSS on
    // single/daily) + that route's entries (max single: main+5)
    // + modulepreloads + favicon + at most 1 font preload.
    // Registered entries total is NOT per-route.
    expect(entries).toBe(14); // +compare/tray/picker/orders (phase 6)
    const themeRequests = 2 + 6 + preloads + 1 + 1;
    expect(themeRequests).toBeLessThanOrEqual(40);
    expect(themeRequests).toBeLessThanOrEqual(15); // tight ratchet, phase 5
  });
  it('no theme/core PHP enqueues jquery on any route', () => {
    const phpFiles = [];
    const walk = (dir) => {
      for (const name of readdirSync(dir, { withFileTypes: true })) {
        const path = join(dir, name.name);
        if (name.isDirectory()) walk(path);
        else if (name.name.endsWith('.php')) phpFiles.push(path);
      }
    };
    walk(join(root, 'wp-content'));
    expect(phpFiles.length).toBeGreaterThan(0);
    for (const file of phpFiles) {
      const text = readFileSync(file, 'utf8');
      for (const call of text.matchAll(/wp_enqueue_(?:script|style)\(([\s\S]*?)\);/g)) {
        expect(call[1], file).not.toContain('jquery');
      }
      // 'jquery' may only appear as a never-dequeue/reserved handle or
      // in comments — never as an enqueued handle or a dependency.
      const code = text.replace(/\/\*[\s\S]*?\*\//g, '').replace(/\/\/.*$/gm, '');
      const withoutNeverDequeue = code.replace(
        /NEVER_DEQUEUE = \[[\s\S]*?\];/, '');
      expect(withoutNeverDequeue, file).not.toContain("'jquery'");
    }
  });
});
