// Fix round 2 agent A gates (audit-round-2 ux-ui / seo-perf / qa):
// cascade-winner 44px (bundle order + specificity + media, computed
// size — not existence asserts), valid animation vars, bundle url()
// rebase + resolution, JS budget gate read from README §7 with a
// complete import graph (side-effect/dynamic/route entries) and the
// panel JS budget, bundle-only fallback, toast/modal/bars edges,
// skip-link contract, disabled/aria-busy contrast, CLS reserved boxes.
import { describe, it, expect, vi, afterEach } from 'vitest';
import { readFileSync, existsSync, readdirSync } from 'node:fs';
import { gzipSync } from 'node:zlib';
import { join, dirname, resolve, posix } from 'node:path';
import {
  buildAll, modulesForRoute, modulesForAdmin, modulesForEditor,
  bundleFileName, CSS_CAPS, JS_CAPS, rebaseCssUrls, CSS_DIR, BUNDLE_DIR,
} from '../../scripts/build-css-bundles.mjs';
import { minifyJsChecked } from '../../scripts/js-minify-measure.mjs';
import { createModalManager } from '../../wp-content/themes/jaamstore/assets/js/ui/modal.js';
import { createToast } from '../../wp-content/themes/jaamstore/assets/js/ui/toast.js';
import { createBarsCoordinator } from '../../wp-content/themes/jaamstore/assets/js/ui/bars.js';

const root = process.cwd();
const read = (p) => readFileSync(join(root, p), 'utf8');
const theme = 'wp-content/themes/jaamstore';
const cssDir = `${theme}/assets/css`;
const readModule = (m) => readFileSync(join(root, cssDir, `${m}.css`), 'utf8');
const enqueuePhp = read(`${theme}/inc/Setup/Enqueue.php`);
const classicPhp = read(`${theme}/inc/Setup/ClassicMode.php`);

// ---------------------------------------------------------------- CSS parse
function parseCss(css, module, orderStart) {
  const clean = css.replace(/\/\*[\s\S]*?\*\//g, '');
  const rules = [];
  let order = orderStart;
  const walk = (text, media) => {
    let i = 0;
    while (i < text.length) {
      const open = text.indexOf('{', i);
      if (open === -1) break;
      const prelude = text.slice(i, open).trim();
      let depth = 1; let j = open + 1;
      while (j < text.length && depth > 0) {
        if (text[j] === '{') depth += 1;
        else if (text[j] === '}') depth -= 1;
        j += 1;
      }
      const body = text.slice(open + 1, j - 1);
      if (prelude.startsWith('@media')) {
        walk(body, [...media, prelude.slice(6).trim()]);
      } else if (prelude.startsWith('@')) {
        // @keyframes/@font-face: not element rules.
      } else if (prelude) {
        const decls = {};
        for (const part of body.split(';')) {
          const at = part.indexOf(':');
          if (at === -1) continue;
          decls[part.slice(0, at).trim()] = part.slice(at + 1).trim()
            .replace(/\s*!important$/, '');
        }
        for (const sel of splitTopLevel(prelude)) {
          rules.push({ sel: sel.trim(), decls, media, module, order: order++ });
        }
      }
      i = j;
    }
  };
  walk(clean, []);
  return { rules, nextOrder: order };
}
function splitTopLevel(text) {
  const parts = []; let depth = 0; let start = 0;
  for (let i = 0; i < text.length; i += 1) {
    if (text[i] === '(' || text[i] === '[') depth += 1;
    else if (text[i] === ')' || text[i] === ']') depth -= 1;
    else if (text[i] === ',' && depth === 0) { parts.push(text.slice(start, i)); start = i + 1; }
  }
  parts.push(text.slice(start));
  return parts;
}
function bundleRules(route) {
  const modules = route === 'admin' ? modulesForAdmin()
    : route === 'editor' ? modulesForEditor()
      : modulesForRoute(route);
  let order = 0; const all = [];
  for (const m of modules) {
    const parsed = parseCss(readModule(m), m, order);
    all.push(...parsed.rules); order = parsed.nextOrder;
  }
  return all;
}
function specificity(sel) {
  const ids = (sel.match(/#[\w-]+/g) || []).length;
  const classes = (sel.match(/\.[\w-]+/g) || []).length
    + (sel.match(/\[[^\]]+\]/g) || []).length
    + (sel.match(/:(?!:)[\w-]+/g) || []).length;
  const elements = (sel.replace(/::?[\w-]+(\([^)]*\))?/g, ' ')
    .match(/(^|[\s>+~])([a-z][\w-]*)/gi) || []).length
    + (sel.match(/::[\w-]+/g) || []).length;
  return [ids, classes, elements];
}
const cmpSpec = (a, b) => a[0] - b[0] || a[1] - b[1] || a[2] - b[2];

function mediaApplies(media, width, height = 900) {
  for (const cond of media) {
    for (const m of cond.matchAll(/\((max|min)-(width|height):\s*([\d.]+)px\)/g)) {
      const value = m[2] === 'width' ? width : height;
      if (m[1] === 'max' && value > Number(m[3])) return false;
      if (m[1] === 'min' && value < Number(m[3])) return false;
    }
    if (cond.includes('prefers-reduced-motion: reduce')) return false;
  }
  return true;
}
// Element descriptor: { tag, classes:[], attrs:{}, ancestors:[descriptor...] }
// ancestors nearest-first. A selector matches when its last compound
// matches the element and earlier compounds match ancestors in order
// (descendant) or the immediate ancestor (child combinator).
function compoundMatches(compound, el) {
  if (!el) return false;
  const tag = compound.match(/^[a-z][\w-]*/i)?.[0]?.toLowerCase();
  if (tag && el.tag !== tag) return false;
  for (const cls of compound.match(/\.[\w-]+/g) || []) {
    if (!el.classes.includes(cls.slice(1))) return false;
  }
  for (const attr of compound.match(/\[[^\]]+\]/g) || []) {
    const name = attr.slice(1, -1).split('=')[0].trim();
    if (!(name in (el.attrs || {}))) return false;
    const want = attr.match(/=\s*['"]?([^'"]+)['"]?/)?.[1];
    if (want !== undefined && String(el.attrs[name]) !== want) return false;
  }
  if (compound.includes(':has(') && !el.hasCheckbox) return false;
  return true;
}
function selectorMatches(sel, el) {
  if (sel.includes('::')) return false; // pseudo-element box, not the control
  const tokens = sel.replace(/\s*([>+~])\s*/g, ' $1 ').trim().split(/\s+/);
  const compounds = tokens.filter((t) => !['>', '+', '~'].includes(t));
  const combinators = tokens.filter((t) => ['>', '+', '~'].includes(t));
  if (!compoundMatches(compounds[compounds.length - 1], el)) return false;
  let ancestorAt = 0;
  for (let c = compounds.length - 2; c >= 0; c -= 1) {
    const comb = combinators[c] || ' ';
    if (comb === '>') {
      if (!compoundMatches(compounds[c], el.ancestors[ancestorAt])) return false;
      ancestorAt += 1;
    } else {
      let found = false;
      while (ancestorAt < el.ancestors.length) {
        if (compoundMatches(compounds[c], el.ancestors[ancestorAt])) { found = true; ancestorAt += 1; break; }
        ancestorAt += 1;
      }
      if (!found) return false;
    }
  }
  return true;
}
function winner(rules, el, props, width) {
  let best = null;
  for (const rule of rules) {
    if (!mediaApplies(rule.media, width)) continue;
    if (!props.some((p) => p in rule.decls)) continue;
    if (!selectorMatches(rule.sel, el)) continue;
    const spec = specificity(rule.sel);
    if (!best || cmpSpec(spec, best.spec) > 0
      || (cmpSpec(spec, best.spec) === 0 && rule.order > best.rule.order)) {
      best = { rule, spec };
    }
  }
  return best?.rule ?? null;
}
const px = (v) => {
  const m = String(v ?? '').match(/^(-?[\d.]+)px$/);
  return m ? Number(m[1]) : null;
};
// Computed lower bound: max(winning min-*, winning *) — min-height
// overrides a smaller height in used layout, exactly like a browser.
function computedSize(rules, el, axis, width) {
  const minRule = winner(rules, el, [`min-${axis}`], width);
  const sizeRule = winner(rules, el, [axis], width);
  const values = [px(minRule?.decls[`min-${axis}`]), px(sizeRule?.decls[axis])]
    .filter((v) => v !== null);
  return {
    value: values.length ? Math.max(...values) : 0,
    from: [minRule, sizeRule].filter(Boolean)
      .map((r) => `${r.module}:${r.sel}`).join(' + ') || 'none',
  };
}
const el = (tag, classes = [], ancestors = [], extra = {}) =>
  ({ tag, classes, ancestors, attrs: {}, ...extra });
