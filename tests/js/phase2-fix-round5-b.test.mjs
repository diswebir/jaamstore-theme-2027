// Phase 2 fix round 5 (B): toast pause/focus-return, announcer
// re-read, focal readonly/coordinates/empty-axis, migration
// confirm/busy/focus, lazy chunk busy/export-guard/retry,
// picker searching/stale/blur/ArrowDown. Fake DOM mirrors r4.
import { describe, expect, it } from 'vitest';
import { readFileSync } from 'node:fs';
import { initPanel } from '../../wp-content/themes/jaamstore/assets/js/admin-panel.js';
import { createItemSearch } from '../../wp-content/themes/jaamstore/assets/js/admin-picker.js';

// --- fake DOM -------------------------------------------------------
function matchCompound(el, compound) {
  const not = compound.match(/:not\(\[([^\]]+)\]\)/);
  if (not && el.hasAttribute(not[1])) return false;
  const rest = compound.replace(/:not\([^)]+\)/g, '');
  const tag = rest.match(/^[a-zA-Z][\w-]*/);
  if (tag && el.tagName !== tag[0].toUpperCase()) return false;
  const idMatch = rest.match(/#([\w-]+)/);
  if (idMatch && el.id !== idMatch[1]) return false;
  for (const m of rest.matchAll(/\.([\w-]+)/g)) {
    if (!el.classList.contains(m[1])) return false;
  }
  for (const m of rest.matchAll(/\[([\w-]+)(\$|\^)?(?:="([^"]*)")?\]/g)) {
    if (!el.hasAttribute(m[1])) return false;
    if (m[3] !== undefined) {
      const actual = el.getAttribute(m[1]);
      if (m[2] === '$' && !actual.endsWith(m[3])) return false;
      if (m[2] === '^' && !actual.startsWith(m[3])) return false;
      if (!m[2] && actual !== m[3]) return false;
    }
  }
  return true;
}
function matchChain(el, parts) {
  if (!matchCompound(el, parts[parts.length - 1])) return false;
  let node = el.parentNode;
  for (let i = parts.length - 2; i >= 0; i -= 1) {
    while (node && !matchCompound(node, parts[i])) node = node.parentNode;
    if (!node) return false;
    node = node.parentNode;
  }
  return true;
}
function queryAll(scope, selector) {
  const chains = selector.split(',').map((s) => s.trim().split(/\s+/));
  const out = [];
  const walk = (el) => {
    for (const child of el.children) {
      if (chains.some((parts) => matchChain(child, parts))) out.push(child);
      walk(child);
    }
  };
  walk(scope);
  return out;
}

class FakeEl {
  constructor(tag, doc) {
    this.tagName = tag.toUpperCase();
    this.ownerDocument = doc;
    this.children = [];
    this.parentNode = null;
    this._attrs = new Map();
    this._classes = new Set();
    this._listeners = {};
    this.style = {};
    this.hidden = false;
    this.disabled = false;
    this.value = '';
    this._text = '';
    this.files = [];
    this.dataset = {};
    this.checked = false;
    this.selectedIndex = 0;
    this.placeholder = '';
    this.classList = {
      add: (...n) => n.forEach((c) => this._classes.add(c)),
      remove: (...n) => n.forEach((c) => this._classes.delete(c)),
      contains: (c) => this._classes.has(c),
      toggle: (c, force) => {
        const on = force === undefined ? !this._classes.has(c) : Boolean(force);
        if (on) this._classes.add(c); else this._classes.delete(c);
        return on;
      },
    };
  }
  get parentElement() { return this.parentNode; }
  get type() { return this._attrs.get('type') ?? ''; }
  set type(v) { this._attrs.set('type', String(v)); }
  get htmlFor() { return this._attrs.get('for') ?? ''; }
  set htmlFor(v) { this._attrs.set('for', String(v)); }
  get previousElementSibling() {
    if (!this.parentNode) return null;
    const i = this.parentNode.children.indexOf(this);
    return i > 0 ? this.parentNode.children[i - 1] : null;
  }
  after(node) {
    const parent = this.parentNode;
    const i = parent.children.indexOf(this);
    if (node.parentNode) node.remove();
    node.parentNode = parent;
    parent.children.splice(i + 1, 0, node);
  }
  get className() { return [...this._classes].join(' '); }
  set className(v) { this._classes = new Set(String(v).split(/\s+/).filter(Boolean)); }
  get id() { return this._attrs.get('id') ?? ''; }
  set id(v) { this._attrs.set('id', String(v)); }
  get name() { return this._attrs.get('name') ?? ''; }
  set name(v) { this._attrs.set('name', String(v)); }
  get textContent() {
    return this._text + this.children.map((c) => c.textContent).join('');
  }
  set textContent(v) { this._text = String(v); this.children = []; }
  set innerHTML(v) { if (v === '') { this.children = []; this._text = ''; } }
  get innerHTML() { return this._text; }
  setAttribute(n, v) { this._attrs.set(n, String(v)); }
  getAttribute(n) { return this._attrs.has(n) ? this._attrs.get(n) : null; }
  hasAttribute(n) { return this._attrs.has(n); }
  removeAttribute(n) { this._attrs.delete(n); }
  appendChild(child) {
    if (child.parentNode) child.remove();
    child.parentNode = this;
    this.children.push(child);
    return child;
  }
  append(...nodes) { nodes.forEach((n) => { if (typeof n !== 'string') this.appendChild(n); }); }
  insertBefore(node, ref) {
    if (node.parentNode) node.remove();
    node.parentNode = this;
    this.children.splice(this.children.indexOf(ref), 0, node);
    return node;
  }
  remove() {
    if (this.parentNode) {
      const i = this.parentNode.children.indexOf(this);
      if (i >= 0) this.parentNode.children.splice(i, 1);
      this.parentNode = null;
    }
  }
  cloneNode() {
    const copy = new FakeEl(this.tagName, this.ownerDocument);
    copy._attrs = new Map(this._attrs);
    copy._classes = new Set(this._classes);
    copy._text = this._text;
    copy.value = this.value;
    // Browser cloneNode(true) clones <template> content too
    // (fix-round-2 integration: cloned nested repeater).
    if (this.content) copy.content = this.content.cloneNode();
    this.children.forEach((c) => copy.appendChild(c.cloneNode()));
    return copy;
  }
  closest(selector) {
    let node = this;
    while (node) {
      if (matchCompound(node, selector)) return node;
      node = node.parentNode;
    }
    return null;
  }
  querySelectorAll(selector) { return queryAll(this, selector); }
  querySelector(selector) { return queryAll(this, selector)[0] ?? null; }
  addEventListener(type, fn) { (this._listeners[type] ??= []).push(fn); }
  dispatch(type, event = {}) {
    // Real bubbling (fix round 2): delegated root/doc listeners
    // must receive events dispatched on descendants, like a browser.
    const ev = {
      target: this, currentTarget: this, preventDefault() { this.defaultPrevented = true; },
      ...event,
    };
    const chain = [];
    let node = ev.target;
    while (node) { chain.push(node); node = node.parentNode; }
    const calls = [];
    for (const el of chain) {
      ev.currentTarget = el;
      for (const fn of el._listeners?.[type] ?? []) calls.push(fn(ev));
    }
    for (const fn of this.ownerDocument?._listeners?.[type] ?? []) calls.push(fn(ev));
    return Promise.all(calls);
  }
  focus() { this.ownerDocument.activeElement = this; }
  contains(other) {
    let node = other;
    while (node) { if (node === this) return true; node = node.parentNode; }
    return false;
  }
  getBoundingClientRect() { return this._rect ?? { left: 0, top: 0, width: 0, height: 0 }; }
  scrollIntoView() {}
  dispatchEvent() { return true; }
  submit() { this._submitted = true; }
  showModal() { this.open = true; }
  close() { this.open = false; }
}

function el(doc, tag, attrs = {}, children = []) {
  const node = new FakeEl(tag, doc);
  for (const [k, v] of Object.entries(attrs)) {
    node.setAttribute(k, v);
    if (k === 'class') node.className = v;
  }
  children.forEach((c) => node.appendChild(c));
  return node;
}

class FakeFormData {
  constructor(form) {
    this._entries = form?._entries ? [...form._entries] : [];
  }
  append(k, v) { this._entries.push([k, v]); }
  set(k, v) { this._entries = this._entries.filter(([n]) => n !== k);
    this._entries.push([k, v]); }
  entries() { return this._entries[Symbol.iterator](); }
}
const tick = () => new Promise((r) => { setTimeout(r, 0); });

function buildRoot({ hash = '', fetchImpl } = {}) {
  const doc = {
    activeElement: null, _listeners: {},
    createElement: (tag) => new FakeEl(tag, doc),
    querySelector: (s) => queryAll(docRoot, s)[0] ?? null,
    getElementById: (id) => queryAll(docRoot, `[id="${id}"]`)[0] ?? null,
    addEventListener: (type, fn) => { (doc._listeners[type] ??= []).push(fn); },
  };
  const docRoot = new FakeEl('body', doc);
  const link = (tab) => el(doc, 'a', { 'data-jaam-tab-link': tab });
  const section = (tab, children = []) => el(doc, 'section',
    { 'data-jaam-tab-panel': tab, 'data-jaam-tab-label': tab }, children);
  const toast = el(doc, 'div', { 'data-jaam-toast': '' });
  toast.hidden = true;
  const root = el(doc, 'div', { 'data-jaam-panel': '' }, [toast]);
  docRoot.appendChild(root);
  const timers = []; const calls = []; const cleared = []; let timerSeq = 0;
  const win = {
    jaamPanel: { nonce: 'n1', ajaxUrl: '/ajax', revisionToken: 't0', strings: {} },
    location: { hash, origin: 'https://example.test', reload: () => {} },
    history: { replaceState: (a, b, url) => { win._hash = url; } },
    confirm: () => true, FormData: FakeFormData,
    Event: class { constructor(type, opts) { this.type = type; this.opts = opts; } },
    setTimeout: (fn, ms) => { const id = ++timerSeq; timers.push({ fn, ms, id }); return id; },
    clearTimeout: (id) => { cleared.push(id); },
    addEventListener: () => {},
    fetch: async (url, opts) => {
      calls.push({ url, entries: opts.body?._entries ?? [] });
      return fetchImpl ? fetchImpl(opts) : { ok: true, status: 200,
        json: async () => ({ success: true, data: {} }) };
    },
  };
  return { doc, win, root, toast, link, section, calls,
    cleared,
    flushTimers: async () => {
      while (timers.length) {
        const t = timers.shift();
        if (!cleared.includes(t.id)) await t.fn();
      }
    } };
}


const read = (name) => readFileSync(
  `wp-content/themes/jaamstore/assets/js/${name}`, 'utf8');

describe('fix round 5 B: toast pause/focus + announcer re-read', () => {
  it('mouseleave does not re-arm under keyboard focus; close returns focus', async () => {
    const p = buildRoot({
      fetchImpl: async () => ({ ok: false, status: 500,
        json: async () => ({ success: false, data: { message: 'خطا' } }) }),
    });
    const text = el(p.doc, 'span', { 'data-jaam-toast-text': '' });
    const close = el(p.doc, 'button', { 'data-jaam-toast-close': '' });
    p.toast.append(text, close);
    const announcer = el(p.doc, 'p', { 'data-jaam-announcer': '' });
    const loadBtn = el(p.doc, 'button', { 'data-jaam-lazy-tab-load': 'home' });
    const placeholder = el(p.doc, 'div', { 'data-jaam-lazy-tab': 'home' },
      [el(p.doc, 'p', { role: 'status' }), loadBtn]);
    p.root.append(announcer, p.link('identity'), p.link('home'),
      p.section('identity'), p.section('home', [placeholder]));
    initPanel(p.doc, p.win);
    loadBtn.focus();
    await loadBtn.dispatch('click');
    await tick(); await tick();
    expect(p.toast.hidden).toBe(false);
    // Focus inside toast, then mouse leaves: no re-arm, toast
    // survives flushing every timer.
    close.focus();
    await p.toast.dispatch('focusin');
    await p.toast.dispatch('mouseenter');
    await p.toast.dispatch('mouseleave');
    await p.flushTimers();
    expect(p.toast.hidden).toBe(false);
    // Close returns focus to where the user was (loadBtn).
    await close.dispatch('click');
    expect(p.toast.hidden).toBe(true);
    expect(p.doc.activeElement).toBe(loadBtn);
  });

  it('identical announce clears then restores (re-read)', async () => {
    const p = buildRoot();
    const announcer = el(p.doc, 'p', { 'data-jaam-announcer': '' });
    const wrap = el(p.doc, 'div', { 'data-jaam-image-field': '' });
    const img = el(p.doc, 'img', { 'data-jaam-image-preview': '' });
    img._rect = { left: 0, top: 0, width: 100, height: 100 };
    const marker = el(p.doc, 'span', { 'data-jaam-focal-marker': '' });
    const fx = el(p.doc, 'input', { 'data-jaam-focal-axis': 'focal_x' });
    const fy = el(p.doc, 'input', { 'data-jaam-focal-axis': 'focal_y' });
    fx.value = '50'; fy.value = '50';
    const controls = el(p.doc, 'div', { 'data-jaam-focal-controls': '' }, [fx, fy]);
    wrap.append(img, marker, controls);
    p.root.append(announcer, p.link('identity'),
      p.section('identity', [wrap]));
    initPanel(p.doc, p.win);
    await img.dispatch('click', { clientX: 30, clientY: 70 });
    expect(announcer.textContent).toContain('افقی ۳۰، عمودی ۷۰');
    expect(fx.value).toBe('30');
    // Same coordinates again: cleared synchronously, restored
    // after the tick so AT re-reads it.
    await img.dispatch('click', { clientX: 30, clientY: 70 });
    expect(announcer.textContent).toBe('');
    await p.flushTimers();
    expect(announcer.textContent).toContain('افقی ۳۰، عمودی ۷۰');
    // Empty axis: marker does not jump to 0.
    marker.style.left = '30%';
    fx.value = '';
    await fx.dispatch('input');
    expect(marker.style.left).toBe('30%');
  });

  it('readonly focal field is never mutated by tap', async () => {
    const p = buildRoot();
    const announcer = el(p.doc, 'p', { 'data-jaam-announcer': '' });
    const wrap = el(p.doc, 'div', { 'data-jaam-image-field': '' });
    const img = el(p.doc, 'img', { 'data-jaam-image-preview': '' });
    img._rect = { left: 0, top: 0, width: 100, height: 100 };
    const fx = el(p.doc, 'input',
      { 'data-jaam-focal-axis': 'focal_x', readonly: '' });
    const fy = el(p.doc, 'input',
      { 'data-jaam-focal-axis': 'focal_y', readonly: '' });
    fx.value = '50'; fy.value = '50';
    wrap.append(img, fx, fy);
    p.root.append(announcer, p.link('identity'),
      p.section('identity', [wrap]));
    initPanel(p.doc, p.win);
    await img.dispatch('click', { clientX: 10, clientY: 10 });
    expect(fx.value).toBe('50');
    expect(fy.value).toBe('50');
    expect(announcer.textContent).toContain('فقط خواندنی');
  });
});

const confirmDialog = (doc) => el(doc, 'dialog', { 'data-jaam-confirm': '' }, [
  el(doc, 'h2', { 'data-jaam-confirm-title': '' }),
  el(doc, 'p', { 'data-jaam-confirm-message': '' }),
  el(doc, 'button', { 'data-jaam-confirm-ok': '' }),
  el(doc, 'button', { 'data-jaam-confirm-cancel': '' }),
]);

describe('fix round 5 B: migration banner confirm/busy/focus', () => {
  it('confirm first, busy during post, focus to heading after (r6)', async () => {
    const p = buildRoot();
    const announcer = el(p.doc, 'p', { 'data-jaam-announcer': '' });
    const search = el(p.doc, 'input',
      { id: 'jaam-settings-search', 'data-jaam-settings-search': '' });
    const heading = el(p.doc, 'h1',
      { 'data-jaam-panel-heading': '', tabindex: '-1' });
    const banner = el(p.doc, 'div', {
      'data-jaam-migration-banner': '', 'data-jaam-migration-unknown': '1',
      'data-jaam-migration-confirm': 'برای همیشه پاک می‌شوند. مطمئنید؟',
    });
    const btn = el(p.doc, 'button', { 'data-jaam-migration-dismiss': '' });
    banner.appendChild(btn);
    const dialog = confirmDialog(p.doc);
    p.root.append(announcer, heading, banner, search, dialog, p.link('identity'),
      p.section('identity'));
    initPanel(p.doc, p.win);
    btn.focus();
    const pending = btn.dispatch('click');
    await tick();
    expect(dialog.querySelector('[data-jaam-confirm-message]').textContent)
      .toContain('برای همیشه پاک می‌شوند');
    await dialog.querySelector('[data-jaam-confirm-ok]').dispatch('click');
    await pending; await tick();
    expect(banner.hidden).toBe(true);
    expect(p.doc.activeElement).toBe(heading);
    expect(btn.disabled).toBe(false);
    expect(p.calls.some((c) => c.entries.some(
      ([k, v]) => k === 'action' && v === 'jaam_panel_dismiss_migration'))).toBe(true);
  });

  it('declined confirm keeps banner and focus on button', async () => {
    const p = buildRoot();
    const banner = el(p.doc, 'div', {
      'data-jaam-migration-banner': '', 'data-jaam-migration-unknown': '1',
      'data-jaam-migration-confirm': 'مطمئنید؟',
    });
    const btn = el(p.doc, 'button', { 'data-jaam-migration-dismiss': '' });
    banner.appendChild(btn);
    const dialog = confirmDialog(p.doc);
    p.root.append(banner, dialog, p.link('identity'), p.section('identity'));
    initPanel(p.doc, p.win);
    btn.focus();
    const pending = btn.dispatch('click');
    await tick();
    await dialog.querySelector('[data-jaam-confirm-cancel]').dispatch('click');
    await pending; await tick();
    expect(banner.hidden).toBe(false);
    expect(p.doc.activeElement).toBe(btn);
    expect(p.calls.length).toBe(0);
  });
});

describe('fix round 5 B: lazy chunk states (source contracts)', () => {
  it('tools busy/export guard/retry, price+picker busy, draft guard', () => {
    const panel = read('admin-panel.js');
    expect(panel).toContain("'[data-jaam-tools-control]'");
    expect(panel).toContain('setToolsBusy(true)');
    expect(panel).toContain("closest?.('[data-jaam-export-form]')");
    expect(panel).toContain('requestSubmit');
    expect(panel).toContain('ابزارها بارگذاری نشد');
    expect(panel).toContain('ویرایشگر قیمت بارگذاری نشد');
    expect(panel).toContain('جستجوی محصول بارگذاری نشد');
    expect(panel).toContain('if (!apply || apply.disabled) return;');
    expect(panel).toContain("input.setAttribute('aria-busy', 'true')");
    const price = read('admin-price.js');
    expect(price).toContain("apply.removeAttribute('aria-busy')");
  });

  it('picker searching/stale/blur/ArrowDown reopen', () => {
    const picker = read('admin-picker.js');
    expect(picker).toContain('در حال جستجو…');
    expect(picker).toContain('!items.includes(item)');
    expect(picker).toContain("'focusout'");
    expect(picker).toContain('results.hidden\n        && items.length && !searching');
    expect(picker).toContain("'mousedown'");
  });

  it('metabox focal readonly/coordinates/empty/controls', () => {
    const metabox = read('admin-metabox.js');
    expect(metabox).toContain('فقط خواندنی');
    expect(metabox).toContain('افقی ${toFaDigits(x)}، عمودی ${toFaDigits(y)}');
    expect(metabox).toContain("'' === String(axis.value).trim()");
    expect(metabox).toContain('[data-jaam-focal-controls]');
  });
});

describe('fix round 5 B: picker DOM states', () => {
  it('searching closes stale, blur closes, ArrowDown reopens', async () => {
    const p = buildRoot();
    const input = el(p.doc, 'input', { 'data-jaam-item-search': 'product' });
    p.root.append(p.link('identity'), p.section('identity', [input]));
    const post = async () => ({ ok: true, data: { items: [
      { id: 1, title: 'گوشی یک' }, { id: 2, title: 'گوشی دو' }] } });
    createItemSearch({ doc: p.doc, win: p.win, post })(input);
    const search = p.root.querySelector('[role="combobox"]');
    const results = p.root.querySelector('[role="listbox"]');
    const note = p.root.querySelector('[role="status"]');
    search.value = 'گوشی';
    await search.dispatch('input');
    expect(note.textContent).toBe('در حال جستجو…');
    expect(results.hidden).toBe(true);
    expect(search.getAttribute('aria-busy')).toBe('true');
    await p.flushTimers(); await tick();
    expect(results.hidden).toBe(false);
    expect(search.getAttribute('aria-expanded')).toBe('true');
    const stale = results.children[0];
    // New query: stale list closes and stale click is inert.
    search.value = 'گوشی تازه';
    await search.dispatch('input');
    expect(results.hidden).toBe(true);
    await stale.dispatch('click');
    expect(input.value).toBe('');
    await p.flushTimers(); await tick();
    expect(results.hidden).toBe(false);
    // Blur closes; ArrowDown reopens with results.
    await search.dispatch('focusout', { relatedTarget: null });
    expect(results.hidden).toBe(true);
    expect(search.getAttribute('aria-expanded')).toBe('false');
    await search.dispatch('keydown', { key: 'ArrowDown' });
    expect(results.hidden).toBe(false);
    expect(search.getAttribute('aria-expanded')).toBe('true');
  });
});
