// Fix round 3 agent A gates (audit-round-3 ux-ui / qa / merchant):
// seven sub-44px selectors (list 46 -> 53 in fix-round2-a), header
// search focus-within, focus rings >=3:1, disabled hover contrast,
// skip-link + #main[tabindex=-1] on EVERY front template (incl. the
// Woo shop archive path), single h1 + excerpt listing, toast/modal/
// tray micro-edges, error toast icon, admin reduced-motion, and the
// five sub-4.5 tokens' real pairs (icon-only or unused, never text).
import { describe, it, expect, vi, afterEach } from 'vitest';
import { readFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';
import { createModalManager } from '../../wp-content/themes/jaamstore/assets/js/ui/modal.js';
import { createToast } from '../../wp-content/themes/jaamstore/assets/js/ui/toast.js';
import { createBarsCoordinator } from '../../wp-content/themes/jaamstore/assets/js/ui/bars.js';

const root = process.cwd();
const read = (p) => readFileSync(join(root, p), 'utf8');
const theme = 'wp-content/themes/jaamstore';
const cssDir = `${theme}/assets/css`;
const readModule = (m) => readFileSync(join(root, cssDir, `${m}.css`), 'utf8');
const MODULES = ['globals', 'navigation', 'storefront', 'shop', 'compare',
  'content', 'orders', 'admin-panel', 'reset', 'editor-style'];

// ------------------------------------------------------------- contrast
const tokens = Object.fromEntries(
  [...readModule('tokens').matchAll(/(--[\w-]+):\s*(#[0-9a-fA-F]{3,8});/g)]
    .map((m) => [m[1], m[2]]));
function luminance(hex) {
  let h = hex.slice(1);
  if (h.length === 3) h = [...h].map((c) => c + c).join('');
  const [r, g, b] = [0, 2, 4].map((i) => parseInt(h.slice(i, i + 2), 16) / 255)
    .map((c) => (c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4));
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}
function contrast(a, b) {
  const [x, y] = [luminance(a), luminance(b)];
  return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
}
const tokenContrast = (fg, bg) => contrast(tokens[fg], tokens[bg]);

// Rule bodies by exact selector text (comments stripped).
function ruleBody(module, selector) {
  const css = readModule(module).replace(/\/\*[\s\S]*?\*\//g, '');
  const at = css.indexOf(`${selector} {`);
  if (at === -1) return null;
  return css.slice(at, css.indexOf('}', at));
}

describe('44px list extended 46 -> 53 -> 55 (audits r3/r4 UX §1)', () => {
  it('fix-round2-a TARGETS holds exactly 55 cascade targets', () => {
    const src = read('tests/js/fix-round2-a.test.mjs');
    const list = src.slice(src.indexOf('const TARGETS = ['), src.indexOf('];', src.indexOf('const TARGETS = [')));
    expect(list.match(/^\s*\['/gm)).toHaveLength(55);
    for (const label of ['filter-top button', 'service-navigation link',
      'filter-toggle', 'mega-heading link', 'picker-form select',
      'read-sidebar nav link', 'amount-inputs label', 'tray-remove',
      'product-card add-button']) {
      expect(list).toContain(`['${label}'`);
    }
  });
  it('each of the seven selectors carries min-height: 44px', () => {
    expect(ruleBody('shop', '.filter-top button')).toContain('min-height: 44px');
    expect(ruleBody('content', '.service-navigation a')).toContain('min-height: 44px');
    expect(ruleBody('shop', '.filter-toggle')).toContain('min-height: 44px');
    expect(ruleBody('navigation', '.mega-heading > a')).toContain('min-height: 44px');
    expect(readModule('shop')).toMatch(/\.picker-form select \{[^}]*min-height: 44px/);
    expect(ruleBody('content', '.read-sidebar nav a')).toContain('min-height: 44px');
    expect(ruleBody('shop', '.amount-inputs label')).toContain('min-height: 44px');
  });
});

describe('focus visibility: search-field + rings >= 3:1 (audit r3 UX §4)', () => {
  it('.search-field:focus-within ring exists and beats outline:none trap', () => {
    const body = ruleBody('navigation', '.search-field:focus-within');
    expect(body).toBeTruthy();
    expect(body).toContain('border-color: var(--focus)');
    expect(body).toContain('box-shadow: 0 0 0 3px var(--focus)');
    // Ring contrast on both backgrounds the field sits on.
    expect(tokenContrast('--focus', '--white')).toBeGreaterThanOrEqual(3);
    expect(tokenContrast('--focus', '--light')).toBeGreaterThanOrEqual(3);
  });
  it('amount / form-panel / input-search rings use --focus, old weak tokens gone', () => {
    expect(ruleBody('shop', '.amount-inputs label:focus-within'))
      .toContain('border-color: var(--focus)');
    expect(ruleBody('orders', '.form-panel :is(input, textarea):focus'))
      .toContain('border-color: var(--focus)');
    expect(ruleBody('globals', '.input-search:focus-within'))
      .toContain('border-color: var(--focus)');
    for (const m of MODULES) {
      const css = readModule(m).replace(/\/\*[\s\S]*?\*\//g, '');
      // 2.29:1 / 1.99:1 / 2.21:1 focus borders must not return.
      expect(css, m).not.toMatch(/border-color: var\(--c-(c9a900|d6b600|d2aa00)\)/);
    }
  });
});

describe('disabled hover never reduces contrast (audit r3 UX §2)', () => {
  it('every .button variant hover excludes :disabled', () => {
    const globals = readModule('globals').replace(/\/\*[\s\S]*?\*\//g, '');
    for (const variant of ['dark', 'yellow', 'outline']) {
      expect(globals).toContain(`.button.${variant}:not(:disabled):hover`);
      expect(globals).not.toContain(`.button.${variant}:hover`);
    }
    expect(globals).toContain('.button:not(:disabled):hover');
    expect(globals).not.toMatch(/^\.button:hover \{/m);
    // add-button: later :disabled:hover override restores canon bg.
    expect(ruleBody('globals', '.product-card .add-button:disabled:hover'))
      .toContain('background: var(--light)');
  });
  it('outline disabled gets the canon pair; resting pair >= 4.5:1', () => {
    const body = ruleBody('globals', '.button.outline:disabled');
    expect(body).toContain('color: var(--secondary)');
    expect(body).toContain('background: var(--light)');
    expect(tokenContrast('--secondary', '--light')).toBeGreaterThanOrEqual(4.5);
  });
});

describe('skip-link + focusable #main on EVERY front template (audit r3 QA)', () => {
  // Discover, do not enumerate: any full-document template in the theme
  // root or woocommerce/ overrides must carry the contract. A future
  // template without it turns this red instead of shipping (the shop
  // archive escaped exactly this way).
  // Phase-4 integration: the document head + skip-link live in
  // header.php; front templates are discovered by get_header()
  // (a future template without it escapes the shell and this
  // discovery expectation turns red instead of shipping).
  const candidates = [
    ...readdirSync(join(root, theme)).filter((f) => f.endsWith('.php'))
      .map((f) => `${theme}/${f}`),
    ...readdirSync(join(root, theme, 'woocommerce')).filter((f) => f.endsWith('.php'))
      .map((f) => `${theme}/woocommerce/${f}`),
  ].filter((p) => read(p).includes('get_header()'));
  it('discovery includes index, woo-classic and the Woo shop path', () => {
    for (const tpl of ['index.php', 'woo-classic.php',
      'woocommerce/archive-product.php', 'woocommerce/single-product.php']) {
      expect(candidates).toContain(`${theme}/${tpl}`);
    }
    const header = read(`${theme}/header.php`);
    expect(header).toContain('<!DOCTYPE html>');
    expect(header).toContain('<a class="skip-link" href="#main">');
    expect(header).toContain('viewport-fit=cover');
  });
  it.each(candidates)('%s renders skip-link (header) to #main[tabindex=-1]', (tpl) => {
    const src = read(tpl);
    // Extra page class allowed (home-wrap/single-product);
    // single-product also has a mutually-exclusive degrade
    // branch main (returns before the real one renders).
    expect(src).toMatch(/<main id="main" class="site-main[^"]*" tabindex="-1">/);
    expect(src.match(/<main id="main"/g).length)
      .toBeLessThanOrEqual(tpl.endsWith('single-product.php') ? 2 : 1);
    // Header (skip-link) before main, so it is first focusable.
    expect(src.indexOf('get_header()')).toBeLessThan(src.indexOf('<main id="main"'));
    // Footer shell before wp_footer, never double-closed.
    expect(src.indexOf('get_footer()')).toBeGreaterThan(-1);
    expect(src.indexOf('get_footer()')).toBeLessThan(src.indexOf('wp_footer()'));
  });
});

describe('index.php: single h1, excerpt in listing (audit r3 SEO)', () => {
  const src = read(`${theme}/index.php`);
  it('listing branch: h2 titles + the_excerpt, no the_content', () => {
    expect(src).toContain('is_singular()');
    expect(src).toContain('<h2><a href="<?php the_permalink(); ?>">');
    expect(src).toContain('the_excerpt()');
    // the_content appears once, inside the singular branch only.
    expect(src.match(/the_content\(\)/g)).toHaveLength(1);
    expect(src.indexOf('the_content()')).toBeLessThan(src.indexOf('the_excerpt()'));
    expect(src.slice(src.indexOf('the_content()'), src.indexOf('the_excerpt()')))
      .toContain('<?php else : ?>');
  });
  it('exactly one h1 source per branch (page title or post title)', () => {
    expect(src.match(/<h1><\?php/g)).toHaveLength(2); // non-singular + singular, exclusive
    expect(src).toContain('get_the_archive_title()');
    expect(src).toContain('get_search_query()');
  });
});

describe('five sub-4.5 tokens: real pairs are icon-only or unused', () => {
  // G1 row 5 tokens. Verified per usage (audit r3 UX §2): two have no
  // var() consumer at all, three colour icons only (>=3:1 non-text).
  // None may colour text; a new text usage turns this red.
  const usages = [];
  for (const m of MODULES) {
    const css = readModule(m).replace(/\/\*[\s\S]*?\*\//g, '');
    for (const rule of css.matchAll(/([^{}]+)\{([^{}]*)\}/g)) {
      for (const v of rule[2].matchAll(/var\((--c-(?:737882|747985|797e88|97730a|e04458))\)/g)) {
        usages.push({ module: m, selector: rule[1].trim(), token: v[1] });
      }
    }
  }
  it('--c-747985 and --c-797e88 have zero consumers (documented for G1)', () => {
    expect(usages.filter((u) => u.token === '--c-747985')).toEqual([]);
    expect(usages.filter((u) => u.token === '--c-797e88')).toEqual([]);
  });
  it('the other three colour icons only, each >= 3:1 on its real background', () => {
    expect(usages.map((u) => u.token).sort())
      .toEqual(['--c-737882', '--c-97730a', '--c-e04458']);
    for (const u of usages) {
      expect(u.selector, `${u.module} ${u.selector}`)
        .toMatch(/svg|favorite-action/);
    }
    // .search-pills svg on --c-f6f7f9 (hover --cream); comparison-key
    // svg on white; favorite-action on --c-fff2f4.
    expect(tokenContrast('--c-737882', '--c-f6f7f9')).toBeGreaterThanOrEqual(3);
    expect(tokenContrast('--c-737882', '--cream')).toBeGreaterThanOrEqual(3);
    expect(tokenContrast('--c-97730a', '--white')).toBeGreaterThanOrEqual(3);
    expect(tokenContrast('--c-e04458', '--c-fff2f4')).toBeGreaterThanOrEqual(3);
  });
});

describe('admin reduced-motion + error toast icon (audit r3 UX §3/§4)', () => {
  it('admin block matches globals: iteration-count 1', () => {
    const admin = readModule('admin-panel');
    const block = admin.slice(admin.indexOf('prefers-reduced-motion'));
    expect(block).toContain('animation-iteration-count: 1 !important');
    expect(block).toContain('animation-duration: var(--motion-none) !important');
  });
  it('toast template renders both icons; CSS swaps on .toast--error', () => {
    const tpl = read(`${theme}/template-parts/ui/toast.php`);
    expect(tpl).toContain("Icons::get('check', 18, ['class' => 'toast-icon toast-icon--success'])");
    expect(tpl).toContain("Icons::get('info', 18, ['class' => 'toast-icon toast-icon--error'])");
    expect(ruleBody('globals', '.toast .toast-icon--error')).toContain('display: none');
    expect(ruleBody('globals', '.toast--error .toast-icon--error')).toContain('display: block');
    expect(ruleBody('globals', '.toast--error .toast-icon--success')).toContain('display: none');
  });
});

// ------------------------------------------------------------ fake DOM
class El {
  constructor(tag = 'div') {
    this.tagName = tag.toUpperCase(); this.children = []; this.dataset = {};
    this._classes = new Set(); this._attrs = {}; this._listeners = {};
    this.hidden = false; this.disabled = false; this.open = false;
    this.isConnected = true; this.parentNode = null; this.id = '';
    this.offsetHeight = 0; this._display = 'block';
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
  focus() { this.ownerDocument.activeElement = this; }
  showModal() { this.open = true; }
  close() { this.open = false; }
  showPopover() { this._pop = true; }
  hidePopover() { this._pop = false; }
  matches(sel) { return sel === ':popover-open' ? Boolean(this._pop) : false; }
  descendants() { return this.children.flatMap((c) => [c, ...c.descendants()]); }
  querySelectorAll(sel) {
    if (sel.includes('button') || sel.includes('a[href]')) {
      return this.descendants().filter((c) => ['BUTTON', 'A'].includes(c.tagName));
    }
    return [];
  }
  querySelector(sel) {
    if (sel.startsWith('.')) {
      return this.descendants().find((c) => c._classes.has(sel.slice(1))) || null;
    }
    if (sel.includes('data-modal-close')) {
      return this.descendants().find((c) => c.getAttribute('data-modal-close') !== null) || null;
    }
    if (sel.includes('data-tray-toggle')) {
      return this.descendants().find((c) => c.getAttribute('data-tray-toggle') !== null) || null;
    }
    return null;
  }
}
function makeDoc() {
  const doc = {
    _listeners: {}, activeElement: null, _bySelector: {},
    addEventListener(t, fn) { (this._listeners[t] ||= []).push(fn); },
    dispatchEvent(e) { (this._listeners[e.type] || []).forEach((f) => f(e)); return true; },
    querySelector(sel) { return this._bySelector[sel] || null; },
    getElementById: () => null,
    createElement: (tag) => { const e = new El(tag); e.ownerDocument = doc; return e; },
  };
  doc.body = new El('body'); doc.body.ownerDocument = doc;
  doc.documentElement = new El('html'); doc.documentElement.clientWidth = 1000;
  doc.activeElement = doc.body;
  return doc;
}
const win0 = {
  innerWidth: 1000,
  matchMedia: () => ({ matches: false }),
  getComputedStyle: (el) => ({
    getPropertyValue: () => '0ms',
    display: el?._display || 'block', visibility: 'visible',
  }),
  CustomEvent: class { constructor(type, init) { this.type = type; this.detail = init?.detail; } },
};
const mk = (doc, tag, cls) => {
  const e = new El(tag); e.ownerDocument = doc;
  if (cls) e._classes.add(cls);
  return e;
};

describe('toast focus fallback: #main before skip-link (audit r3 UX §4)', () => {
  afterEach(() => vi.useRealTimers());
  it('dead returnFocus lands on #main even though skip-link is earlier in DOM', () => {
    vi.useFakeTimers();
    const doc = makeDoc();
    const skip = mk(doc, 'a', 'skip-link');
    const main = mk(doc, 'main'); main.id = 'main'; main.setAttribute('tabindex', '-1');
    doc.body.append(skip, main); // skip-link first, like real templates
    doc._bySelector = { '#main': main, main, '.skip-link': skip };
    const element = mk(doc, 'div', 'toast');
    for (const cls of ['toast-message', 'toast-action', 'toast-close']) {
      element.append(mk(doc, cls === 'toast-message' ? 'span' : 'button', cls));
    }
    doc.body.append(element);
    const toast = createToast({
      document: doc, window: win0, element,
      timings: { successMs: 1000, errorMinMs: 2000, extensionMs: 500 },
      requestAnimationFrame: (cb) => cb(),
    });
    const opener = mk(doc, 'button'); doc.body.append(opener);
    opener.focus();
    doc.dispatchEvent({ type: 'focusin', target: opener });
    toast.show('پیام');
    opener.isConnected = false; opener.disabled = true;
    element.querySelector('.toast-close').focus();
    toast.close();
    expect(doc.activeElement).toBe(main);
    // Source guard: the DOM-order selector list must not return.
    expect(read(`${theme}/assets/js/ui/toast.js`))
      .not.toContain("querySelector?.('#main, main, .skip-link')");
  });
});

describe('modal: CSS-hidden opener falls back to #main (audit r3 UX §4)', () => {
  it('close does not focus a display:none opener', () => {
    const doc = makeDoc();
    const main = mk(doc, 'main'); main.id = 'main'; main.setAttribute('tabindex', '-1');
    doc.body.append(main);
    doc._bySelector = { '#main': main, main };
    const opener = mk(doc, 'button'); doc.body.append(opener);
    const dialog = mk(doc, 'dialog');
    const closeBtn = mk(doc, 'button'); closeBtn.setAttribute('data-modal-close', '');
    dialog.append(closeBtn, mk(doc, 'button'));
    doc.body.append(dialog);
    const m = createModalManager({ document: doc, window: win0 });
    m.open(dialog, { opener });
    opener._display = 'none'; // hidden while the modal was open
    m.close(dialog);
    expect(doc.activeElement).toBe(main);
  });
  it('visible opener still receives focus back', () => {
    const doc = makeDoc();
    const opener = mk(doc, 'button'); doc.body.append(opener);
    const dialog = mk(doc, 'dialog');
    const closeBtn = mk(doc, 'button'); closeBtn.setAttribute('data-modal-close', '');
    dialog.append(closeBtn, mk(doc, 'button'));
    doc.body.append(dialog);
    const m = createModalManager({ document: doc, window: win0 });
    m.open(dialog, { opener });
    m.close(dialog);
    expect(doc.activeElement).toBe(opener);
  });
});

describe('tray capsule: focus rescued from display:none parts (audit r3 UX §4)', () => {
  it('capsule transition moves focus to the visible compare button', () => {
    const doc = makeDoc();
    const tray = mk(doc, 'div', 'compare-tray'); tray.id = 'jaam-tray';
    tray.offsetHeight = 60;
    const products = mk(doc, 'div', 'tray-products');
    const remove = mk(doc, 'button', 'tray-remove');
    const inner = mk(doc, 'div', 'tray-inner');
    const compare = mk(doc, 'button', 'button');
    products.append(mk(doc, 'button'));
    inner.append(compare);
    tray.append(products, remove, inner);
    doc.body.append(tray);
    const sticky = mk(doc, 'div'); sticky.offsetHeight = 56;
    const bars = createBarsCoordinator({
      document: doc, window: win0, bars: { tray, stickyBuy: sticky },
    });
    remove.focus(); // focus inside a part the capsule hides
    bars.update();
    expect(tray.classList.contains('is-capsule')).toBe(true);
    expect(doc.activeElement).toBe(compare);
  });
  it('focus outside the hidden parts is left alone', () => {
    const doc = makeDoc();
    const tray = mk(doc, 'div', 'compare-tray'); tray.offsetHeight = 60;
    const inner = mk(doc, 'div', 'tray-inner');
    const compare = mk(doc, 'button', 'button');
    inner.append(compare); tray.append(inner); doc.body.append(tray);
    const sticky = mk(doc, 'div'); sticky.offsetHeight = 56;
    const bars = createBarsCoordinator({
      document: doc, window: win0, bars: { tray, stickyBuy: sticky },
    });
    compare.focus();
    bars.update();
    expect(doc.activeElement).toBe(compare);
  });
});