const anc = (classes, tag = 'div') => ({ tag, classes, ancestors: [], attrs: {} });
const WIDTHS = [1440, 1160, 960, 959, 730, 650, 390, 364, 320];

// [label, route, element, needsWidth]
const TARGETS = [
  // chips / capsules (canon 44x44)
  ['category chip', 'shop', el('a', [], [anc(['category-strip'])]), true],
  ['applied filter chip', 'shop', el('button', [], [anc(['applied-filters'])]), true],
  ['applied filter clear link', 'shop', el('a', [], [anc(['applied-filters'])]), true],
  ['search pill', 'base', el('a', [], [anc(['search-pills'])]), false],
  // pagination: real shop selector + generic
  ['pages-links a', 'shop', el('a', [], [anc(['pages-links'])]), true],
  ['pages-links span', 'shop', el('span', [], [anc(['pages-links'])]), true],
  ['pagination a', 'base', el('a', [], [anc(['pagination'])]), true],
  ['pagination button', 'base', el('button', [], [anc(['pagination'])]), true],
  // rail / slide controls + dots
  ['rail arrow', 'home', el('button', [], [anc(['rail-arrows'])]), true],
  ['slide arrow', 'home', el('button', [], [anc(['slide-arrows'])]), true],
  ['slide dot', 'home', el('button', [], [anc(['slide-dots'])]), true],
  // accordion / tab headers
  ['toc summary', 'content', el('summary', [], [anc(['toc-mobile'], 'details')]), false],
  ['filter-group summary', 'shop', el('summary', [], [anc(['filter-group'], 'details')]), false],
  ['compare-group summary span', 'compare', el('span', [], [anc([], 'summary'), anc(['compare-group'], 'details')]), false],
  ['sort choice', 'shop', el('button', [], [anc(['sort-choices'])]), true],
  ['segmented tab button', 'shop', el('button', [], [anc(['segmented-tabs'])]), true],
  ['segmented tab link', 'shop', el('a', [], [anc(['segmented-tabs'])]), true],
  // checkbox + label (specificity trap: .filter-sheet .filter-options label)
  ['filter label', 'shop', el('label', [], [anc(['filter-options'])], { hasCheckbox: true }), false],
  ['filter-sheet label', 'shop', el('label', [], [anc(['filter-options']), anc(['filter-sheet'])], { hasCheckbox: true }), false],
  // .button overrides in later modules
  ['hero button', 'home', el('a', ['button'], [anc(['hero-copy'])]), false],
  ['amount button', 'shop', el('button', ['button'], [anc(['amount-inputs'])]), false],
  ['tray button', 'base', el('a', ['button'], [anc(['tray-inner'])]), false],
  ['plain button', 'base', el('button', ['button']), false],
  ['icon button', 'base', el('button', ['icon-button']), true],
  // independent controls
  ['quantity button', 'orders', el('button', [], [anc(['quantity'])]), true],
  ['code-box button', 'orders', el('button', [], [anc(['code-box'])]), true],
  ['type-size button', 'content', el('button', [], [anc(['type-size'])]), true],
  ['input-search button', 'base', el('button', [], [anc(['input-search'])]), true],
  ['mobile-sort select', 'shop', el('select', [], [anc(['mobile-sort'])]), false],
  ['comparison input-search', 'compare', el('div', ['input-search'], [anc(['comparison-controls'])]), false],
  ['mega-rail link', 'base', el('a', [], [anc(['mega-rail'])]), false],
  // round-1 rows, still under cascade scrutiny
  ['all-link', 'home', el('a', ['all-link']), false],
  ['text-action', 'base', el('button', ['text-action']), false],
  ['menu-column link', 'base', el('a', [], [anc(['menu-column'])]), false],
  ['footer link', 'base', el('a', [], [anc(['footer-grid'])]), false],
  ['crumbs link', 'base', el('a', [], [anc(['crumbs'], 'nav')]), false],
  ['crumbs item', 'base', el('span', ['crumbs-item'], [anc(['crumbs'], 'nav')]), false],
  ['toast action', 'base', el('button', ['toast-action']), false],
  ['toast close', 'base', el('button', ['toast-close']), true],
  ['modal close', 'base', el('button', ['modal-close']), true],
  ['search-all', 'base', el('a', ['search-all']), false],
  ['family link', 'home', el('a', [], [anc(['family-links'])]), false],
  ['back-top', 'base', el('button', ['back-top']), false],
  ['skip-link', 'base', el('a', ['skip-link']), false],
  ['search submit', 'base', el('button', ['search-submit']), true],
  ['admin tab', 'admin', el('a', [], [anc(['jaam-tabs']), anc(['jaam-panel'])]), false],
  // audit r3 UX §1: seven selectors the r2 list missed (46 -> 53)
  ['filter-top button', 'shop', el('button', [], [anc(['filter-top'])]), false],
  ['service-navigation link', 'content', el('a', [], [anc(['service-navigation'], 'nav')]), false],
  ['filter-toggle', 'shop', el('button', ['filter-toggle']), false],
  ['mega-heading link', 'base', el('a', [], [anc(['mega-heading'])]), false],
  ['picker-form select', 'shop', el('select', [], [anc(['picker-form'], 'form')]), false],
  ['read-sidebar nav link', 'content', el('a', [], [anc([], 'nav'), anc(['read-sidebar'], 'aside')]), false],
  ['amount-inputs label', 'shop', el('label', [], [anc(['amount-inputs'])]), false],
  // audit r4 UX §1: two more selectors outside the 53 list (53 -> 55)
  ['tray-remove', 'base', el('button', ['tray-remove']), false],
  ['product-card add-button', 'base', el('button', ['add-button'], [anc(['product-card'])]), true],
];

