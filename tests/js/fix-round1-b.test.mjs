// Fix round 1 agent B gates: real delivered CSS bundles under README §7
// caps, JS budget + modulepreload graph, font-404 guard, contrast
// residuals per rule, complete 44px canon rows, modal/toast/bars edges,
// crumbs/skip contracts, motion canon, allocation evidence, LCP sample.
import { describe, it, expect, vi, afterEach } from 'vitest';
import { readFileSync, existsSync } from 'node:fs';
import { gzipSync } from 'node:zlib';
import { join, dirname, resolve } from 'node:path';
import {
  buildAll, minifyCss, modulesForRoute, bundleFileName,
  CSS_CAPS, JS_CAPS, ALLOCATIONS, allocationEvidence, gzipSize,
} from '../../scripts/build-css-bundles.mjs';
import { minifyJsChecked } from '../../scripts/js-minify-measure.mjs';
import { createModalManager } from '../../wp-content/themes/jaamstore/assets/js/ui/modal.js';
import { createToast } from '../../wp-content/themes/jaamstore/assets/js/ui/toast.js';
import { createBarsCoordinator } from '../../wp-content/themes/jaamstore/assets/js/ui/bars.js';

const root = process.cwd();
const read = (p) => readFileSync(join(root, p), 'utf8');
const cssDir = 'wp-content/themes/jaamstore/assets/css';
const readModule = (m) => readFileSync(join(root, cssDir, `${m}.css`), 'utf8');
const fontPresent = existsSync(join(root,
  'wp-content/themes/jaamstore/assets/fonts/vazirmatn/vazirmatn-variable.woff2'));
const enqueuePhp = read('wp-content/themes/jaamstore/inc/Setup/Enqueue.php');

describe('CSS bundle pipeline: delivered file under route cap (T23)', () => {
  const { files, manifest } = buildAll(readModule);
  it('committed bundles are byte-identical to a fresh deterministic build', () => {
    for (const [file, css] of files) {
      expect(read(`${cssDir}/bundles/${file}`), file).toBe(css);
    }
    expect(JSON.parse(read(`${cssDir}/bundles/bundle-manifest.json`))).toEqual(manifest);
    const again = buildAll(readModule);
    expect([...again.files.values()]).toEqual([...files.values()]);
  });
  it.each(Object.keys(CSS_CAPS))('%s: BOTH font variants gzip <= cap', (route) => {
    for (const font of [true, false]) {
      const file = bundleFileName(route, font);
      const delivered = read(`${cssDir}/bundles/${file}`); // actual file
      expect(gzipSync(Buffer.from(delivered), { level: 9 }).length, file)
        .toBeLessThanOrEqual(CSS_CAPS[route]);
      expect(manifest.bundles[file].gzip).toBe(gzipSize(delivered));
    }
  });
  it('delivered variant matches font presence; nofont has no @font-face', () => {
    for (const route of [...Object.keys(CSS_CAPS), 'editor']) {
      const delivered = read(`${cssDir}/bundles/${bundleFileName(route, fontPresent)}`);
      if (fontPresent) expect(delivered.match(/@font-face/g)).toHaveLength(1);
      else expect(delivered).not.toContain('@font-face');
      expect(read(`${cssDir}/bundles/${bundleFileName(route, false)}`))
        .not.toContain('vazirmatn-variable.woff2');
      expect(read(`${cssDir}/bundles/${bundleFileName(route, true)}`)
        .match(/@font-face/g)).toHaveLength(1);
    }
  });
  it('cascade order preserved; search bundle = shop bundle', () => {
    const home = files.get('bundle-home.css');
    expect(home.indexOf('--yellow:')).toBeLessThan(home.indexOf('.button{'));
    expect(home.indexOf('@font-face')).toBeLessThan(home.indexOf('--yellow:'));
    expect(files.get('bundle-search.css')).toBe(files.get('bundle-shop.css'));
    expect(modulesForRoute('search')).toEqual(
      ['fonts', 'tokens', 'reset', 'globals', 'navigation', 'shop', 'product-card']); // +card (phase 5 E)
    expect(modulesForRoute('home', { fontPresent: false })).not.toContain('fonts');
  });
  it('minifier keeps calc/media/string semantics', () => {
    const out = minifyCss(`/* c */ .a { width: calc(100% - 32px); content: 'a  b'; }
      @media (max-width: 959px) and (min-width: 651px) { .a > .b { color: red; } }`);
    expect(out).toContain('calc(100% - 32px)');
    expect(out).toContain("'a  b'");
    expect(out).toContain('@media (max-width:959px) and (min-width:651px)');
    expect(files.get('bundle-home.css')).toContain('calc(100% - 32px)');
  });
  it('allocations asserted incl. tokens 2600 / card 1024, reproducible', () => {
    const ev = allocationEvidence(readModule);
    expect(ev).toEqual(manifest.allocations);
    expect(ev.fonts).toBeLessThanOrEqual(ALLOCATIONS.fonts);
    expect(ev.tokens).toBeLessThanOrEqual(ALLOCATIONS.tokens);
    expect(ev.card).toBeLessThanOrEqual(ALLOCATIONS.card);
    expect(ev.reset).toBeLessThanOrEqual(ALLOCATIONS.reset);
    expect(ev.coreTokens).toBeGreaterThan(0);
    expect(ev.minifiedTokens).toBeLessThan(ev.tokens);
  });
  it('Enqueue consumes bundle + fallback + font guard + search route', () => {
    expect(enqueuePhp).toContain("'search' => ['shop', 'product-card']");
    expect(enqueuePhp).toContain('is_search()');
    expect(enqueuePhp).toContain('bundlePath($route)');
    expect(enqueuePhp).toContain('jaamstore-bundle-');
    // Fix round 2 (A): bundle-only delivery — the per-module fallback
    // summed over the §7 caps, so a missing bundle enqueues no theme CSS.
    expect(enqueuePhp).toContain('? [$bundle, ...self::routeStyles($route, $context)] : []');
    expect(enqueuePhp).toContain('jaamstore_missing_css_bundle');
    expect(enqueuePhp).toMatch(/fontPresent\(\)[\s\S]*?is_readable/);
    expect(enqueuePhp).toMatch(/fontPreload[\s\S]*?fontPresent/);
    expect(read('wp-content/themes/jaamstore/inc/Setup/ClassicMode.php'))
      .toContain("Enqueue::bundlePath('editor')");
    const matrix = read('plan/01-phase-1-foundation-and-design-system/02-typography-tokens-and-css-pipeline.md');
    expect(matrix).toContain('fonts + tokens + admin-panel');
    expect(matrix).toContain('نتیجه جستجو');
  });
});

