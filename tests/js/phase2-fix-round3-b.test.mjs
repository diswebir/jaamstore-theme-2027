// Phase 2 fix round 3 (B): panel JS — readonly repeater guard,
// draft autosave honesty + checked-only labels + percent restore
// + no focus/tab steal, lazy tabs, lazy studio gallery, icon
// visual preview. Fake DOM mirrors phase2-panel-dom harness.
import { describe, expect, it } from 'vitest';
import { readFileSync } from 'node:fs';
import { initPanel } from '../../wp-content/themes/jaamstore/assets/js/admin-panel.js';
// Fix round 4 (C): warm the lazy-chunk module cache so the
// panel's dynamic import() resolves in microtasks in tests.
await import('../../wp-content/themes/jaamstore/assets/js/admin-price.js');
await import('../../wp-content/themes/jaamstore/assets/js/admin-picker.js');
await import('../../wp-content/themes/jaamstore/assets/js/admin-tools.js');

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
// Fix round 4 (C): price/picker/tools are lazy chunks; flush their dynamic import before asserting.
const flushChunks = async () => { for (let i = 0; i < 6; i += 1) await new Promise((r) => { setTimeout(r, 0); }); };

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
  const timers = []; const calls = [];
  const win = {
    jaamPanel: { nonce: 'n1', ajaxUrl: '/ajax', revisionToken: 't0', strings: {} },
    location: { hash, origin: 'https://example.test', reload: () => {} },
    history: { replaceState: (a, b, url) => { win._hash = url; } },
    confirm: () => true, FormData: FakeFormData,
    Event: class { constructor(type, opts) { this.type = type; this.opts = opts; } },
    setTimeout: (fn, ms) => { timers.push({ fn, ms }); return timers.length; },
    clearTimeout: () => {},
    addEventListener: () => {},
    fetch: async (url, opts) => {
      calls.push({ url, entries: opts.body?._entries ?? [] });
      return fetchImpl ? fetchImpl(opts) : { ok: true, status: 200,
        json: async () => ({ success: true, data: {} }) };
    },
  };
  return { doc, win, root, toast, link, section, calls,
    flushTimers: async () => { while (timers.length) await timers.shift().fn(); } };
}

describe('fix round 3 B: readonly repeater', () => {
  it('reindex + click guard keep readonly repeater readonly', async () => {
    const p = buildRoot();
    const mkItem = (i) => el(p.doc, 'div', { 'data-jaam-repeater-item': '' }, [
      el(p.doc, 'legend', { 'data-jaam-repeater-legend': '' }),
      el(p.doc, 'div', { class: 'jaam-repeater-tools' }, [
        el(p.doc, 'button', { 'data-jaam-repeater-drag': '', 'data-jaam-readonly': '1' }),
        el(p.doc, 'button', { 'data-jaam-repeater-up': '', 'data-jaam-readonly': '1' }),
        el(p.doc, 'button', { 'data-jaam-repeater-down': '', 'data-jaam-readonly': '1' }),
        el(p.doc, 'button', { 'data-jaam-repeater-remove': '', 'data-jaam-readonly': '1' }),
      ]),
      el(p.doc, 'input', { name: `fields[notification_recipients][${i}][email]` }),
    ]);
    const items = el(p.doc, 'div', { 'data-jaam-repeater-items': '' }, [mkItem(0), mkItem(1)]);
    const add = el(p.doc, 'button',
      { 'data-jaam-repeater-add': '', 'data-jaam-readonly': '1' });
    const repeater = el(p.doc, 'div', {
      'data-jaam-repeater': '', 'data-jaam-readonly': '1',
      'data-jaam-max-items': '5', 'data-jaam-repeater-label': 'گیرنده',
    }, [items, el(p.doc, 'span', { 'data-jaam-repeater-counter': '' }), add]);
    p.root.appendChild(p.link('identity'));
    p.root.appendChild(p.section('identity',
      [el(p.doc, 'form', { 'data-jaam-tab-form': 'identity' }, [repeater])]));
    initPanel(p.doc, p.win);
    await flushChunks();
    // Init reindex must NOT re-enable add/up/down.
    expect(add.disabled).toBe(true);
    const ups = repeater.querySelectorAll('[data-jaam-repeater-up]');
    const downs = repeater.querySelectorAll('[data-jaam-repeater-down]');
    expect(ups.every((b) => b.disabled)).toBe(true);
    expect(downs.every((b) => b.disabled)).toBe(true);
    // Click guard: remove/add do nothing.
    await repeater.querySelector('[data-jaam-repeater-remove]').dispatch('click');
    await add.dispatch('click');
    expect(items.children.length).toBe(2);
  });
});