describe('44px canon: cascade winner computed size at every width', () => {
  const cache = {};
  it.each(TARGETS)('%s (%s) >= 44px height%s', (label, route, element, needsWidth) => {
    cache[route] ??= bundleRules(route);
    for (const width of WIDTHS) {
      const h = computedSize(cache[route], element, 'height', width);
      expect(h.value, `${label} height @${width}px winner=${h.from}`)
        .toBeGreaterThanOrEqual(44);
      if (needsWidth) {
        const w = computedSize(cache[route], element, 'width', width);
        expect(w.value, `${label} width @${width}px winner=${w.from}`)
          .toBeGreaterThanOrEqual(44);
      }
    }
  });
});

describe('motion: no invalid animation var() anywhere delivered', () => {
  const { files } = buildAll(readModule);
  it('no var(--var( in modules or bundles; banner keyframe intact', () => {
    for (const m of ['globals', 'navigation', 'storefront', 'shop', 'compare',
      'content', 'orders', 'admin-panel', 'reset', 'editor-style', 'fonts', 'tokens']) {
      expect(readModule(m), m).not.toContain('var(--var(');
    }
    for (const [file, css] of files) {
      expect(css, file).not.toContain('var(--var(');
      expect(read(`${cssDir}/bundles/${file}`), file).not.toContain('var(--var(');
    }
    expect(readModule('storefront')).toContain('animation: banner-ease');
    expect(readModule('storefront')).toContain('@keyframes banner-ease');
  });
  it('every var() in an animation declaration is a defined token', () => {
    const tokens = readModule('tokens');
    const defined = new Set([...tokens.matchAll(/(--[\w-]+)\s*:/g)].map((m) => m[1]));
    for (const [file, css] of files) {
      for (const decl of css.matchAll(/animation:[^;}]+/g)) {
        for (const v of decl[0].matchAll(/var\((--[\w-]+)\)/g)) {
          expect(defined.has(v[1]), `${file}: ${decl[0]}`).toBe(true);
        }
      }
    }
  });
  it('one reduced-motion block in globals; raw 0.01ms only in tokens', () => {
    expect(readModule('globals').match(/prefers-reduced-motion/g)).toHaveLength(1);
    for (const m of ['globals', 'navigation', 'storefront', 'shop', 'compare',
      'content', 'orders', 'admin-panel', 'reset', 'editor-style']) {
      expect(readModule(m), m).not.toContain('0.01ms');
    }
    expect(readModule('admin-panel')).toContain('var(--motion-none)');
    expect(readModule('globals')).toContain('animation-duration: var(--motion-none)');
  });
});