describe('JS budget + modulepreload waterfall (README §7)', () => {
  function importGraph(entry) {
    const seen = new Set();
    const walk = (file) => {
      const abs = resolve(root, file);
      if (seen.has(abs)) return;
      seen.add(abs);
      // Complete graph (fix round 2 A): static/side-effect/dynamic
      // imports, ?ver= query stripped for file resolution.
      const src = readFileSync(abs, 'utf8').replace(/\/\*[\s\S]*?\*\//g, '');
      const specs = [
        ...src.matchAll(/(?:import|export)[^'"]*?from\s*['"](\.[^'"]+)['"]/g),
        ...src.matchAll(/import\s*['"](\.[^'"]+)['"]/g),
        ...src.matchAll(/import\s*\(\s*['"](\.[^'"]+)['"]\s*\)/g),
      ].map((m) => m[1].split('?')[0]);
      for (const spec of specs) walk(join(dirname(file), spec));
    };
    walk(entry);
    return [...seen];
  }
  const graph = importGraph('wp-content/themes/jaamstore/assets/js/main.js');
  // ADR-032: caps unchanged; measured on delivered bytes — the
  // release packager minifies every shipped JS (parse-gated), so
  // source comments/indentation are never delivered. Per-file gzip
  // of the minified graph, same caps.
  const total = graph.reduce((sum, f) =>
    sum + gzipSync(Buffer.from(minifyJsChecked(readFileSync(f, 'utf8'), f)),
      { level: 9 }).length, 0);
  it.each(Object.keys(JS_CAPS))('%s route JS graph gzip <= cap', (route) => {
    expect(total).toBeLessThanOrEqual(JS_CAPS[route]);
  });
  it('modulepreload list = STATIC import graph minus entry, printed in head', () => {
    // Phase 5 E: Enqueue also names route entries; the preload
    // list is the MODULE_PRELOAD block only.
    const preloadBlock = enqueuePhp.match(
      /MODULE_PRELOAD\s*=\s*\[([\s\S]*?)\];/)[1];
    const listed = [...preloadBlock.matchAll(/'(assets\/js\/[^']+)'/g)]
      .map((m) => m[1]).filter((p) => p !== 'assets/js/main.js');
    // megamenu.js (fix round 1) + header-search.js (phase-4 fix
    // round 2) are dynamic-import only: budgeted in the
    // complete graph above, deliberately NOT modulepreloaded.
    const graphRel = graph.map((f) => f.slice(root.length + 1)
      .replace('wp-content/themes/jaamstore/', ''))
      .filter((p) => p !== 'assets/js/main.js'
        && p !== 'assets/js/megamenu.js'
        && p !== 'assets/js/header-search.js').sort();
    expect([...listed].sort()).toEqual(graphRel);
    expect(enqueuePhp).toContain("add_action('wp_head', [self::class, 'modulePreload'], 2)");
    expect(enqueuePhp).toContain('rel="modulepreload"');
    expect(enqueuePhp).toContain("'strategy' => 'defer'");
  });
});

// --- CSS rule parsing helpers (per-rule, not existence-only) ---
const allCss = ['globals', 'navigation', 'storefront', 'shop', 'compare',
  'content', 'orders', 'admin-panel', 'reset', 'editor-style']
  .map((m) => readModule(m)).join('\n');
const rules = [...allCss.replace(/\/\*[\s\S]*?\*\//g, '')
  .matchAll(/([^{}]+)\{([^{}]*)\}/g)]
  .map((m) => ({ sel: m[1].trim(), body: m[2] }));
const rulesFor = (sel) => rules.filter((r) =>
  r.sel.split(',').map((s) => s.trim()).includes(sel));

describe('contrast residuals per rule (01/02 §4.2)', () => {
  it('EVERY ::placeholder rule is --secondary (no specificity override)', () => {
    const ph = rules.filter((r) => r.sel.includes('::placeholder') && /color:/.test(r.body));
    expect(ph.length).toBeGreaterThanOrEqual(3);
    for (const r of ph) expect(r.body, r.sel).toMatch(/color:\s*var\(--secondary\)/);
  });
  it('menu/family/kbd small text is --secondary', () => {
    for (const sel of ['.menu-column a small', '.family-links small', '.search-field kbd']) {
      const found = rulesFor(sel);
      expect(found.length, sel).toBeGreaterThan(0);
      const colored = found.filter((r) => /color:/.test(r.body));
      expect(colored.length, sel).toBeGreaterThan(0);
      for (const r of colored) expect(r.body, sel).toMatch(/color:\s*var\(--secondary\)/);
    }
  });
  it('disabled canon: secondary on light, no opacity anywhere on :disabled', () => {
    const dis = rules.filter((r) => r.sel.includes(':disabled') && !r.sel.includes(':not'));
    expect(dis.length).toBeGreaterThanOrEqual(3);
    for (const r of dis) expect(r.body, r.sel).not.toMatch(/opacity:/);
    expect(rulesFor('button:disabled')[0].body)
      .toMatch(/color:\s*var\(--secondary\)[\s\S]*background:\s*var\(--light\)/);
  });
  it('--motion-none canon is 0.01ms in token + doc', () => {
    expect(readModule('tokens')).toContain('--motion-none: 0.01ms;');
    expect(readModule('tokens')).not.toContain('--motion-none: 0ms');
  });
});

describe('44px canon table complete (01/02 §4.2.1.5)', () => {
  const height44 = ['.all-link', '.text-action', '.search-pills a',
    '.menu-column a', '.footer-grid a', '.crumbs a', '.crumbs-item',
    '.button', '.icon-button', '.toast-action', '.toast-close',
    '.modal-close', '.search-all', '.family-links a', '.back-top',
    '.skip-link', '.pagination a', '.pagination button'];
  it.each(height44)('%s has min-height:44px in some rule', (sel) => {
    expect(rulesFor(sel).some((r) => /min-height:\s*44px/.test(r.body)), sel).toBe(true);
  });
  it.each(['.pagination a', '.pagination button', '.icon-button',
    '.toast-action', '.modal-close'])('%s has min-width:44px', (sel) => {
    expect(rulesFor(sel).some((r) => /min-width:\s*44px/.test(r.body)), sel).toBe(true);
  });
  it('toast bottom comes from --jaam-*-h bar vars at every breakpoint', () => {
    const toast = rulesFor('.toast').map((r) => r.body).join('\n');
    expect(toast).not.toMatch(/bottom:[^;]*--nav-height/);
    expect(toast.match(/--jaam-bottom-nav-h/g).length).toBeGreaterThanOrEqual(2);
    expect(toast).toContain('--jaam-sticky-buy-h');
    expect(toast).toContain('--jaam-tray-h');
  });
  it('crumbs deep trail: middles hide on mobile, current wraps not ellipsizes', () => {
    const g = readModule('globals');
    expect(g).toContain('.crumbs > span:not(:last-child):not(:nth-last-child(2))');
    // Closure H (WCAG 1.4.12): ellipsis + overflow:hidden clipped
    // breadcrumb text under forced spacing (real e2e red, mobile).
    // The trail wraps instead; no crumbs rule may clip its text.
    expect(g).toMatch(/\.crumbs \{[^}]*flex-wrap: wrap/);
    expect(g).not.toMatch(/\.crumbs[^{]*\{[^}]*overflow: hidden/);
    expect(g).not.toMatch(/\.crumbs[^{]*\{[^}]*text-overflow: ellipsis/);
    expect(g).not.toMatch(/\.crumbs \{[^}]*white-space: nowrap/);
    expect(g).toMatch(/\.crumbs > span:last-child > span \{[^}]*overflow-wrap: anywhere/);
    expect(g).toMatch(/\.crumbs a,\s*\.crumbs-item \{[^}]*min-height: 44px[^}]*overflow-wrap: anywhere/);
  });
  it('mobile body end padding clears the whole bar stack (T42)', () => {
    const g = readModule('globals');
    // Closure H: padding-bottom was var(--nav-height) (66px) while the
    // nav+sticky-buy stack is taller, so the end-of-page link stayed
    // under the sticky-buy bar on real Tab traversal (e2e red).
    const mobile = g.slice(g.indexOf('@media (max-width: 959px)'));
    expect(mobile).toMatch(/body \{[^}]*padding-bottom: var\(--scroll-pad-bottom\)/);
    expect(mobile).not.toMatch(/body \{[^}]*padding-bottom: var\(--nav-height\)/);
  });
});

describe('crumbs + skip-link contracts (PHP source)', () => {
  const crumbs = read('wp-content/themes/jaamstore/template-parts/ui/crumbs.php');
  it('empty items dropped before aria-current; intermediate no-url is plain', () => {
    expect(crumbs).toContain("'' !== $jaam_label");
    expect(crumbs).toMatch(/\$jaam_i === \$jaam_last[\s\S]*?aria-current="page"/);
    expect(crumbs).not.toMatch(/\$jaam_last \|\| '' === \$jaam_url/);
    expect(crumbs).toContain('class="crumbs-item"');
  });
  it('skip-link rendered to #main with canonical class', () => {
    // Phase-4 integration: skip-link lives in header.php; templates
    // pull it via get_header() before their #main.
    const header = read('wp-content/themes/jaamstore/header.php');
    expect(header).toContain('<a class="skip-link" href="#main">');
    const index = read('wp-content/themes/jaamstore/index.php');
    expect(index).toContain('get_header()');
    expect(index.indexOf('get_header()')).toBeLessThan(index.indexOf('<main id="main"'));
    expect(index).toContain('<main id="main"');
    expect(readModule('globals')).toContain('.skip-link {');
  });
  it('LCP markup contract sample present, one fetchpriority', () => {
    const doc = read('plan/01-phase-1-foundation-and-design-system/02-typography-tokens-and-css-pipeline.md');
    const sample = doc.slice(doc.indexOf('نمونه مارکاپ قرارداد LCP'));
    expect(sample.match(/fetchpriority="high"/g)).toHaveLength(2); // prose + sample img
    expect(sample).toContain('studio-1920.webp 1920w');
    expect(sample).toContain('width="1920" height="764"');
    expect(sample).toContain('loading="lazy" decoding="async"');
    const deriv = read('plan/phase1-execution/step2-derivatives.txt');
    expect(deriv).not.toContain('wp-content/themes/jaamstore/assets/images');
    expect(deriv).toContain('assets/images/store/studio-1920.webp');
  });
});

// --- Minimal fake DOM for modal/toast/bars behavior ---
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
      return this.children.filter((c) => c.getAttribute('data-tray-toggle') !== null
        || c.tagName === 'BUTTON');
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
    createElement: (tag) => { const el = new El(tag); el.ownerDocument = doc; return el; },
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

describe('modal stale stack + CSS-hidden focusables', () => {
  afterEach(() => vi.useRealTimers());
  function dialog(doc, buttons = 2) {
    const d = new El('dialog'); d.ownerDocument = doc;
    for (let i = 0; i < buttons; i++) {
      const b = new El('button'); b.ownerDocument = doc;
      if (i === 0) b.setAttribute('data-modal-close', '');
      d.append(b);
    }
    doc.body.append(d);
    return d;
  }
  it('simultaneous closes splice by identity, stack empties', () => {
    vi.useFakeTimers();
    const doc = makeDoc();
    const a = dialog(doc); const b = dialog(doc);
    const m = createModalManager({ document: doc, window: win250 });
    m.open(a); m.open(b);
    m.close(a); m.close(b); // both inside the 250ms transition window
    vi.advanceTimersByTime(400);
    expect(m.stack()).toEqual([]);
    expect(a.open).toBe(false); expect(b.open).toBe(false);
    expect(doc.body.style.overflow).toBe('');
  });
  it('Tab skips CSS-hidden focusable (checkVisibility false)', () => {
    const doc = makeDoc();
    const d = dialog(doc, 3);
    d.children[2].checkVisibility = () => false; // hidden last button
    const m = createModalManager({
      document: doc,
      window: { ...win250, getComputedStyle: () => ({ getPropertyValue: () => '0ms' }) },
    });
    m.open(d);
    d.children[1].focus(); // last VISIBLE
    const ev = d.dispatch('keydown', { key: 'Tab', shiftKey: false });
    expect(ev.defaultPrevented).toBe(true);
    expect(doc.activeElement).toBe(d.children[0]); // wraps, never hidden
  });
});

describe('toast focus return + relocate re-measure', () => {
  afterEach(() => vi.useRealTimers());
  function toastEnv() {
    const doc = makeDoc();
    const el = new El('div'); el.ownerDocument = doc; el._classes.add('toast');
    for (const cls of ['toast-message', 'toast-action', 'toast-close']) {
      const c = new El(cls === 'toast-message' ? 'span' : 'button');
      c.ownerDocument = doc; c._classes.add(cls); el.append(c);
    }
    doc.body.append(el);
    const toast = createToast({
      document: doc, window: win250, element: el,
      timings: { successMs: 1000, errorMinMs: 2000, extensionMs: 500 },
      requestAnimationFrame: (cb) => cb(),
    });
    return { doc, el, toast };
  }
  it('close with focus inside returns focus to pre-toast element', () => {
    vi.useFakeTimers();
    const { doc, el, toast } = toastEnv();
    const opener = new El('button'); opener.ownerDocument = doc; doc.body.append(opener);
    opener.focus();
    doc.dispatchEvent({ type: 'focusin', target: opener });
    toast.show('پیام');
    el.querySelector('.toast-close').focus();
    toast.close();
    expect(doc.activeElement).toBe(opener);
  });
  it('relocate measures default corner even if left at --top', () => {
    vi.useFakeTimers();
    const { doc, el, toast } = toastEnv();
    const focused = new El('button'); focused.ownerDocument = doc; doc.body.append(focused);
    focused.rect = { left: 0, top: 700, right: 100, bottom: 744, width: 100, height: 44 };
    focused.focus();
    // Toast rect depends on corner: bottom overlaps focused, top clear.
    el.getBoundingClientRect = () => (el._classes.has('toast--top')
      ? { left: 0, top: 0, right: 200, bottom: 60, width: 200, height: 60 }
      : { left: 0, top: 690, right: 200, bottom: 750, width: 200, height: 60 });
    toast.show('یک');
    expect(el._classes.has('toast--top')).toBe(true);
    // Focus moves to top area; second show must re-measure default and
    // return to bottom instead of staying --top over the focused el.
    focused.rect = { left: 0, top: 0, right: 100, bottom: 44, width: 100, height: 44 };
    toast.show('دو');
    expect(el._classes.has('toast--top')).toBe(false);
  });
});

describe('tray aria-expanded on controlling button', () => {
  it('container never carries it; toggle gets expanded + controls', () => {
    const doc = makeDoc();
    const tray = new El('div'); tray.ownerDocument = doc; tray.id = 'jaam-tray';
    tray.offsetHeight = 60; tray.setAttribute('aria-expanded', 'true');
    const toggle = new El('button'); toggle.ownerDocument = doc;
    toggle.setAttribute('data-tray-toggle', '');
    tray.append(toggle);
    const sticky = new El('div'); sticky.offsetHeight = 0;
    const bars = createBarsCoordinator({
      document: doc, window: win250, bars: { tray, stickyBuy: sticky },
    });
    bars.setTrayPreferred(true);
    expect(tray.getAttribute('aria-expanded')).toBeNull();
    expect(toggle.getAttribute('aria-expanded')).toBe('true');
    expect(toggle.getAttribute('aria-controls')).toBe('jaam-tray');
    sticky.offsetHeight = 56; // capsule beside sticky buy
    bars.update();
    expect(toggle.getAttribute('aria-expanded')).toBe('false');
    expect(tray._classes.has('is-capsule')).toBe(true);
  });
});