function pricePanel(fetchImpl, extra = []) {
  const p = buildRoot({ fetchImpl });
  const box = (id) => {
    const b = el(p.doc, 'input',
      { type: 'checkbox', 'data-jaam-price-select': '', value: String(id) });
    b.value = String(id);
    return b;
  };
  const input = (name, value) => {
    const i = el(p.doc, 'input', { name }); i.value = value; return i;
  };
  const status = el(p.doc, 'p', { 'data-jaam-price-draft-status': '' });
  const form = el(p.doc, 'form', {
    'data-jaam-price-form': '', 'data-jaam-draft-nonce': 'dn',
    'data-jaam-draft-url': '/draft',
  }, [
    el(p.doc, 'span', { 'data-jaam-price-selected-count': '' }),
    box(11), box(12),
    input('jaam_regular[11]', '100'), input('jaam_regular[12]', '200'),
    input('jaam_percent_regular', ''), input('jaam_percent_sale', ''),
  ]);
  form._entries = [['jaam_regular[11]', '90']];
  p.root.appendChild(p.link('shop'));
  p.root.appendChild(p.section('shop', [form, status, ...extra]));
  return { ...p, form, status,
    boxes: form.querySelectorAll('[data-jaam-price-select]'),
    regular: (id) => form.querySelector(`[name="jaam_regular[${id}]"]`) };
}

describe('fix round 3 B: draft autosave honesty', () => {
  it('HTTP failure never claims saved; checked rows only labeled', async () => {
    const p = pricePanel(async () => ({ ok: false, status: 500,
      json: async () => ({ success: false, data: { code: 'draft_save_failed' } }) }));
    initPanel(p.doc, p.win);
    await flushChunks();
    p.boxes[0].checked = true;
    p.regular(11).value = '90';
    p.regular(12).value = '150'; // edited but unchecked
    await p.form.dispatch('input');
    await p.flushTimers(); await tick();
    expect(p.status.textContent).toContain('انجام نشد');
    expect(p.status.textContent).not.toContain('ذخیره شد؛');
    expect(p.status.textContent).toContain('در پیش‌نویس نیست');
    const sent = Object.fromEntries(p.calls[0].entries);
    expect(sent.jaam_draft_autosave).toBe('1');
  });

  it('success labels only checked count + unchecked warning', async () => {
    const p = pricePanel(async () => ({ ok: true, status: 200,
      json: async () => ({ success: true, data: { saved: true, rows: 1 } }) }));
    initPanel(p.doc, p.win);
    await flushChunks();
    p.boxes[0].checked = true;
    p.regular(11).value = '90';
    p.regular(12).value = '150';
    await p.form.dispatch('input');
    await p.flushTimers(); await tick();
    expect(p.status.textContent).toContain('۱ ردیف انتخاب‌شده ذخیره شد');
    expect(p.status.textContent).toContain('۱ ردیف ویرایش‌شده انتخاب نشده');
  });

  it('zero selected never overwrites stored draft', async () => {
    const p = pricePanel(async () => { throw new Error('must not fetch'); });
    initPanel(p.doc, p.win);
    await flushChunks();
    p.regular(11).value = '90';
    await p.form.dispatch('input');
    await p.flushTimers(); await tick();
    expect(p.calls.length).toBe(0);
    expect(p.status.textContent).toContain('ذخیره نشد');
  });

  it('percent draft restores percent inputs; partial keeps retry', async () => {
    const p = pricePanel(null);
    const draft = { 11: { regular_price: 90, percent_regular: -10, percent_sale: -5 },
      99: { regular_price: 1 } };
    const applyBtn = el(p.doc, 'button', { 'data-jaam-price-draft-apply': '' });
    const wrap = el(p.doc, 'div',
      { 'data-jaam-price-draft': JSON.stringify(draft) }, [applyBtn]);
    p.root.appendChild(wrap);
    initPanel(p.doc, p.win);
    await flushChunks();
    await applyBtn.dispatch('click');
    expect(p.regular(11).value).toBe(90);
    expect(p.boxes[0].checked).toBe(true);
    expect(p.form.querySelector('[name="jaam_percent_regular"]').value).toBe(-10);
    expect(p.form.querySelector('[name="jaam_percent_sale"]').value).toBe(-5);
    expect(p.toast.textContent).toContain('۱ از ۲');
    // Partial: holder stays for retry after filter change.
    expect(wrap.parentNode).not.toBeNull();
  });

  it('draft_saved result does not steal tab or focus', () => {
    const p = buildRoot();
    const result = el(p.doc, 'p', {
      'data-jaam-price-result': '', 'data-jaam-price-result-kind': 'draft_saved',
    });
    p.root.appendChild(p.link('identity'));
    p.root.appendChild(p.link('shop'));
    p.root.appendChild(p.section('identity'));
    const shop = p.section('shop', [result]);
    p.root.appendChild(shop);
    initPanel(p.doc, p.win);
    expect(shop.hidden).toBe(true);
    expect(p.doc.activeElement).not.toBe(result);
  });
});