describe('bundle url() rebase + resolution (font-present variant loads)', () => {
  const { files } = buildAll(readModule);
  it('rebase: relative resolved, absolute/data/protocol untouched, suffix kept', () => {
    expect(rebaseCssUrls("url('../fonts/x.woff2')", CSS_DIR, BUNDLE_DIR))
      .toBe("url('../../fonts/x.woff2')");
    expect(rebaseCssUrls('url(./img/a.png?v=2#f)', CSS_DIR, BUNDLE_DIR))
      .toBe('url(../img/a.png?v=2#f)');
    for (const u of ['url(data:image/svg+xml,x)', 'url(/abs.png)',
      'url(https://x.test/y.png)', 'url(//cdn.test/y.png)', 'url(#frag)']) {
      expect(rebaseCssUrls(u, CSS_DIR, BUNDLE_DIR)).toBe(u);
    }
  });
  it('every url() in every bundle resolves to an existing or planned path', () => {
    const plannedFont = `${theme}/assets/fonts/vazirmatn/vazirmatn-variable.woff2`;
    let seen = 0;
    for (const [file, css] of files) {
      for (const m of css.matchAll(/url\(\s*['"]?([^'")]+)['"]?\s*\)/g)) {
        seen += 1;
        const resolved = posix.normalize(posix.join(BUNDLE_DIR, m[1].split(/[?#]/)[0]));
        const ok = existsSync(join(root, resolved)) || resolved === plannedFont;
        expect(ok, `${file}: url(${m[1]}) -> ${resolved}`).toBe(true);
        // The font @font-face and the PHP preload must name the same file.
        if (m[1].includes('vazirmatn')) expect(resolved).toBe(plannedFont);
      }
    }
    expect(seen).toBe(9); // one @font-face per font-present bundle
    expect(enqueuePhp).toContain(
      "public const FONT_REL = 'assets/fonts/vazirmatn/vazirmatn-variable.woff2'");
  });
});

// ------------------------------------------------------------- README §7 gate
const faDigits = (s) => s.replace(/[۰-۹]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d));
function readmeCaps() {
  const readme = read('plan/README.md');
  const section = readme.slice(readme.indexOf('## ۷. بودجه'),
    readme.indexOf('## ۸. سیاست'));
  const rows = {};
  for (const line of section.split('\n')) {
    if (!line.startsWith('|') || !line.includes('KB')) continue;
    // Route rows only: | route | LCP | TBT | CLS | JS KB | CSS KB | … |
    const probe = line.split('|');
    if (probe.length < 8 || !probe[5].includes('KB') || !probe[6].includes('KB')) continue;
    const cells = line.split('|').map((c) => c.trim());
    // | route | LCP | TBT | CLS | JS | CSS | notes |
    const kb = (cell) => Number(faDigits(cell).match(/([\d.]+)\s*KB/)[1]) * 1024;
    rows[cells[1]] = { js: kb(cells[5]), css: kb(cells[6]) };
  }
  const pick = (needle) => {
    const key = Object.keys(rows).find((k) => k.includes(needle));
    if (!key) throw new Error(`README §7 row missing: ${needle} in ${Object.keys(rows)}`);
    return rows[key];
  };
  return {
    home: pick('خانه'), shop: pick('فروشگاه'), search: pick('نتیجه جستجو'),
    compare: pick('مقایسه'), content: pick('مجله'), orders: pick('سبد'),
    admin: pick('پنل'),
  };
}
describe('budget caps are read from README §7, not re-typed constants', () => {
  const caps = readmeCaps();
  it('script CSS_CAPS/JS_CAPS equal the governing table (base = strictest row)', () => {
    for (const route of Object.keys(caps)) {
      expect(CSS_CAPS[route], `css ${route}`).toBe(caps[route].css);
      expect(JS_CAPS[route], `js ${route}`).toBe(caps[route].js);
    }
    expect(CSS_CAPS.base).toBe(caps.content.css);
    expect(JS_CAPS.base).toBe(caps.content.js);
  });
  it('delivered bundles (both variants) under README caps', () => {
    for (const route of Object.keys(caps)) {
      for (const font of [true, false]) {
        const file = bundleFileName(route, font);
        const gzip = gzipSync(Buffer.from(read(`${cssDir}/bundles/${file}`)),
          { level: 9 }).length;
        expect(gzip, file).toBeLessThanOrEqual(caps[route].css);
      }
    }
  });
});

// Complete import graph: static from, side-effect, dynamic import(),
// export-from; query strings stripped for file resolution.
// Fix round 4 (C): includeDynamic=false gives the INITIAL graph
// (what a plain panel load downloads); dynamic chunks are
// budgeted separately below, never silently uncounted.
function importGraph(entry, includeDynamic = true) {
  const seen = new Set();
  const walk = (file) => {
    const abs = resolve(root, file);
    if (seen.has(abs)) return;
    seen.add(abs);
    const src = readFileSync(abs, 'utf8')
      .replace(/\/\*[\s\S]*?\*\/|\/\/[^\n]*/g, '');
    const specs = [
      ...src.matchAll(/(?:import|export)[^'"]*?from\s*['"](\.[^'"]+)['"]/g),
      ...src.matchAll(/import\s*['"](\.[^'"]+)['"]/g),
      ...(includeDynamic
        ? [...src.matchAll(/import\s*\(\s*['"](\.[^'"]+)['"]\s*\)/g)] : []),
    ].map((m) => m[1].split('?')[0]);
    for (const spec of specs) walk(join(dirname(file), spec));
  };
  walk(entry);
  return [...seen];
}
const gzipOf = (files) => files.reduce(
  (sum, f) => sum + gzipSync(readFileSync(f), { level: 9 }).length, 0);
// ADR-032: front route caps are measured on delivered (packager-
// minified) bytes; the admin panel session cap stays source-basis
// per README §7, so panel asserts below keep gzipOf.
const gzipOfDelivered = (files) => files.reduce(
  (sum, f) => sum + gzipSync(
    Buffer.from(minifyJsChecked(readFileSync(f, 'utf8'), f)),
    { level: 9 }).length, 0);

describe('JS budget: complete graph, route entries, panel JS', () => {
  const caps = readmeCaps();
  const entries = [...enqueuePhp.matchAll(
    /'(jaamstore-[\w-]+)'\s*=>\s*'(assets\/js\/[^']+)'/g)]
    .map((m) => ({ handle: m[1], path: `${theme}/${m[2]}` }));
  it('module entries are registered and each graph fits its route cap', () => {
    expect(entries.length).toBeGreaterThanOrEqual(1);
    for (const entry of entries) {
      const graph = importGraph(entry.path, false); // first-load static graph; dynamic chunks deferred (phase 6)
      // A route-named entry answers to that route; a shared entry
      // (main) runs everywhere and answers to the strictest front cap.
      const route = Object.keys(caps).find((r) => entry.handle.includes(r));
      const cap = route ? caps[route].js
        : Math.min(...Object.entries(caps)
          .filter(([r]) => r !== 'admin').map(([, c]) => c.js));
      expect(gzipOfDelivered(graph), entry.handle).toBeLessThanOrEqual(cap);
    }
  });
  it('every theme JS file is in an entry graph or the panel budget', () => {
    const accounted = new Set(entries.flatMap((e) => importGraph(e.path)));
    // Fix round 2 (B) split: panel entry graph (panel + shared +
    // timings) + TinyMCE table plugin, and the metabox entry
    // graph (metabox + shared) — each screen downloads one graph,
    // each against the admin §7 cap with real headroom.
    const panel = [...importGraph(`${theme}/assets/js/admin-panel.js`),
      resolve(root, `${theme}/assets/js/tinymce-table.js`)];
    const metabox = importGraph(`${theme}/assets/js/admin-metabox.js`);
    for (const f of [...panel, ...metabox]) accounted.add(f);
    const walkDir = (dir) => readdirSync(join(root, dir), { withFileTypes: true })
      .flatMap((d) => (d.isDirectory() ? walkDir(`${dir}/${d.name}`)
        : d.name.endsWith('.js') ? [`${dir}/${d.name}`] : []));
    for (const file of walkDir(`${theme}/assets/js`)) {
      expect(accounted.has(resolve(root, file)), `unbudgeted JS: ${file}`).toBe(true);
    }
    // Fix round 3: panel ratchet cap-1500 -> cap-100 (assigned
    // panel features consumed the headroom). Fix round 4 (C,
    // seo-perf §10): price/picker/tools split into lazy
    // dynamic-import chunks, so the INITIAL graph (static
    // imports + tinymce) restores the cap-1500 ratchet. Lazy
    // chunks carry their own hard budgets and the session
    // total (initial + every chunk) is asserted against the
    // sum of budgets — lazy is accounted, never free.
    const panelInitial = [
      ...importGraph(`${theme}/assets/js/admin-panel.js`, false),
      resolve(root, `${theme}/assets/js/tinymce-table.js`)];
    expect(gzipOf(panelInitial)).toBeLessThanOrEqual(caps.admin.js - 1500);
    const lazyBudgets = {
      'admin-price.js': 3600,
      'admin-picker.js': 2250,
      'admin-tools.js': 2900, // phase-3 fix D: catalog-health polling
      'timings-admin.js': 400,
      // Fix round 5 (C): chunked-apply continuation chunk,
      // loaded only on apply confirm; measured 1391 gzip.
      'admin-apply.js': 1500,
    };
    let sessionTotal = gzipOf(panelInitial);
    for (const [file, budget] of Object.entries(lazyBudgets)) {
      const size = gzipOf([resolve(root, `${theme}/assets/js/${file}`)]);
      expect(size, `lazy chunk ${file}`).toBeLessThanOrEqual(budget);
      sessionTotal += size;
    }
    // Fixed session cap (audit r6 seo-perf §4): README §7 row
    // 27282 gzip. Previously ratchet + sum-of-chunk-budgets, so
    // every new chunk auto-raised the session ceiling; now a new
    // chunk must fit inside 27282 or §7 changes by ADR.
    expect(sessionTotal).toBeLessThanOrEqual(27282);
    // Every dynamic chunk in the complete graph is budgeted.
    for (const file of panel) {
      const name = file.split('/').pop();
      if (!panelInitial.includes(file)) {
        expect(lazyBudgets, `unbudgeted lazy chunk ${name}`)
          .toHaveProperty(name);
      }
    }
    expect(gzipOf(metabox)).toBeLessThanOrEqual(caps.admin.js - 1500);
    expect(classicPhp).toContain('tinymce-table.js');
  });
  it('imports + preload versioned together; preload conditional on entry', () => {
    const version = read(`${theme}/style.css`).match(/Version:\s*(\S+)/)[1];
    expect(enqueuePhp).toContain(`public const ASSET_VERSION = '${version}'`);
    const main = read(`${theme}/assets/js/main.js`);
    const specs = [...main.matchAll(/from\s*'(\.[^']+)'/g)].map((m) => m[1]);
    expect(specs.length).toBeGreaterThanOrEqual(4);
    for (const spec of specs) expect(spec).toContain(`?ver=${version}`);
    expect(enqueuePhp).toContain("'?ver=' . self::ASSET_VERSION");
    // Preload only while the entry survives the front-scripts filter.
    const preload = enqueuePhp.slice(enqueuePhp.indexOf('function modulePreload'),
      enqueuePhp.indexOf('function registryBlockHandles'));
    expect(preload).toContain("apply_filters('jaamstore_front_scripts'");
    expect(preload).toContain('$entryEnqueued');
    // Fix round 3 integration: entry itself modulepreloaded (same
    // versioned URL), interaction modules fetchpriority=low.
    // Fix round 4: entry preload percent-encodes '+' like WP src.
    expect(preload).toContain("'/assets/js/main.js?ver=' . rawurlencode(self::ASSET_VERSION)");
    expect(preload).toContain('rel="modulepreload" fetchpriority="low"');
    // Preload list = main STATIC graph minus entry
    // (query-stripped). megamenu.js is dynamic-import only
    // (phase-4 fix round 1 lazy desktop load): in the full
    // graph, never preloaded.
    expect(main).toContain("import('./megamenu.js?ver=");
    const preloadBlock = enqueuePhp.match(
      /MODULE_PRELOAD\s*=\s*\[([\s\S]*?)\];/)[1];
    const listed = [...preloadBlock.matchAll(/'(assets\/js\/[^']+)'/g)]
      .map((m) => m[1]).filter((p) => p !== 'assets/js/main.js').sort();
    const graphRel = importGraph(`${theme}/assets/js/main.js`, false)
      .map((f) => f.slice(root.length + 1).replace(`${theme}/`, ''))
      .filter((p) => p !== 'assets/js/main.js').sort();
    expect(listed).toEqual(graphRel);
  });
});

describe('fallback delivery: bundle-only front/admin, complete editor', () => {
  it('front/admin enqueue no per-module CSS when the bundle is missing', () => {
    const front = enqueuePhp.slice(enqueuePhp.indexOf('function front()'));
    expect(front).toContain('? [$bundle, ...self::routeStyles($route, $context)] : []');
    expect(front).not.toContain('cssModulesForRoute($route)');
    expect(enqueuePhp).toContain("do_action('jaamstore_missing_css_bundle', $route, $bundle)");
    expect(enqueuePhp).toContain("do_action('jaamstore_missing_css_bundle', 'admin', $bundle)");
    const admin = enqueuePhp.slice(enqueuePhp.indexOf('function admin('),
      enqueuePhp.indexOf('function fontPreload'));
    expect(admin).not.toContain("assets/css/{$module}.css");
  });
  it('editor fallback loads in both font states, font only when present', () => {
    const editor = classicPhp.slice(classicPhp.indexOf('function editor_style'),
      classicPhp.indexOf('function toolbar_row_two'));
    expect(editor).toContain("Enqueue::bundlePath('editor')");
    // Fix round 3 B cache-busts each editor style via
    // versioned_editor_style() (absolute ?ver=filemtime URL); the
    // 3-file exception contract is unchanged: fonts.css only when the
    // font file is present, tokens + editor-style always.
    expect(editor).toMatch(/fontPresent\(\)[\s\S]*?add_editor_style\(self::versioned_editor_style\('assets\/css\/fonts\.css'\)\)/);
    expect(editor).toContain("add_editor_style(self::versioned_editor_style('assets/css/tokens.css'))");
    expect(editor).toContain("add_editor_style(self::versioned_editor_style('assets/css/editor-style.css'))");
    expect(editor).not.toContain("add_editor_style('assets/css/");
    // No @font-face reachable while the font file is absent.
    expect(readModule('editor-style')).not.toMatch(/^@font-face/m);
    expect(readModule('editor-style').replace(/\/\*[\s\S]*?\*\//g, ''))
      .not.toMatch(/@import[^;]*fonts\.css/);
  });
});

describe('skip-link, disabled variants, aria-busy, CLS reserved boxes', () => {
  it('both templates render skip-link (via header.php) to a focusable #main', () => {
    expect(read(`${theme}/header.php`))
      .toContain('<a class="skip-link" href="#main">');
    for (const tpl of ['index.php', 'woo-classic.php']) {
      const src = read(`${theme}/${tpl}`);
      expect(src, tpl).toContain('get_header()');
      expect(src.indexOf('get_header()'), tpl)
        .toBeLessThan(src.indexOf('<main id="main"'));
      expect(src, tpl).toContain('<main id="main" class="site-main" tabindex="-1">');
    }
  });
  it('dark/yellow disabled get the canon pair; busy has no opacity', () => {
    const rules = bundleRules('shop');
    for (const variant of ['dark', 'yellow']) {
      const btn = el('button', ['button', variant]);
      // :disabled is a state, not a class: match the variant rule text
      // and prove its specificity beats button:disabled.
      const rule = rules.find((r) => r.sel === `.button.${variant}:disabled`);
      expect(rule, variant).toBeTruthy();
      expect(rule.decls.color).toBe('var(--secondary)');
      expect(rule.decls.background).toBe('var(--light)');
      expect(cmpSpec(specificity(rule.sel), specificity('button:disabled')))
        .toBeGreaterThan(0);
      expect(btn.classes).toContain(variant);
    }
    const busy = rules.find((r) => r.sel === ".listing-main[aria-busy='true']");
    expect(busy.decls.opacity).toBeUndefined();
  });
  it('skeleton + logo reserve exact boxes', () => {
    const globals = readModule('globals');
    expect(globals).toMatch(/\.jaam-skeleton \{[^}]*min-height: calc\(var\(--jaam-skeleton-rows/);
    expect(globals).toMatch(/\.jaam-skeleton-row \{[^}]*height: 24px/);
    expect(globals).toMatch(/\.brand-logo \{[^}]*width: 52px;[^}]*height: 47px;[^}]*aspect-ratio: 52 \/ 47/);
    expect(read(`${theme}/template-parts/ui/skeleton.php`))
      .toContain('--jaam-skeleton-rows:');
  });
});

// ------------------------------------------------------------ fake DOM edges
class El {
  constructor(tag = 'div') {
    this.tagName = tag.toUpperCase(); this.children = []; this.dataset = {};
    this._classes = new Set(); this._attrs = {}; this._listeners = {};
    this.hidden = false; this.disabled = false; this.open = false;
    this.isConnected = true; this.parentNode = null; this.id = '';
    this.rect = { left: 0, top: 0, right: 0, bottom: 0, width: 0, height: 0 };
    this.classList = {
      add: (...n) => n.forEach((x) => this._classes.add(x)),
      remove: (...n) => n.forEach((x) => this._classes.delete(x)),
      contains: (n) => this._classes.has(n),
      toggle: (n, force) => {
        const on = force === undefined ? !this._classes.has(n) : Boolean(force);
        if (on) this._classes.add(n); else this._classes.delete(n);
        return on;
      },
    };
    this.style = { setProperty: (k, v) => { this.style[k] = v; } };
  }
  setAttribute(k, v) { this._attrs[k] = String(v); }
  getAttribute(k) { return k in this._attrs ? this._attrs[k] : null; }
  removeAttribute(k) { delete this._attrs[k]; }
  append(...nodes) { nodes.forEach((n) => { n.parentNode = this; this.children.push(n); }); }
  contains(node) { return node === this || this.children.some((c) => c.contains(node)); }
  addEventListener(t, fn) { (this._listeners[t] ||= []).push(fn); }
  removeEventListener(t, fn) {
    this._listeners[t] = (this._listeners[t] || []).filter((f) => f !== fn);
  }
  dispatch(t, event = {}) {
    event.type = t; event.target ??= this;
    event.preventDefault ??= () => { event.defaultPrevented = true; };
    for (const fn of [...(this._listeners[t] || [])]) fn(event);
    return event;
  }
  focus() { this.ownerDocument.activeElement = this; }
  getBoundingClientRect() { return this.rect; }
  showModal() { this.open = true; }
  close() { this.open = false; }
  showPopover() { this._pop = true; }
  hidePopover() { this._pop = false; }
  matches(sel) { return sel === ':popover-open' ? Boolean(this._pop) : false; }
  querySelectorAll(sel) {
    if (sel.includes('button') || sel.includes('a[href]')) {
      return this.children.filter((c) => ['BUTTON', 'A'].includes(c.tagName));
    }
    if (sel.includes('data-tray-toggle')) {
      return this.children.filter((c) => c.getAttribute('data-tray-toggle') !== null);
    }
    return [];
  }
  querySelector(sel) {
    if (sel.startsWith('.')) {
      return this.children.find((c) => c._classes.has(sel.slice(1))) || null;
    }
    if (sel.includes('data-modal-close')) {
      return this.children.find((c) => c.getAttribute('data-modal-close') !== null) || null;
    }
    if (sel.includes('data-initial-focus')) {
      return this.children.find((c) => c.getAttribute('data-initial-focus') !== null) || null;
    }
    return this.querySelectorAll(sel)[0] || null;
  }
}
function makeDoc() {
  const doc = {
    _listeners: {}, activeElement: null,
    addEventListener(t, fn) { (this._listeners[t] ||= []).push(fn); },
    dispatchEvent(e) { (this._listeners[e.type] || []).forEach((f) => f(e)); return true; },
    querySelector: () => null,
    getElementById: () => null,
    createElement: (tag) => { const e = new El(tag); e.ownerDocument = doc; return e; },
  };
  doc.body = new El('body'); doc.body.ownerDocument = doc;
  doc.documentElement = new El('html'); doc.documentElement.clientWidth = 1000;
  doc.activeElement = doc.body;
  return doc;
}
const win250 = {
  innerWidth: 1000,
  matchMedia: () => ({ matches: false }),
  getComputedStyle: () => ({
    getPropertyValue: () => '250ms', display: 'block', visibility: 'visible',
  }),
  CustomEvent: class { constructor(type, init) { this.type = type; this.detail = init?.detail; } },
};
function toastEnv(raf = (cb) => cb()) {
  const doc = makeDoc();
  const element = new El('div'); element.ownerDocument = doc;
  element._classes.add('toast');
  for (const cls of ['toast-message', 'toast-action', 'toast-close']) {
    const c = new El(cls === 'toast-message' ? 'span' : 'button');
    c.ownerDocument = doc; c._classes.add(cls); element.append(c);
  }
  doc.body.append(element);
  const toast = createToast({
    document: doc, window: win250, element,
    timings: { successMs: 1000, errorMinMs: 2000, extensionMs: 500 },
    requestAnimationFrame: raf,
  });
  return { doc, element, toast };
}

describe('toast: measure after text, focus fallback never body', () => {
  afterEach(() => vi.useRealTimers());
  it('relocate re-measures with the message text in place', () => {
    vi.useFakeTimers();
    let rafCb = null;
    const { doc, element, toast } = toastEnv((cb) => { rafCb = cb; });
    const focused = new El('button'); focused.ownerDocument = doc; doc.body.append(focused);
    focused.rect = { left: 0, top: 700, right: 100, bottom: 744, width: 100, height: 44 };
    focused.focus();
    // Empty toast is short and clear of focus; with text it grows over it.
    element.getBoundingClientRect = () => {
      const hasText = element.querySelector('.toast-message').textContent !== '';
      if (element._classes.has('toast--top')) {
        return { left: 0, top: 0, right: 200, bottom: 60, width: 200, height: 60 };
      }
      return hasText
        ? { left: 0, top: 690, right: 200, bottom: 750, width: 200, height: 60 }
        : { left: 0, top: 760, right: 200, bottom: 790, width: 200, height: 30 };
    };
    toast.show('پیام بلند');
    expect(element._classes.has('toast--top')).toBe(false); // empty: clear
    rafCb(); // text lands, then measure
    expect(element.querySelector('.toast-message').textContent).toBe('پیام بلند');
    expect(element._classes.has('toast--top')).toBe(true); // relocated
  });
  it('close with dead returnFocus falls back to #main, not body', () => {
    vi.useFakeTimers();
    const { doc, element, toast } = toastEnv();
    const main = new El('main'); main.ownerDocument = doc; main.id = 'main';
    main.setAttribute('tabindex', '-1'); doc.body.append(main);
    doc.querySelector = (sel) => (sel.includes('#main') ? main : null);
    const opener = new El('button'); opener.ownerDocument = doc; doc.body.append(opener);
    opener.focus();
    doc.dispatchEvent({ type: 'focusin', target: opener });
    toast.show('پیام');
    opener.isConnected = false; opener.disabled = true; // died while toast open
    element.querySelector('.toast-close').focus();
    toast.close();
    expect(doc.activeElement).toBe(main);
  });
  it('spec API shape: type error + action label (keyboard spec contract)', () => {
    const spec = read('tests/e2e/keyboard-fixture.spec.mjs');
    expect(spec).toContain("{ type: 'error', action: { label:");
    expect(spec).not.toContain('actionLabel:');
    expect(spec).not.toContain('{ error: true,');
  });
});

describe('modal: transitionend target, opener vs stack, fallback inert', () => {
  afterEach(() => vi.useRealTimers());
  function dialog(doc) {
    const d = new El('dialog'); d.ownerDocument = doc;
    const b = new El('button'); b.ownerDocument = doc;
    b.setAttribute('data-modal-close', ''); d.append(b);
    const c = new El('button'); c.ownerDocument = doc; d.append(c);
    doc.body.append(d);
    return d;
  }
  it('child transitionend does not finish the close early', () => {
    vi.useFakeTimers();
    const doc = makeDoc(); const d = dialog(doc);
    const m = createModalManager({ document: doc, window: win250 });
    m.open(d); m.close(d);
    d.dispatch('transitionend', { target: d.children[0], propertyName: 'opacity' });
    expect(d.open).toBe(true);
    d.dispatch('transitionend', { target: d, propertyName: 'transform' });
    expect(d.open).toBe(true);
    d.dispatch('transitionend', { target: d, propertyName: 'opacity' });
    expect(d.open).toBe(false);
    expect(m.stack()).toEqual([]);
  });
  it('closing inner dialog keeps focus in the still-open outer dialog', () => {
    const doc = makeDoc(); const outer = dialog(doc); const inner = dialog(doc);
    const opener = new El('button'); opener.ownerDocument = doc; doc.body.append(opener);
    const m = createModalManager({
      document: doc,
      window: { ...win250, getComputedStyle: () => ({ getPropertyValue: () => '0ms' }) },
    });
    m.open(outer, { opener }); m.open(inner, { opener: outer.children[1] });
    inner.children[0].focus();
    m.close(inner);
    expect(outer.contains(doc.activeElement)).toBe(true);
    expect(doc.activeElement).not.toBe(opener);
    m.close(outer);
    expect(doc.activeElement).toBe(opener);
  });
  it('non-dialog fallback inerts the background and restores it', () => {
    const doc = makeDoc();
    const skip = new El('a'); skip.ownerDocument = doc; skip._classes.add('skip-link');
    const main = new El('main'); main.ownerDocument = doc;
    const d = new El('div'); d.ownerDocument = doc;
    const b = new El('button'); b.ownerDocument = doc;
    b.setAttribute('data-modal-close', ''); d.append(b);
    doc.body.append(skip, main, d);
    delete d.showModal; // force fallback path (El.prototype has none to delete; shadow it)
    d.showModal = undefined;
    const m = createModalManager({
      document: doc,
      window: { ...win250, getComputedStyle: () => ({ getPropertyValue: () => '0ms' }) },
    });
    m.open(d);
    expect(skip.getAttribute('inert')).toBe('');
    expect(main.getAttribute('inert')).toBe('');
    expect(d.getAttribute('inert')).toBeNull();
    m.close(d);
    expect(skip.getAttribute('inert')).toBeNull();
    expect(main.getAttribute('inert')).toBeNull();
  });
});

describe('tray: aria-expanded only on a real toggle', () => {
  it('no [data-tray-toggle] = no aria-expanded on the compare button', () => {
    const doc = makeDoc();
    const tray = new El('div'); tray.ownerDocument = doc; tray.id = 'jaam-tray';
    tray.offsetHeight = 60; tray.setAttribute('aria-expanded', 'true');
    const compare = new El('button'); compare.ownerDocument = doc;
    tray.append(compare);
    const bars = createBarsCoordinator({
      document: doc, window: win250, bars: { tray },
    });
    bars.setTrayPreferred(true);
    expect(tray.getAttribute('aria-expanded')).toBeNull();
    expect(compare.getAttribute('aria-expanded')).toBeNull();
    expect(compare.getAttribute('aria-controls')).toBeNull();
  });
});