describe('fix round 3 B: lazy tab, gallery, icon preview', () => {
  it('lazy tab loads on activation and initializes its form', async () => {
    const p = buildRoot({
      fetchImpl: async () => ({ ok: true, status: 200,
        json: async () => ({ success: true, data: { html: '<form>home</form>' } }) }),
    });
    const status = el(p.doc, 'p', { role: 'status' });
    const loadBtn = el(p.doc, 'button', { 'data-jaam-lazy-tab-load': 'home' });
    const placeholder = el(p.doc, 'div', { 'data-jaam-lazy-tab': 'home' },
      [status, loadBtn]);
    const home = p.section('home', [placeholder]);
    // Fake DOM cannot parse HTML: simulate the parsed result.
    Object.defineProperty(home, 'innerHTML', {
      set() {
        home.children = [];
        const form = el(p.doc, 'form', { 'data-jaam-tab-form': 'home' }, [
          el(p.doc, 'button', { 'data-jaam-save': '', 'data-jaam-can-save': '1' }),
          el(p.doc, 'span', { 'data-jaam-save-state': '' }),
        ]);
        home.appendChild(form);
      },
      get() { return ''; },
    });
    p.root.appendChild(p.link('identity'));
    p.root.appendChild(p.link('home'));
    p.root.appendChild(p.section('identity'));
    p.root.appendChild(home);
    initPanel(p.doc, p.win);
    await flushChunks();
    expect(p.calls.length).toBe(0);
    await p.root.querySelector('[data-jaam-tab-link="home"]').dispatch('click');
    await tick(); await tick();
    const sent = Object.fromEntries(p.calls[0].entries);
    expect(sent.action).toBe('jaam_panel_tab');
    expect(sent.tab).toBe('home');
    expect(home.querySelector('[data-jaam-tab-form="home"]')).not.toBeNull();
    expect(home.querySelector('[data-jaam-save]').disabled).toBe(true);
  });

  it('studio gallery clones once with field name + current checked', async () => {
    const p = buildRoot();
    const radio = (v) => {
      const r = el(p.doc, 'input',
        { type: 'radio', name: '__PRESET_NAME__', value: v, 'data-jaam-preset': '' });
      r.value = v; return r;
    };
    const gallery = el(p.doc, 'div', { class: 'jaam-studio-gallery' },
      [radio(''), radio('store/orange.webp')]);
    const template = el(p.doc, 'template', { 'data-jaam-studio-template': '' });
    template.content = el(p.doc, 'div', {}, [gallery]);
    template.content.firstElementChild = gallery;
    const current = el(p.doc, 'input', {
      type: 'hidden', name: 'fields[hero][preset]',
      'data-jaam-preset-current': '', value: 'store/orange.webp',
    });
    current.value = 'store/orange.webp';
    const open = el(p.doc, 'button', {
      'data-jaam-studio-open': '', 'aria-expanded': 'false',
      'data-jaam-preset-name': 'fields[hero][preset]',
    });
    const slot = el(p.doc, 'div', { 'data-jaam-studio-slot': '' });
    const wrap = el(p.doc, 'div', { 'data-jaam-image-field': '' },
      [current, open, slot]);
    p.root.appendChild(p.link('identity'));
    p.root.appendChild(p.section('identity', [wrap]));
    p.root.appendChild(template);
    initPanel(p.doc, p.win);
    await flushChunks();
    expect(slot.children.length).toBe(0);
    await open.dispatch('click');
    const radios = slot.querySelectorAll('[data-jaam-preset]');
    expect(radios.length).toBe(2);
    expect(radios[1].name).toBe('fields[hero][preset]');
    expect(radios[1].checked).toBe(true);
    expect(open.getAttribute('aria-expanded')).toBe('true');
    await open.dispatch('click');
    expect(slot.querySelectorAll('[data-jaam-preset]').length).toBe(2);
  });

  it('icon select swaps visual preview from shared template', async () => {
    const p = buildRoot();
    const svg = (name) => el(p.doc, 'span', { 'data-jaam-icon-svg': name },
      [el(p.doc, 'svg', {})]);
    const template = el(p.doc, 'template', { 'data-jaam-icon-template': '' });
    template.content = el(p.doc, 'div', {}, [svg('truck'), svg('shield')]);
    const preview = el(p.doc, 'span', { 'data-jaam-icon-preview': '' }, [svg('truck')]);
    const select = el(p.doc, 'select', { 'data-jaam-icon-select': '' });
    select.value = 'shield';
    const wrap = el(p.doc, 'div', {}, [select, preview]);
    p.root.appendChild(p.link('identity'));
    p.root.appendChild(p.section('identity', [wrap]));
    p.root.appendChild(template);
    initPanel(p.doc, p.win);
    await flushChunks();
    await select.dispatch('change');
    expect(preview.children.length).toBe(1);
    expect(preview.children[0].getAttribute('data-jaam-icon-svg')).toBe('shield');
    select.value = '';
    await select.dispatch('change');
    expect(preview.children.length).toBe(0);
  });

  it('source contracts: timings split + preview enrichment', () => {
    const panel = readFileSync(
      'wp-content/themes/jaamstore/assets/js/admin-panel.js', 'utf8');
    // Fix round 4 (C): timings-admin moved with the price
    // chunk; the panel initial graph no longer imports it.
    const price = readFileSync(
      'wp-content/themes/jaamstore/assets/js/admin-price.js', 'utf8');
    expect(price).toContain("from './timings-admin.js'");
    expect(panel).not.toContain("from './timings-admin.js'");
    expect(panel).not.toContain("from './timings.js'");
    expect(panel).toContain('data-jaam-readonly');
    expect(price).toContain('jaam_draft_autosave');
  });
});
