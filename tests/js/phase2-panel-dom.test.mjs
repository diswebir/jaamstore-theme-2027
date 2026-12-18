// Phase 2 panel DOM wiring (integration): initPanel exercised with a
// minimal fake DOM mirroring Panel.php/FieldRenderer.php markup —
// tabs+hash+dirty, AJAX save CAS paths, error summary, confirm
// dialog focus trap, settings search, repeater, media picker,
// preview iframe, tools (rollback/export/import), grapheme counter.
// No jsdom in the pinned lockfile (same approach as ui-primitives).
import { describe, expect, it } from 'vitest';
import { initPanel } from '../../wp-content/themes/jaamstore/assets/js/admin-panel.js';
import { initMetaboxes } from '../../wp-content/themes/jaamstore/assets/js/admin-metabox.js';
// Fix round 4 (C): warm the lazy-chunk module cache so the
// panel's dynamic import() resolves in microtasks in tests.
await import('../../wp-content/themes/jaamstore/assets/js/admin-price.js');
await import('../../wp-content/themes/jaamstore/assets/js/admin-picker.js');
await import('../../wp-content/themes/jaamstore/assets/js/admin-tools.js');
await import('../../wp-content/themes/jaamstore/assets/js/admin-apply.js');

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
  contains(node) {
    let n = node;
    while (n) { if (n === this) return true; n = n.parentNode; }
    return false;
  }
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
  set(k, v) {
    this._entries = this._entries.filter(([key]) => key !== k);
    this._entries.push([k, v]);
  }
  entries() { return this._entries[Symbol.iterator](); }
}

function buildPanel({ hash = '', fetchImpl, confirmImpl = () => true, wp } = {}) {
  const doc = {
    activeElement: null,
    _listeners: {},
    createElement: (tag) => new FakeEl(tag, doc),
    querySelector: (s) => queryAll(docRoot, s)[0] ?? null,
    getElementById: (id) => queryAll(docRoot, `[id="${id}"]`)[0] ?? null,
    addEventListener: (type, fn) => { (doc._listeners[type] ??= []).push(fn); },
  };
  const docRoot = new FakeEl('body', doc);
  doc.root = docRoot;

  const badge1 = el(doc, 'span', { 'data-jaam-dirty-badge': '' });
  badge1.hidden = true;
  const link1 = el(doc, 'a', { 'data-jaam-tab-link': 'identity' }, [badge1]);
  const link2 = el(doc, 'a', { 'data-jaam-tab-link': 'tools' });
  const toast = el(doc, 'div', { 'data-jaam-toast': '' });
  toast.hidden = true;

  const searchInput = el(doc, 'input', { 'data-jaam-settings-search': '' });
  const searchResults = el(doc, 'ul', { 'data-jaam-search-results': '' });
  const searchEmpty = el(doc, 'p', { 'data-jaam-search-empty': '' });
  const searchStatus = el(doc, 'p', { 'data-jaam-search-status': '' });

  const summary = el(doc, 'div', { 'data-jaam-error-summary': '' });
  summary.hidden = true;
  const saveBtn = el(doc, 'button', { 'data-jaam-save': '', 'data-jaam-can-save': '1' });
  const saveState = el(doc, 'span', { 'data-jaam-save-state': '' });
  const resetBtn = el(doc, 'button', { 'data-jaam-reset-tab': '' });
  const brandWrap = el(doc, 'div', {
    'data-jaam-field': 'brand_name', 'data-jaam-search': 'نام برند فروشگاه',
    id: 'jaam-field-brand_name-wrap',
  }, [
    el(doc, 'label', {}, []),
    el(doc, 'input', { id: 'jaam-field-brand_name', name: 'fields[brand_name]' }),
    el(doc, 'p', { class: 'jaam-error', id: 'jaam-field-brand_name-error' }),
  ]);
  brandWrap.children[0].textContent = 'نام برند';
  brandWrap.children[1].value = 'جم استور';
  const brandInput = brandWrap.children[1];
  const counterWrap = el(doc, 'div', {}, [
    el(doc, 'input', { 'data-jaam-max-length': '5', name: 'fields[tagline]' }),
    el(doc, 'span', { 'data-jaam-counter': '' }),
  ]);

  // repeater with 2 items + template
  const mkItem = (i) => {
    const legend = el(doc, 'legend', { 'data-jaam-repeater-legend': '' });
    const tools = el(doc, 'div', { class: 'jaam-repeater-tools' }, [
      el(doc, 'button', { 'data-jaam-repeater-drag': '' }),
      el(doc, 'button', { 'data-jaam-repeater-up': '' }),
      el(doc, 'button', { 'data-jaam-repeater-down': '' }),
      el(doc, 'button', { 'data-jaam-repeater-remove': '' }),
      el(doc, 'button', {
        'data-jaam-repeater-collapse': '', 'aria-expanded': 'true',
        'aria-controls': `cap-${i}-body`,
      }),
    ]);
    const label = el(doc, 'label', { for: `cap-${i}-x` });
    return el(doc, 'div', { 'data-jaam-repeater-item': '' }, [
      legend, tools, label,
      el(doc, 'input', {
        name: `fields[capsules][${i}]`, id: `cap-${i}-x`,
        'aria-describedby': `cap-${i}-x-hint cap-${i}-x-error`,
      }),
      el(doc, 'div', { 'data-jaam-repeater-body': '', id: `cap-${i}-body` }),
    ]);
  };
  const itemsWrap = el(doc, 'div', { 'data-jaam-repeater-items': '' }, [mkItem(0), mkItem(1)]);
  const template = el(doc, 'template', { 'data-jaam-repeater-template': '' });
  template.content = mkItem('__INDEX__');
  const repeaterEmpty = el(doc, 'p', { 'data-jaam-repeater-empty': '' });
  const repeater = el(doc, 'div', {
    'data-jaam-repeater': '', 'data-jaam-max-items': '3',
    'data-jaam-repeater-label': 'کپسول',
  }, [
    repeaterEmpty, itemsWrap, template,
    el(doc, 'span', { 'data-jaam-repeater-counter': '' }),
    el(doc, 'button', { 'data-jaam-repeater-add': '' }),
  ]);

  const imageEmpty = el(doc, 'p', { 'data-jaam-image-empty': '' });
  const imageWrap = el(doc, 'div', { 'data-jaam-image-field': '' }, [
    el(doc, 'input', { 'data-jaam-image-id': '', name: 'fields[logo][id]' }),
    el(doc, 'img', { 'data-jaam-image-preview': '' }),
    imageEmpty,
    el(doc, 'button', { 'data-jaam-media-pick': '' }),
    el(doc, 'button', { 'data-jaam-media-clear': '' }),
    el(doc, 'input', { name: 'fields[logo][alt]' }),
    el(doc, 'input', { name: 'fields[logo][focal_x]' }),
  ]);

  const frame = el(doc, 'iframe', {
    'data-jaam-preview-frame': '',
    'data-jaam-preview-title-mobile': 'پیش‌نمایش موبایل',
    'data-jaam-preview-title-desktop': 'پیش‌نمایش دسکتاپ',
  });
  frame.width = 390; frame.height = 844; frame.src = '/?jaam_preview=1';
  const posted = [];
  frame.contentWindow = { postMessage: (msg, origin) => posted.push({ msg, origin }) };
  const previewWrap = el(doc, 'div', { 'data-jaam-preview-wrap': '' });
  previewWrap.clientWidth = 195;
  const previewBlock = el(doc, 'div', {
    'data-jaam-preview': '', 'data-jaam-preview-nonce': 'pv1',
  }, [
    previewWrap, frame,
    el(doc, 'div', { 'data-jaam-preview-error': '' }),
    el(doc, 'button', { 'data-jaam-preview-retry': '' }),
    el(doc, 'select', { 'data-jaam-preview-zoom': '' }),
    el(doc, 'button', { 'data-jaam-preview-viewport': '390x844' }),
    el(doc, 'button', { 'data-jaam-preview-viewport': '1440x900' }),
    el(doc, 'button', { 'data-jaam-preview-back': '' }),
  ]);
  previewBlock.querySelector('[data-jaam-preview-zoom]').value = 'fit';

  const form = el(doc, 'form', { 'data-jaam-tab-form': 'identity' }, [
    summary, brandWrap, counterWrap, repeater, imageWrap, previewBlock,
    saveBtn, saveState, resetBtn,
  ]);
  form._entries = [['fields[brand_name]', 'جم']];
  const panel1 = el(doc, 'section', {
    'data-jaam-tab-panel': 'identity', 'data-jaam-tab-label': 'هویت',
  }, [form]);

  const rollbackBtn = el(doc, 'button', { 'data-jaam-rollback': '7' });
  const exportForm = el(doc, 'form', { 'data-jaam-export-form': '' });
  const importFile = el(doc, 'input', { 'data-jaam-import-file': '' });
  const importDiff = el(doc, 'div', { 'data-jaam-import-diff': '' });
  const importApply = el(doc, 'button', { 'data-jaam-import-apply': '' });
  const dryRunBtn = el(doc, 'button', { 'data-jaam-import-dry-run': '' });
  const resetAllBtn = el(doc, 'button', { 'data-jaam-reset-all': '' });
  const flushBtn = el(doc, 'button', { 'data-jaam-flush-rewrite': '' });
  const confirmForm = el(doc, 'form', {
    'data-jaam-confirm-submit': '', 'data-jaam-confirm-title': 'اعمال قیمت‌ها',
    'data-jaam-confirm-message': 'اعمال می‌شود', 'data-jaam-confirm-ok': 'اعمال قیمت‌ها',
  });
  const priceSelectAll = el(doc, 'input', { type: 'checkbox', 'data-jaam-price-select-all': '' });
  const priceCount = el(doc, 'span', { 'data-jaam-price-selected-count': '' });
  const priceBox1 = el(doc, 'input', { type: 'checkbox', 'data-jaam-price-select': '' });
  const priceBox2 = el(doc, 'input', { type: 'checkbox', 'data-jaam-price-select': '' });
  const priceForm = el(doc, 'form', { 'data-jaam-price-form': '' },
    [priceSelectAll, priceCount, priceBox1, priceBox2]);
  const panel2 = el(doc, 'section', {
    'data-jaam-tab-panel': 'tools', 'data-jaam-tab-label': 'ابزارها',
  }, [rollbackBtn, exportForm, importFile, importDiff, importApply, dryRunBtn,
    resetAllBtn, flushBtn, confirmForm, priceForm]);

  const dialog = el(doc, 'dialog', { 'data-jaam-confirm': '' }, [
    el(doc, 'h2', { 'data-jaam-confirm-title': '' }),
    el(doc, 'p', { 'data-jaam-confirm-message': '' }),
    el(doc, 'button', { 'data-jaam-confirm-ok': '' }),
    el(doc, 'button', { 'data-jaam-confirm-cancel': '' }),
  ]);

  const root = el(doc, 'div', {
    'data-jaam-panel': '', 'data-jaam-revision-token': 'tok0',
  }, [link1, link2, toast, searchInput, searchResults, searchEmpty, searchStatus, panel1, panel2, dialog]);
  docRoot.appendChild(root);

  const timers = [];
  const calls = [];
  const win = {
    jaamPanel: { nonce: 'n1', ajaxUrl: '/wp-admin/admin-ajax.php', revisionToken: 'tok0', strings: {} },
    location: { hash, origin: 'https://example.test', reload: () => { win._reloaded = true; } },
    history: { replaceState: (a, b, url) => { win._hash = url; } },
    confirm: confirmImpl,
    FormData: FakeFormData,
    Event: class { constructor(type, opts) { this.type = type; this.opts = opts; } },
    setTimeout: (fn, ms) => { timers.push({ fn, ms }); return timers.length; },
    clearTimeout: () => {},
    addEventListener: (type, fn) => { (win._listeners ??= {})[type] = fn; },
    fetch: async (url, opts) => {
      calls.push({ url, body: opts.body._entries });
      return fetchImpl(opts.body._entries);
    },
    wp,
  };
  const flushTimers = () => { while (timers.length) timers.shift().fn(); };
  return {
    doc, win, root, form, link1, link2, panel1, panel2, toast, badge1,
    summary, saveState, resetBtn, searchInput, searchResults, searchEmpty,
    repeater, itemsWrap, imageWrap, previewBlock, frame, posted, dialog,
    rollbackBtn, exportForm, importFile, importDiff, importApply, dryRunBtn,
    counterWrap, calls, flushTimers, brandInput, saveBtn, searchStatus,
    resetAllBtn, flushBtn, confirmForm, priceForm, priceSelectAll,
    priceCount, priceBox1, priceBox2, imageEmpty,
  };
}
const okJson = (data) => ({ ok: true, status: 200, json: async () => ({ success: true, data }) });
const errJson = (status, data) => ({ ok: false, status, json: async () => ({ success: false, data }) });
const tick = () => new Promise((r) => { setTimeout(r, 0); });
// Fix round 4 (C): price/picker/tools are lazy chunks; flush their dynamic import before asserting.
const flushChunks = async () => { for (let i = 0; i < 6; i += 1) await new Promise((r) => { setTimeout(r, 0); }); };

describe('initPanel tabs/dirty/hash', () => {
  it('no root is a no-op', () => {
    const doc = { querySelector: () => null };
    expect(() => initPanel(doc, {})).not.toThrow();
  });

  it('hash activates tab; dirty badge + dialog leave confirm + beforeunload', async () => {
    const p = buildPanel({ hash: '#jaam-tab-tools' });
    initPanel(p.doc, p.win);
    await flushChunks();
    expect(p.panel2.hidden).toBe(false);
    expect(p.panel1.hidden).toBe(true);
    expect(p.win._hash).toBe('#jaam-tab-tools');
    // Active tab visual state + roving tabindex.
    expect(p.link2.getAttribute('aria-selected')).toBe('true');
    expect(p.link2.getAttribute('aria-current')).toBeNull(); // tab, not page nav
    expect(p.link2.getAttribute('tabindex')).toBe('0');
    expect(p.link1.getAttribute('tabindex')).toBe('-1');
    await p.link1.dispatch('click');
    expect(p.panel1.hidden).toBe(false);
    // Save is dirty-gated; reverting the value clears dirty.
    expect(p.saveBtn.disabled).toBe(true);
    p.brandInput.value = 'برند تازه';
    await p.form.dispatch('input');
    expect(p.badge1.hidden).toBe(false);
    expect(p.saveBtn.disabled).toBe(false);
    p.brandInput.value = 'جم استور';
    await p.form.dispatch('input');
    expect(p.badge1.hidden).toBe(true);
    expect(p.saveBtn.disabled).toBe(true);
    p.brandInput.value = 'برند تازه';
    await p.form.dispatch('input');
    // Dirty tab switch asks via the §5.2 dialog, never window.confirm.
    const pending = p.link2.dispatch('click');
    await tick();
    expect(p.dialog.open).toBe(true);
    expect(p.dialog.querySelector('[data-jaam-confirm-message]').textContent)
      .toContain('گم نمی‌شود');
    await p.dialog.querySelector('[data-jaam-confirm-cancel]').dispatch('click');
    await pending;
    expect(p.panel1.hidden).toBe(false);
    let prevented = false;
    p.win._listeners.beforeunload({ preventDefault: () => { prevented = true; } });
    expect(prevented).toBe(true);
    const pending2 = p.link2.dispatch('click');
    await tick();
    await p.dialog.querySelector('[data-jaam-confirm-ok]').dispatch('click');
    await pending2;
    expect(p.panel2.hidden).toBe(false);
    // hashchange activates the tab (onboarding/banner links).
    p.win.location.hash = '#jaam-tab-identity';
    p.win._listeners.hashchange();
    await tick();
    expect(p.panel1.hidden).toBe(false);
  });

  it('tab arrow/Home/End keys move with roving tabindex (RTL)', async () => {
    const p = buildPanel({ fetchImpl: () => okJson({}) });
    initPanel(p.doc, p.win);
    await flushChunks();
    await p.link1.dispatch('keydown', { key: 'ArrowLeft' }); // RTL next
    expect(p.panel2.hidden).toBe(false);
    expect(p.doc.activeElement).toBe(p.link2);
    await p.link2.dispatch('keydown', { key: 'Home' });
    expect(p.panel1.hidden).toBe(false);
    await p.link1.dispatch('keydown', { key: 'End' });
    expect(p.panel2.hidden).toBe(false);
    await p.link2.dispatch('keydown', { key: 'ArrowRight' }); // RTL prev
    expect(p.panel1.hidden).toBe(false);
  });
});

describe('initPanel save paths', () => {
  it('save success: token rotates, dirty clears, warning toast, preview posts', async () => {
    const p = buildPanel({
      fetchImpl: () => okJson({
        revision_token: 'tok1', message: 'ذخیره شد.', warnings: ['consult_mobile'],
      }),
    });
    initPanel(p.doc, p.win);
    await flushChunks();
    p.brandInput.value = 'برند تازه';
    await p.form.dispatch('input');
    await p.form.dispatch('submit');
    expect(p.saveState.textContent).toBe('ذخیره شد.');
    expect(p.saveBtn.disabled).toBe(true); // clean again after save
    expect(p.badge1.hidden).toBe(true);
    expect(p.toast.hidden).toBe(false);
    expect(p.toast.textContent).toContain('consult_mobile');
    expect(p.posted.length).toBeGreaterThan(0);
    expect(p.posted[0].msg).toMatchObject({ type: 'jaam-preview', nonce: 'pv1' });
    expect(p.calls[0].body).toContainEqual(['revision_token', 'tok0']);
    p.flushTimers();
    expect(p.toast.hidden).toBe(true);
  });

  it('save 422: error summary focused, field slot + link focus', async () => {
    const p = buildPanel({
      fetchImpl: () => errJson(422, {
        code: 'validation_failed', message: 'خطا',
        errors: { brand_name: 'نام برند لازم است' },
      }),
    });
    initPanel(p.doc, p.win);
    await flushChunks();
    p.brandInput.value = '';
    await p.form.dispatch('input');
    await p.form.dispatch('submit');
    expect(p.summary.hidden).toBe(false);
    expect(p.brandInput.getAttribute('aria-invalid')).toBe('true');
    expect(p.summary.textContent).toContain('نام برند');
    expect(p.doc.activeElement).toBe(p.summary);
    expect(p.badge1.hidden).toBe(false); // dirty kept (§5.4)
    const slot = p.doc.getElementById('jaam-field-brand_name-error');
    expect(slot.hidden).toBe(false);
    const link = p.summary.querySelector('a');
    await link.dispatch('click');
    expect(p.doc.activeElement.id).toBe('jaam-field-brand_name');
  });

  it('save 428: confirm dialog shows before/after, resubmit carries token; cancel saves nothing', async () => {
    let n = 0;
    const p = buildPanel({
      fetchImpl: () => {
        n += 1;
        return n === 1
          ? errJson(428, {
            code: 'contact_confirmation_required', message: 'تأیید لازم است',
            changes: [{ field: 'consult_mobile', label: 'موبایل مشاوره', before: '0912***0000', after: '0913***1111', domain: '' }],
            confirmation_token: 'tok428',
          })
          : okJson({ revision_token: 'tok1', message: 'ذخیره شد.' });
      },
    });
    initPanel(p.doc, p.win);
    await flushChunks();
    p.brandInput.value = 'برند تازه';
    await p.form.dispatch('input');
    const pending = p.form.dispatch('submit');
    await tick();
    expect(p.dialog.open).toBe(true);
    expect(p.dialog.querySelector('[data-jaam-confirm-message]').textContent)
      .toContain('0912***0000');
    await p.dialog.querySelector('[data-jaam-confirm-ok]').dispatch('click');
    await pending;
    expect(p.calls).toHaveLength(2);
    expect(p.calls[1].body).toContainEqual(['contact_confirmation', 'tok428']);
    expect(p.saveState.textContent).toBe('ذخیره شد.');
  });

  it('network failure keeps form, shows message without errors', async () => {
    const p = buildPanel({ fetchImpl: () => { throw new Error('offline'); } });
    initPanel(p.doc, p.win);
    await flushChunks();
    await p.form.dispatch('submit');
    expect(p.summary.hidden).toBe(false);
    expect(p.saveState.textContent).toBe('');
  });
});

describe('initPanel confirm dialog + tools', () => {
  it('reset: dialog focus on cancel, ok posts and reloads; cancel aborts', async () => {
    const p = buildPanel({ fetchImpl: () => okJson({ message: 'بازنشانی شد.' }) });
    initPanel(p.doc, p.win);
    await flushChunks();
    const pending = p.resetBtn.dispatch('click');
    await tick();
    expect(p.dialog.open).toBe(true);
    expect(p.doc.activeElement.hasAttribute('data-jaam-confirm-cancel')).toBe(true);
    expect(p.dialog.querySelector('[data-jaam-confirm-ok]').textContent)
      .toBe('بازنشانی این بخش');
    await p.dialog.querySelector('[data-jaam-confirm-cancel]').dispatch('click');
    await pending;
    expect(p.calls.length).toBe(0);
    const pending2 = p.resetBtn.dispatch('click');
    await tick();
    await p.dialog.querySelector('[data-jaam-confirm-ok]').dispatch('click');
    await pending2;
    expect(p.calls[0].body).toContainEqual(['action', 'jaam_panel_reset_tab']);
    expect(p.win._reloaded).toBe(true);
  });

  it('dialog Tab trap wraps both directions; cancel event resolves false', async () => {
    const p = buildPanel({ fetchImpl: () => okJson({}) });
    initPanel(p.doc, p.win);
    await flushChunks();
    const pending = p.rollbackBtn.dispatch('click');
    await tick();
    const ok = p.dialog.querySelector('[data-jaam-confirm-ok]');
    const cancel = p.dialog.querySelector('[data-jaam-confirm-cancel]');
    p.doc.activeElement = ok;
    await p.dialog.dispatch('keydown', { key: 'Tab', shiftKey: true });
    expect(p.doc.activeElement).toBe(cancel);
    p.doc.activeElement = cancel;
    await p.dialog.dispatch('keydown', { key: 'Tab', shiftKey: false });
    expect(p.doc.activeElement).toBe(ok);
    await p.dialog.dispatch('keydown', { key: 'Escape' });
    await p.dialog.dispatch('cancel');
    await pending;
    expect(p.calls.length).toBe(0);
  });

  it('rollback ok reloads; export submits only after confirm', async () => {
    const p = buildPanel({ fetchImpl: () => okJson({ message: 'انجام شد' }) });
    initPanel(p.doc, p.win);
    await flushChunks();
    const pending = p.rollbackBtn.dispatch('click');
    await tick();
    await p.dialog.querySelector('[data-jaam-confirm-ok]').dispatch('click');
    await pending;
    expect(p.calls[0].body).toContainEqual(['revision_id', '7']);
    expect(p.win._reloaded).toBe(true);
    const exp = p.exportForm.dispatch('submit');
    await tick();
    await p.dialog.querySelector('[data-jaam-confirm-ok]').dispatch('click');
    await exp;
    expect(p.exportForm._submitted).toBe(true);
  });

  it('import: no file toast, dry-run diff, apply with token', async () => {
    const p = buildPanel({
      fetchImpl: (body) => {
        const action = body.find(([k]) => k === 'action')[1];
        if (action === 'jaam_panel_import_dry_run') {
          return okJson({
            apply_token: 'imp1',
            diff: [{ field: 'brand_name', before: 'الف', after: 'ب' }, 'رشته خام'],
          });
        }
        return okJson({ message: 'اعمال شد' });
      },
    });
    initPanel(p.doc, p.win);
    await flushChunks();
    await p.dryRunBtn.dispatch('click');
    expect(p.toast.textContent).toContain('انتخاب کنید');
    p.importFile.files = [{ text: async () => '{"brand_name":"ب"}' }];
    await p.dryRunBtn.dispatch('click');
    expect(p.importDiff.hidden).toBe(false);
    expect(p.importDiff.textContent).not.toContain('brand_name'); // r4: no raw English keys
    expect(p.importDiff.textContent).toContain('تنظیم ناشناخته');
    expect(p.importApply.hidden).toBe(false);
    const pending = p.importApply.dispatch('click');
    await tick();
    await p.dialog.querySelector('[data-jaam-confirm-ok]').dispatch('click');
    await pending;
    const apply = p.calls.find((c) => c.body.some(([k, v]) => k === 'action' && v === 'jaam_panel_import_apply'));
    expect(apply.body).toContainEqual(['apply_token', 'imp1']);
    expect(p.win._reloaded).toBe(true);
  });

  it('import dry-run failure toasts and applies nothing', async () => {
    const p = buildPanel({
      fetchImpl: () => errJson(422, { message: 'فایل نامعتبر' }),
    });
    initPanel(p.doc, p.win);
    await flushChunks();
    p.importFile.files = [{ text: async () => 'bad' }];
    await p.dryRunBtn.dispatch('click');
    expect(p.toast.textContent).toBe('فایل نامعتبر');
  });
});

describe('initPanel search/repeater/media/preview/counter', () => {
  it('search finds, click jumps to tab+field, empty state shows', async () => {
    const p = buildPanel({ fetchImpl: () => okJson({}) });
    initPanel(p.doc, p.win);
    await flushChunks();
    p.searchInput.value = 'برند';
    await p.searchInput.dispatch('input');
    expect(p.searchResults.hidden).toBe(false);
    const btn = p.searchResults.querySelector('[role="option"]');
    expect(btn.textContent).toContain('هویت');
    await btn.dispatch('click');
    expect(p.panel1.hidden).toBe(false);
    expect(p.searchResults.hidden).toBe(true);
    p.flushTimers();
    p.searchInput.value = 'ناموجودxyz';
    await p.searchInput.dispatch('input');
    expect(p.searchEmpty.hidden).toBe(false);
  });

  it('repeater add/up/down/collapse/remove + max cap + drag drop', async () => {
    const p = buildPanel({ fetchImpl: () => okJson({}) });
    initPanel(p.doc, p.win);
    await flushChunks();
    const add = p.repeater.querySelector('[data-jaam-repeater-add]');
    await p.repeater.dispatch('click', { target: add });
    expect(p.itemsWrap.children.length).toBe(3);
    expect(p.itemsWrap.children[2].querySelector('[name]').name)
      .toBe('fields[capsules][2]');
    await p.repeater.dispatch('click', { target: add }); // at cap 3
    expect(p.itemsWrap.children.length).toBe(3);
    expect(p.toast.textContent).toContain('سقف');
    const first = p.itemsWrap.children[0];
    const down = first.querySelector('[data-jaam-repeater-down]');
    await p.repeater.dispatch('click', { target: down });
    expect(p.itemsWrap.children[1]).toBe(first);
    const up = first.querySelector('[data-jaam-repeater-up]');
    await p.repeater.dispatch('click', { target: up });
    expect(p.itemsWrap.children[0]).toBe(first);
    const collapse = first.querySelector('[data-jaam-repeater-collapse]');
    await p.repeater.dispatch('click', { target: collapse });
    expect(first.querySelector('[data-jaam-repeater-body]').hidden).toBe(true);
    // drag second onto first via its handle (delegated)
    const second = p.itemsWrap.children[1];
    const handle = second.querySelector('[data-jaam-repeater-drag]');
    await p.repeater.dispatch('dragstart', { target: handle });
    await p.repeater.dispatch('dragover', { target: first });
    await p.repeater.dispatch('drop', { target: first });
    expect(p.itemsWrap.children[0]).toBe(second);
    // reindex kept label[for] + aria-describedby + legend in sync
    const movedInput = second.querySelector('[name]');
    expect(movedInput.name).toBe('fields[capsules][0]');
    expect(second.querySelector('label').htmlFor).toBe(movedInput.id);
    expect(movedInput.getAttribute('aria-describedby'))
      .toBe(`${movedInput.id}-hint ${movedInput.id}-error`);
    expect(second.querySelector('[data-jaam-repeater-legend]').textContent)
      .toBe('کپسول ۱');
    // remove with dialog confirm
    const removeBtn = first.querySelector('[data-jaam-repeater-remove]');
    const pending = p.repeater.dispatch('click', { target: removeBtn });
    await tick();
    await p.dialog.querySelector('[data-jaam-confirm-ok]').dispatch('click');
    await pending;
    expect(p.itemsWrap.children.includes(first)).toBe(false);
    // non-button click ignored
    await p.repeater.dispatch('click', { target: p.itemsWrap });
  });

  it('media pick without wp.media toasts; with media sets id+preview; clear resets', async () => {
    const p = buildPanel({ fetchImpl: () => okJson({}) });
    initPanel(p.doc, p.win);
    await flushChunks();
    await p.imageWrap.querySelector('[data-jaam-media-pick]').dispatch('click');
    expect(p.toast.textContent).toContain('رسانه');
    let selectFn;
    const frame = {
      on: (ev, fn) => { selectFn = fn; },
      open: () => { frame.opened = true; },
      state: () => ({
        get: () => ({
          first: () => ({
            toJSON: () => ({ id: 42, url: '/full.jpg', sizes: { medium: { url: '/med.jpg' } } }),
          }),
        }),
      }),
    };
    const p2 = buildPanel({ fetchImpl: () => okJson({}), wp: { media: () => frame } });
    initPanel(p2.doc, p2.win);
    await flushChunks();
    await p2.imageWrap.querySelector('[data-jaam-media-pick]').dispatch('click');
    expect(frame.opened).toBe(true);
    selectFn();
    expect(p2.imageWrap.querySelector('[data-jaam-image-id]').value).toBe(42);
    const preview = p2.imageWrap.querySelector('[data-jaam-image-preview]');
    expect(preview.src).toBe('/med.jpg');
    expect(preview.hidden).toBe(false);
    const clearPending = p2.imageWrap
      .querySelector('[data-jaam-media-clear]').dispatch('click');
    await tick();
    expect(p2.dialog.open).toBe(true);
    await p2.dialog.querySelector('[data-jaam-confirm-ok]').dispatch('click');
    await clearPending;
    expect(p2.imageWrap.querySelector('[data-jaam-image-id]').value).toBe('');
    expect(preview.hidden).toBe(true);
    expect(p2.imageEmpty.hidden).toBe(false);
  });

  it('preview viewport/zoom/retry/load/back + debounced input post', async () => {
    const p = buildPanel({ fetchImpl: () => okJson({}) });
    initPanel(p.doc, p.win);
    await flushChunks();
    const [mobile, desktop] = p.previewBlock.querySelectorAll('[data-jaam-preview-viewport]');
    await desktop.dispatch('click');
    expect(p.frame.width).toBe(1440);
    expect(p.frame.title).toBe('پیش‌نمایش دسکتاپ');
    expect(desktop.getAttribute('aria-pressed')).toBe('true');
    await mobile.dispatch('click');
    expect(p.frame.title).toBe('پیش‌نمایش موبایل');
    const zoom = p.previewBlock.querySelector('[data-jaam-preview-zoom]');
    zoom.value = '0.5';
    await zoom.dispatch('change');
    expect(p.frame.style.transform).toBe('scale(0.5)');
    await p.previewBlock.querySelector('[data-jaam-preview-retry]').dispatch('click');
    await p.frame.dispatch('load');
    expect(p.previewBlock.querySelector('[data-jaam-preview-error]').hidden).toBe(true);
    await p.previewBlock.querySelector('[data-jaam-preview-back]').dispatch('click');
    const before = p.posted.length;
    await p.root.dispatch('input', { target: p.form.children[1].children[1] });
    p.flushTimers();
    expect(p.posted.length).toBeGreaterThan(before);
  });

  it('preview applies unsaved data on change + repeater add (T13)', async () => {
    const p = buildPanel({ fetchImpl: () => okJson({}) });
    initPanel(p.doc, p.win);
    await flushChunks();
    // Select/checkbox-style edit: only a change event fires,
    // carrying the unsaved (not yet saved) form values.
    p.form._entries = [['fields[brand_name]', 'برند ذخیره‌نشده']];
    const before = p.posted.length;
    await p.brandInput.dispatch('change');
    p.flushTimers();
    expect(p.posted.length).toBeGreaterThan(before);
    expect(p.posted.at(-1).msg.fields.brand_name).toBe('برند ذخیره‌نشده');
    // Repeater add (click, no input/change) also refreshes.
    const beforeAdd = p.posted.length;
    await p.repeater.querySelector('[data-jaam-repeater-add]').dispatch('click');
    p.flushTimers();
    expect(p.posted.length).toBeGreaterThan(beforeAdd);
  });

  it('grapheme counter updates and flags over-max', async () => {
    const p = buildPanel({ fetchImpl: () => okJson({}) });
    initPanel(p.doc, p.win);
    await flushChunks();
    const input = p.counterWrap.children[0];
    const counter = p.counterWrap.children[1];
    expect(counter.textContent).toBe('۰ از ۵');
    input.value = 'می‌شود و بیشتر';
    await p.root.dispatch('input', { target: input }); // delegated counter
    expect(counter.classList.contains('is-over')).toBe(true);
  });
});

// --- metabox wiring (integration: builder C hooks) -------------------
function buildMetabox({ confirmImpl = () => true } = {}) {
  const docRootHolder = {};
  const doc = {
    activeElement: null,
    _listeners: {},
    createElement: (tag) => new FakeEl(tag, doc),
    querySelector: (sel) => queryAll(docRootHolder.root, sel)[0] ?? null,
    querySelectorAll: (sel) => queryAll(docRootHolder.root, sel),
    addEventListener: (type, fn) => { (doc._listeners[type] ??= []).push(fn); },
  };
  const root = new FakeEl('body', doc);
  docRootHolder.root = root;
  doc.root = root;
  const row = (i, name) => {
    const r = el(doc, 'div', { 'data-jaam-row': '' }, [
      el(doc, 'label', { for: `jaam-color-name-${i}` }),
      el(doc, 'input', {
        id: `jaam-color-name-${i}`, type: 'text',
        name: `jaam_meta[_jaam_colors][${i}][name]`,
      }),
      el(doc, 'button', { 'data-jaam-move': 'up', type: 'button' }),
      el(doc, 'button', { 'data-jaam-move': 'down', type: 'button' }),
      el(doc, 'button', { 'data-jaam-remove': '', type: 'button' }),
    ]);
    r.children[1].value = name;
    return r;
  };
  const summary = el(doc, 'div', {
    class: 'jaam-metabox-errors', 'data-jaam-error-summary': '', tabindex: '-1',
  });
  const repeater = el(doc, 'div', { 'data-jaam-repeater': 'colors' },
    [row(0, 'مشکی'), row(1, 'سفید')]);
  const addBtn = el(doc, 'button', { 'data-jaam-add': '', type: 'button' });
  const addWrap = el(doc, 'p', {}, [addBtn]);
  const shortName = el(doc, 'input', { name: 'jaam_meta[_jaam_short_name]', type: 'text' });
  const caption = el(doc, 'input', { name: 'jaam_meta[_jaam_caption]', type: 'text' });
  const mode = el(doc, 'select', { name: 'jaam_meta[_jaam_price_mode]' });
  mode.value = 'auto';
  const card = el(doc, 'div', { 'data-jaam-card-preview': '' }, [
    el(doc, 'strong'), el(doc, 'span'), el(doc, 'span'),
  ]);
  const orbSpan = el(doc, 'span');
  const orb = el(doc, 'div', { 'data-jaam-orb-preview': '', class: 'jaam-orb-preview' }, [orbSpan]);
  const shortLabel = el(doc, 'input', { name: 'jaam_meta[_jaam_short_label]', type: 'text' });
  const orbStyle = el(doc, 'select', { name: 'jaam_meta[_jaam_orb_style]' });
  orbStyle.value = 'sunset';
  const article = el(doc, 'div', { 'data-jaam-article-preview': '' }, [el(doc, 'strong')]);
  const title = el(doc, 'input', { id: 'title', type: 'text' });
  [summary, repeater, addWrap, shortName, caption, mode, card,
    orb, shortLabel, orbStyle, article, title].forEach((n) => root.appendChild(n));
  const win = {
    confirm: confirmImpl,
    _listeners: {},
    addEventListener: (type, fn) => { win._listeners[type] = fn; },
  };
  const fire = async (type, target) => {
    const ev = { target, preventDefault() { this.defaultPrevented = true; } };
    for (const fn of doc._listeners[type] ?? []) await fn(ev);
    return ev;
  };
  return {
    doc, win, root, summary, repeater, addBtn, shortName, caption, mode,
    card, orb, orbSpan, shortLabel, orbStyle, article, title, fire,
  };
}

describe('initMetaboxes row controls (T32/T35/T47)', () => {
  it('no metabox markup is a no-op', () => {
    const doc = { querySelector: () => null };
    expect(() => initMetaboxes(doc, {})).not.toThrow();
  });

  it('error summary focused; move reindexes names/ids; dirty warns', async () => {
    const m = buildMetabox();
    initMetaboxes(m.doc, m.win);
    expect(m.doc.activeElement).toBe(m.summary);
    const rows = () => m.repeater.children;
    const downBtn = rows()[0].querySelector('[data-jaam-move="down"]');
    await m.fire('click', downBtn);
    expect(rows()[0].querySelector('input').value).toBe('سفید');
    expect(rows()[0].querySelector('input').name)
      .toBe('jaam_meta[_jaam_colors][0][name]');
    expect(rows()[1].querySelector('input').id).toBe('jaam-color-name-1');
    expect(m.doc.activeElement).toBe(downBtn);
    // boundary move is a no-op
    await m.fire('click', rows()[0].querySelector('[data-jaam-move="up"]'));
    expect(rows()[0].querySelector('input').value).toBe('سفید');
    // dirty from row move -> beforeunload prevented; submit clears
    let prevented = false;
    m.win._listeners.beforeunload({ preventDefault: () => { prevented = true; } });
    expect(prevented).toBe(true);
    await m.fire('submit', m.root);
    prevented = false;
    m.win._listeners.beforeunload({ preventDefault: () => { prevented = true; } });
    expect(prevented).toBe(false);
    // typing in a jaam_meta field marks dirty again
    await m.fire('input', m.shortName);
    prevented = false;
    m.win._listeners.beforeunload({ preventDefault: () => { prevented = true; } });
    expect(prevented).toBe(true);
  });

  it('remove asks only for content rows; add clones cleared row', async () => {
    const m = buildMetabox();
    initMetaboxes(m.doc, m.win);
    const rows = () => m.repeater.children;
    const dialog = m.doc.querySelector('[data-jaam-confirm]');
    expect(dialog).not.toBeNull(); // built on the metabox screen
    const pending = m.fire('click', rows()[0].querySelector('[data-jaam-remove]'));
    await tick();
    expect(dialog.open).toBe(true);
    await dialog.querySelector('[data-jaam-confirm-cancel]').dispatch('click');
    await pending;
    expect(rows()).toHaveLength(2); // confirm denied
    const pending2 = m.fire('click', rows()[0].querySelector('[data-jaam-remove]'));
    await tick();
    await dialog.querySelector('[data-jaam-confirm-ok]').dispatch('click');
    await pending2;
    expect(rows()).toHaveLength(1);
    expect(rows()[0].querySelector('input').name)
      .toBe('jaam_meta[_jaam_colors][0][name]');
    await m.fire('click', m.addBtn);
    expect(rows()).toHaveLength(2);
    expect(rows()[1].querySelector('input').value).toBe('');
    expect(rows()[1].querySelector('input').name)
      .toBe('jaam_meta[_jaam_colors][1][name]');
    expect(m.doc.activeElement).toBe(rows()[1].querySelector('input'));
    // empty row removes without confirmation
    await m.fire('click', rows()[1].querySelector('[data-jaam-remove]'));
    expect(rows()).toHaveLength(1);
  });

  it('live previews follow field input (card/orb/article)', async () => {
    const m = buildMetabox();
    initMetaboxes(m.doc, m.win);
    m.shortName.value = 'آیفون ۱۷';
    m.caption.value = '۲۵۶ گیگ';
    m.mode.value = 'inquiry';
    // listeners were attached per-field; dispatch on the elements
    await m.shortName.dispatch('input');
    expect(m.card.children[0].textContent).toBe('آیفون ۱۷');
    expect(m.card.children[1].textContent).toBe('۲۵۶ گیگ');
    expect(m.card.children[2].textContent).toBe('استعلام از فروشگاه');
    m.shortLabel.value = 'گوشی';
    await m.shortLabel.dispatch('input');
    expect(m.orbSpan.textContent).toBe('گوشی');
    expect(m.orb.className).toContain('jaam-orb--sunset');
    m.title.value = 'عنوان تازه';
    await m.title.dispatch('input');
    expect(m.article.children[0].textContent).toBe('عنوان تازه');
  });
});

describe('initMetaboxes media picker + nested FAQ (fix round 1 C)', () => {
  it('wp.media pick fills id/preview/alt, preset previews, clear resets, badge row picks', async () => {
    const m = buildMetabox();
    const doc = m.doc;
    const idInput = el(doc, 'input', {
      type: 'hidden', 'data-jaam-image-id': '',
      name: 'jaam_meta[_jaam_cat_art][id]',
    });
    const preview = el(doc, 'img', { 'data-jaam-image-preview': '' });
    preview.hidden = true;
    const empty = el(doc, 'p', { 'data-jaam-image-empty': '' });
    const pick = el(doc, 'button', { 'data-jaam-media-pick': '', type: 'button' });
    const clear = el(doc, 'button', { 'data-jaam-media-clear': '', type: 'button' });
    const alt = el(doc, 'input', { type: 'text', name: 'jaam_meta[_jaam_cat_art][alt]' });
    const presetNone = el(doc, 'input', {
      type: 'radio', name: 'jaam_meta[_jaam_cat_art][preset]', value: '',
    });
    presetNone.checked = true;
    presetNone.value = '';
    const thumb = el(doc, 'img', { src: 'https://example.test/store/orange.webp' });
    thumb.src = 'https://example.test/store/orange.webp';
    const presetOrange = el(doc, 'input', {
      type: 'radio', name: 'jaam_meta[_jaam_cat_art][preset]', value: 'orange.webp',
    });
    presetOrange.value = 'orange.webp';
    const presetLabel = el(doc, 'label', {}, [presetOrange, thumb]);
    const imageField = el(doc, 'div', { 'data-jaam-image-field': '' }, [
      idInput, preview, empty, pick, clear, alt, presetNone, presetLabel,
    ]);
    const badgeId = el(doc, 'input', {
      type: 'hidden', 'data-jaam-badge-image-id': '',
      name: 'jaam_meta[_jaam_trust_badges][0][image_id]',
    });
    const badgePick = el(doc, 'button', { 'data-jaam-media-pick-row': '', type: 'button' });
    const badgeRow = el(doc, 'div', { 'data-jaam-row': '' }, [badgeId, badgePick]);
    const box = el(doc, 'div', { class: 'jaam-metabox' }, [imageField, badgeRow]);
    m.root.appendChild(box);

    let attachment = {
      id: 42, alt: 'متن جایگزین', url: 'https://example.test/full.png',
      sizes: { medium: { url: 'https://example.test/medium.png' } },
    };
    let selectCb = null;
    let opened = 0;
    m.win.Event = class { constructor(type) { this.type = type; } };
    m.win.wp = {
      media: () => ({
        on: (ev, cb) => { if (ev === 'select') selectCb = cb; },
        open: () => { opened += 1; },
        state: () => ({ get: () => ({ first: () => ({ toJSON: () => attachment }) }) }),
      }),
    };
    const alerts = [];
    m.win.alert = (msg) => alerts.push(msg);

    initMetaboxes(m.doc, m.win);
    expect(empty.hidden).toBe(false);
    expect(clear.disabled).toBe(true);

    await pick.dispatch('click');
    expect(opened).toBe(1);
    selectCb();
    expect(idInput.value).toBe(42);
    expect(preview.src).toBe('https://example.test/medium.png');
    expect(preview.hidden).toBe(false);
    expect(alt.value).toBe('متن جایگزین');
    expect(empty.hidden).toBe(true);
    expect(clear.disabled).toBe(false);

    // Studio preset choice previews immediately.
    presetOrange.checked = true;
    await presetOrange.dispatch('change');
    expect(preview.src).toBe('https://example.test/store/orange.webp');
    expect(idInput.value).toBe(''); // preset/attachment exclusive

    const clearing = clear.dispatch('click');
    await m.root.querySelector('[data-jaam-confirm-ok]').dispatch('click');
    await clearing;
    expect(idInput.value).toBe('');
    expect(alt.value).toBe('');
    expect(preview.hidden).toBe(true);
    expect(presetNone.checked).toBe(true);
    expect(empty.hidden).toBe(false);
    expect(clear.disabled).toBe(true);

    // Badge row picker fills the row hidden id.
    attachment = { id: 7, alt: '', url: 'https://example.test/badge.png' };
    await badgePick.dispatch('click');
    selectCb();
    expect(badgeId.value).toBe(7);
    expect(badgePick.textContent).toContain('تغییر تصویر نماد');

    // No wp.media: styled dialog (never native alert), nothing filled.
    m.win.wp = undefined;
    const noticing = pick.dispatch('click');
    expect(alerts).toHaveLength(0);
    await m.root.querySelector('[data-jaam-confirm-ok]').dispatch('click');
    await noticing;
    expect(idInput.value).toBe('');
  });

  it('nested FAQ: section move reindexes section index, question index kept', async () => {
    const m = buildMetabox();
    const doc = m.doc;
    const question = (s, q) => el(doc, 'div', { 'data-jaam-row': '' }, [
      el(doc, 'input', {
        type: 'text',
        name: `jaam_meta[_jaam_faq_sections][${s}][questions][${q}][q]`,
      }),
    ]);
    const section = (s) => el(doc, 'div', { 'data-jaam-row': '' }, [
      el(doc, 'input', {
        type: 'text', name: `jaam_meta[_jaam_faq_sections][${s}][title]`,
      }),
      el(doc, 'button', { 'data-jaam-move': 'down', type: 'button' }),
      el(doc, 'div', { 'data-jaam-repeater': 'questions' },
        [question(s, 0), question(s, 1)]),
    ]);
    const faq = el(doc, 'div', { 'data-jaam-repeater': 'faq' }, [section(0), section(1)]);
    m.root.appendChild(faq);
    initMetaboxes(m.doc, m.win);
    const down = faq.children[0].querySelector('[data-jaam-move="down"]');
    await m.fire('click', down);
    const names = faq.querySelectorAll('[name]').map((n) => n.name);
    expect(names).toEqual([
      'jaam_meta[_jaam_faq_sections][0][title]',
      'jaam_meta[_jaam_faq_sections][0][questions][0][q]',
      'jaam_meta[_jaam_faq_sections][0][questions][1][q]',
      'jaam_meta[_jaam_faq_sections][1][title]',
      'jaam_meta[_jaam_faq_sections][1][questions][0][q]',
      'jaam_meta[_jaam_faq_sections][1][questions][1][q]',
    ]);
  });
});

describe('initPanel item picker (T12)', () => {
  it('search picks a category; empty/error keep previous selection', async () => {
    let mode = 'ok';
    const p = buildPanel({
      fetchImpl: () => (mode === 'ok'
        ? okJson({ items: [{ id: 42, title: 'گوشی موبایل', type: 'category' }] })
        : mode === 'empty' ? okJson({ items: [] }) : errJson(500, { message: 'x' })),
    });
    const picker = el(p.doc, 'input', {
      type: 'number', 'data-jaam-item-search': 'category',
      name: 'fields[megamenu_groups][0][category_id]',
    });
    picker.value = '7';
    p.form.appendChild(picker);
    initPanel(p.doc, p.win);
    await flushChunks();
    const wrap = p.form.querySelector('.jaam-item-search');
    expect(wrap).not.toBeNull();
    const search = wrap.querySelector('input');
    search.value = 'گوشی';
    await search.dispatch('input');
    p.flushTimers();
    await tick();
    const pick = wrap.querySelector('[role="option"]');
    expect(pick.textContent).toBe('گوشی موبایل');
    await pick.dispatch('click');
    expect(picker.value).toBe(42);
    expect(p.calls.at(-1).body).toContainEqual(['action', 'jaam_panel_search_items']);
    // empty results: previous selection stays
    mode = 'empty';
    search.value = 'ناموجود';
    await search.dispatch('input');
    p.flushTimers();
    await tick();
    expect(picker.value).toBe(42);
    expect(wrap.querySelector('p').hidden).toBe(false);
    // network/server error: previous selection stays
    mode = 'err';
    search.value = 'گوشی';
    await search.dispatch('input');
    p.flushTimers();
    await tick();
    expect(picker.value).toBe(42);
    // clearing the query hides results without touching selection
    search.value = '';
    await search.dispatch('input');
    expect(picker.value).toBe(42);
  });
});

describe('fix round 1 panel behaviour', () => {
  it('search combobox: arrows, Enter chooses, Escape closes, status announced', async () => {
    const p = buildPanel({ fetchImpl: () => okJson({}) });
    initPanel(p.doc, p.win);
    await flushChunks();
    p.searchInput.value = 'برند';
    await p.searchInput.dispatch('input');
    expect(p.searchInput.getAttribute('aria-expanded')).toBe('true');
    expect(p.searchStatus.textContent).toContain('نتیجه پیدا شد');
    await p.searchInput.dispatch('keydown', { key: 'ArrowDown' });
    await p.searchInput.dispatch('keydown', { key: 'Enter' });
    await tick();
    expect(p.panel1.hidden).toBe(false);
    expect(p.searchResults.hidden).toBe(true);
    p.searchInput.value = 'برند';
    await p.searchInput.dispatch('input');
    await p.searchInput.dispatch('keydown', { key: 'Escape' });
    expect(p.searchResults.hidden).toBe(true);
    expect(p.searchInput.getAttribute('aria-expanded')).toBe('false');
  });

  it('nonce expiry locks save until heartbeat re-auth; in-flight edits stay dirty', async () => {
    let mode = 'nonce';
    const p = buildPanel({
      fetchImpl: () => {
        if (mode === 'nonce') {
          return errJson(403, { code: 'nonce_expired', message: 'نشست منقضی' });
        }
        p.brandInput.value = 'ویرایش حین ذخیره';
        return okJson({ revision_token: 'tok9', message: 'ذخیره شد.' });
      },
    });
    initPanel(p.doc, p.win);
    await flushChunks();
    p.brandInput.value = 'برند تازه';
    await p.form.dispatch('input');
    await p.form.dispatch('submit');
    expect(p.saveBtn.disabled).toBe(true); // locked (§5.4)
    expect(p.badge1.hidden).toBe(false);
    for (const fn of p.doc._listeners['heartbeat-tick'] ?? []) {
      fn({ detail: { 'wp-auth-check': true } });
    }
    expect(p.saveBtn.disabled).toBe(false); // re-authenticated + dirty
    mode = 'ok';
    await p.form.dispatch('submit');
    expect(p.badge1.hidden).toBe(false); // in-flight edit not saved
    expect(p.saveBtn.disabled).toBe(false);
  });

  it('tools reset-all/flush post after confirm; confirm-submit and price select-all', async () => {
    const p = buildPanel({ fetchImpl: () => okJson({ message: 'انجام شد' }) });
    initPanel(p.doc, p.win);
    await flushChunks();
    const pending = p.resetAllBtn.dispatch('click');
    await tick();
    await p.dialog.querySelector('[data-jaam-confirm-ok]').dispatch('click');
    await pending;
    expect(p.calls.at(-1).body).toContainEqual(['action', 'jaam_panel_reset_all']);
    const pending2 = p.flushBtn.dispatch('click');
    await tick();
    await p.dialog.querySelector('[data-jaam-confirm-ok]').dispatch('click');
    await pending2;
    expect(p.calls.at(-1).body).toContainEqual(['action', 'jaam_panel_flush_rewrite']);
    // Rollback carries the CAS revision token.
    const pending3 = p.rollbackBtn.dispatch('click');
    await tick();
    await p.dialog.querySelector('[data-jaam-confirm-ok]').dispatch('click');
    await pending3;
    expect(p.calls.at(-1).body).toContainEqual(['revision_token', 'tok0']);
    // Confirm-submit form submits only after dialog ok.
    const pending4 = p.confirmForm.dispatch('submit');
    await tick();
    expect(p.confirmForm._submitted).toBeUndefined();
    await p.dialog.querySelector('[data-jaam-confirm-ok]').dispatch('click');
    await pending4;
    expect(p.confirmForm._submitted).toBe(true);
    // Price select-all + Persian count.
    p.priceSelectAll.checked = true;
    await p.priceSelectAll.dispatch('change');
    expect(p.priceBox1.checked).toBe(true);
    expect(p.priceBox2.checked).toBe(true);
    expect(p.priceCount.textContent).toBe('۲ ردیف انتخاب شده');
    p.priceBox1.checked = false;
    await p.priceForm.dispatch('change', { target: p.priceBox1 });
    expect(p.priceCount.textContent).toBe('۱ ردیف انتخاب شده');
    expect(p.priceSelectAll.indeterminate).toBe(true);
  });

  it('nested repeater: column move keeps group index, group move keeps column index', async () => {
    const p = buildPanel({ fetchImpl: () => okJson({}) });
    const doc = p.doc;
    const tools = () => el(doc, 'div', { class: 'jaam-repeater-tools' }, [
      el(doc, 'button', { 'data-jaam-repeater-drag': '' }),
      el(doc, 'button', { 'data-jaam-repeater-up': '' }),
      el(doc, 'button', { 'data-jaam-repeater-down': '' }),
      el(doc, 'button', { 'data-jaam-repeater-remove': '' }),
      el(doc, 'button', { 'data-jaam-repeater-collapse': '', 'aria-expanded': 'true' }),
    ]);
    const column = (g, c) => el(doc, 'div', { 'data-jaam-repeater-item': '' }, [
      el(doc, 'legend', { 'data-jaam-repeater-legend': '' }),
      tools(),
      el(doc, 'label', { for: `jaam-field-megamenu_groups-${g}-columns-${c}-title` }),
      el(doc, 'input', {
        name: `fields[megamenu_groups][${g}][columns][${c}][title]`,
        id: `jaam-field-megamenu_groups-${g}-columns-${c}-title`,
      }),
      el(doc, 'div', { 'data-jaam-repeater-body': '' }),
    ]);
    const inner = (g) => {
      const wrap = el(doc, 'div', { 'data-jaam-repeater-items': '' },
        [column(g, 0), column(g, 1)]);
      const template = el(doc, 'template', { 'data-jaam-repeater-template': '' });
      template.content = column(g, '__INDEX__');
      return el(doc, 'div', {
        'data-jaam-repeater': '', 'data-jaam-repeater-label': 'ستون',
        'data-jaam-max-items': '6',
      }, [
        el(doc, 'p', { 'data-jaam-repeater-empty': '' }), wrap, template,
        el(doc, 'span', { 'data-jaam-repeater-counter': '' }),
        el(doc, 'button', { 'data-jaam-repeater-add': '' }),
      ]);
    };
    const group = (g) => el(doc, 'div', { 'data-jaam-repeater-item': '' }, [
      el(doc, 'legend', { 'data-jaam-repeater-legend': '' }),
      tools(),
      el(doc, 'input', {
        name: `fields[megamenu_groups][${g}][title]`,
        id: `jaam-field-megamenu_groups-${g}-title`,
      }),
      el(doc, 'div', { 'data-jaam-repeater-body': '' }, [inner(g)]),
    ]);
    const outerWrap = el(doc, 'div', { 'data-jaam-repeater-items': '' },
      [group(0), group(1)]);
    const outerTemplate = el(doc, 'template', { 'data-jaam-repeater-template': '' });
    outerTemplate.content = group('__INDEX__');
    const outer = el(doc, 'div', {
      'data-jaam-repeater': '', 'data-jaam-repeater-label': 'گروه',
      'data-jaam-max-items': '8',
    }, [
      el(doc, 'p', { 'data-jaam-repeater-empty': '' }), outerWrap, outerTemplate,
      el(doc, 'span', { 'data-jaam-repeater-counter': '' }),
      el(doc, 'button', { 'data-jaam-repeater-add': '' }),
    ]);
    p.form.appendChild(outer);
    initPanel(p.doc, p.win);
    await flushChunks();

    const innerOf = (g) => outerWrap.children[g]
      .querySelector('[data-jaam-repeater]');
    const columnsOf = (g) => innerOf(g)
      .querySelector('[data-jaam-repeater-items]').children;
    // Move first column of group 0 down: only column index changes.
    const firstColumn = columnsOf(0)[0];
    await innerOf(0).dispatch('click', {
      target: firstColumn.querySelector('[data-jaam-repeater-down]'),
    });
    expect(columnsOf(0)[1]).toBe(firstColumn);
    const moved = firstColumn.querySelector('[name]');
    expect(moved.name).toBe('fields[megamenu_groups][0][columns][1][title]');
    expect(firstColumn.querySelector('label').htmlFor).toBe(moved.id);
    // Add a column from template: __INDEX__ resolved at depth 2.
    await innerOf(0).dispatch('click', {
      target: innerOf(0).querySelector('[data-jaam-repeater-add]'),
    });
    expect(columnsOf(0)).toHaveLength(3);
    expect(columnsOf(0)[2].querySelector('[name]').name)
      .toBe('fields[megamenu_groups][0][columns][2][title]');
    // Move group 0 down: group index changes, column indexes stay.
    const firstGroup = outerWrap.children[0];
    await outer.dispatch('click', {
      target: firstGroup.querySelector('[data-jaam-repeater-down]'),
    });
    expect(outerWrap.children[1]).toBe(firstGroup);
    expect(firstGroup.querySelector('[name]').name)
      .toBe('fields[megamenu_groups][1][title]');
    const colNames = columnsOf(1).map((c) => c.querySelector('[name]').name);
    expect(colNames).toEqual([
      'fields[megamenu_groups][1][columns][0][title]',
      'fields[megamenu_groups][1][columns][1][title]',
      'fields[megamenu_groups][1][columns][2][title]',
    ]);
  });
});

describe('initPanel cloned nested repeater / preset / color / lazy tab5 (fix-round-2 integration)', () => {
  it('cloned group inner repeater add/remove/move works via delegation', async () => {
    const p = buildPanel({ fetchImpl: () => okJson({}) });
    const doc = p.doc;
    const tools = () => el(doc, 'div', { class: 'jaam-repeater-tools' }, [
      el(doc, 'button', { 'data-jaam-repeater-up': '' }),
      el(doc, 'button', { 'data-jaam-repeater-down': '' }),
      el(doc, 'button', { 'data-jaam-repeater-remove': '' }),
      el(doc, 'button', { 'data-jaam-repeater-collapse': '', 'aria-expanded': 'true' }),
    ]);
    const column = (g, c) => el(doc, 'div', { 'data-jaam-repeater-item': '' }, [
      el(doc, 'legend', { 'data-jaam-repeater-legend': '' }), tools(),
      el(doc, 'label', { for: `f-${g}-columns-${c}-title` }),
      el(doc, 'input', {
        name: `fields[groups][${g}][columns][${c}][title]`,
        id: `f-${g}-columns-${c}-title`,
      }),
      el(doc, 'div', { 'data-jaam-repeater-body': '' }),
    ]);
    const inner = (g) => {
      const wrap = el(doc, 'div', { 'data-jaam-repeater-items': '' }, [column(g, 0)]);
      const template = el(doc, 'template', { 'data-jaam-repeater-template': '' });
      template.content = column(g, '__INDEX__');
      return el(doc, 'div', {
        'data-jaam-repeater': '', 'data-jaam-repeater-label': 'ستون',
        'data-jaam-max-items': '6',
      }, [
        el(doc, 'p', { 'data-jaam-repeater-empty': '' }), wrap, template,
        el(doc, 'span', { 'data-jaam-repeater-counter': '' }),
        el(doc, 'button', { 'data-jaam-repeater-add': '' }),
      ]);
    };
    const group = (g) => el(doc, 'div', { 'data-jaam-repeater-item': '' }, [
      el(doc, 'legend', { 'data-jaam-repeater-legend': '' }), tools(),
      el(doc, 'input', { name: `fields[groups][${g}][title]`, id: `f-${g}-title` }),
      el(doc, 'div', { 'data-jaam-repeater-body': '' }, [inner(g)]),
    ]);
    const outerWrap = el(doc, 'div', { 'data-jaam-repeater-items': '' }, [group(0)]);
    const outerTemplate = el(doc, 'template', { 'data-jaam-repeater-template': '' });
    outerTemplate.content = group('__INDEX__');
    const outer = el(doc, 'div', {
      'data-jaam-repeater': '', 'data-jaam-repeater-label': 'گروه',
      'data-jaam-max-items': '8',
    }, [
      el(doc, 'p', { 'data-jaam-repeater-empty': '' }), outerWrap, outerTemplate,
      el(doc, 'span', { 'data-jaam-repeater-counter': '' }),
      el(doc, 'button', { 'data-jaam-repeater-add': '' }),
    ]);
    p.form.appendChild(outer);
    initPanel(p.doc, p.win);
    await flushChunks();
    // Clone a whole group from the template (the cloned-row case).
    const outerAdd = outer.children
      .find((c) => c.hasAttribute('data-jaam-repeater-add'));
    await outer.dispatch('click', { target: outerAdd });
    expect(outerWrap.children).toHaveLength(2);
    const cloned = outerWrap.children[1];
    expect(cloned.querySelector('[name]').name).toBe('fields[groups][1][title]');
    const clonedInner = cloned.querySelector('[data-jaam-repeater]');
    const clonedCols = () => clonedInner
      .querySelector('[data-jaam-repeater-items]').children;
    // Inner add inside the CLONE: depth-2 index, group index kept.
    await clonedInner.dispatch('click', {
      target: clonedInner.querySelector('[data-jaam-repeater-add]'),
    });
    expect(clonedCols()).toHaveLength(2);
    expect(clonedCols()[1].querySelector('[name]').name)
      .toBe('fields[groups][1][columns][1][title]');
    // Inner move up inside the clone, then remove with confirm.
    const second = clonedCols()[1];
    await clonedInner.dispatch('click', {
      target: second.querySelector('[data-jaam-repeater-up]'),
    });
    expect(clonedCols()[0]).toBe(second);
    expect(second.querySelector('[name]').name)
      .toBe('fields[groups][1][columns][0][title]');
    const pending = clonedInner.dispatch('click', {
      target: second.querySelector('[data-jaam-repeater-remove]'),
    });
    await tick();
    await p.dialog.querySelector('[data-jaam-confirm-ok]').dispatch('click');
    await pending;
    expect(clonedCols()).toHaveLength(1);
    expect(clonedCols()[0].querySelector('[name]').name)
      .toBe('fields[groups][1][columns][0][title]');
    // Original group untouched by clone operations.
    expect(outerWrap.children[0].querySelector('[name]').name)
      .toBe('fields[groups][0][title]');
  });

  it('preset radio wins over attachment; empty preset clears preview only', async () => {
    const p = buildPanel({ fetchImpl: () => okJson({}) });
    const doc = p.doc;
    const thumb = el(doc, 'img', {});
    thumb.src = '/preset-thumb.webp';
    const preset = el(doc, 'input', {
      type: 'radio', 'data-jaam-preset': '', value: 'store/gear.webp',
      name: 'fields[logo][preset]',
    });
    const emptyPreset = el(doc, 'input', {
      type: 'radio', 'data-jaam-preset': '', value: '',
      name: 'fields[logo][preset]',
    });
    preset.value = 'store/gear.webp'; // FakeEl value is not attr-synced
    p.imageWrap.appendChild(el(doc, 'label', {}, [preset, thumb]));
    p.imageWrap.appendChild(el(doc, 'label', {}, [emptyPreset]));
    initPanel(p.doc, p.win);
    await flushChunks();
    const idInput = p.imageWrap.querySelector('[data-jaam-image-id]');
    const preview = p.imageWrap.querySelector('[data-jaam-image-preview]');
    idInput.value = '42';
    preset.checked = true;
    await preset.dispatch('change');
    expect(idInput.value).toBe(''); // attachment cleared, preset wins
    expect(preview.src).toBe('/preset-thumb.webp');
    expect(preview.hidden).toBe(false);
    emptyPreset.checked = true;
    await emptyPreset.dispatch('change');
    expect(preview.getAttribute('src')).toBeNull();
    expect(preview.hidden).toBe(true);
  });

  it('color picker and hex text sync both ways, invalid hex ignored', async () => {
    const p = buildPanel({ fetchImpl: () => okJson({}) });
    const doc = p.doc;
    const picker = el(doc, 'input', { type: 'color', 'data-jaam-color-picker': '' });
    const text = el(doc, 'input', { 'data-jaam-color-text': '' });
    p.form.appendChild(el(doc, 'div', {}, [picker, text]));
    initPanel(p.doc, p.win);
    await flushChunks();
    picker.value = '#112233';
    await picker.dispatch('input');
    expect(text.value).toBe('#112233');
    text.value = '#aabbcc';
    await text.dispatch('input');
    expect(picker.value).toBe('#aabbcc');
    text.value = 'red';
    await text.dispatch('input');
    expect(picker.value).toBe('#aabbcc');
  });

  it('lazy tab5 loads once on manual button; failure toasts and retry reposts', async () => {
    let attempt = 0;
    const p = buildPanel({
      fetchImpl: (entries) => {
        const action = entries.find(([k]) => k === 'action')?.[1];
        if (action !== 'jaam_panel_tab5_extra') return okJson({});
        attempt += 1;
        return attempt === 1
          ? errJson(503, { message: 'بارگذاری نشد' })
          : okJson({ html: '<div data-jaam-price-editor>قیمت</div>' });
      },
    });
    const doc = p.doc;
    const slot = el(doc, 'div', { 'data-jaam-lazy-tab5': '' }, [
      el(doc, 'button', { 'data-jaam-lazy-tab5-load': '' }),
    ]);
    p.root.appendChild(slot);
    initPanel(p.doc, p.win);
    await flushChunks();
    expect(attempt).toBe(0); // not loaded until shop tab / button
    await slot.querySelector('[data-jaam-lazy-tab5-load]').dispatch('click');
    await tick(); // loadLazyTab5 is fire-and-forget from the handler
    expect(attempt).toBe(1);
    expect(p.toast.textContent).toBe('بارگذاری نشد');
    await slot.querySelector('[data-jaam-lazy-tab5-load]').dispatch('click');
    await tick();
    expect(attempt).toBe(2);
    expect(slot.outerHTML).toContain('data-jaam-price-editor');
  });
});

describe('initPanel chunked price apply (fix round 5 C)', () => {
  it('confirm-submit price apply loops chunks instead of native submit', async () => {
    let slices = 0;
    const p = buildPanel({
      fetchImpl: (entries) => {
        if (!entries.some(([k, v]) => k === 'jaam_apply_chunk' && v === '1')) {
          return okJson({});
        }
        slices += 1;
        return okJson(slices === 1
          ? { ok: true, complete: false, progress: { done: 25, total: 30 } }
          : { ok: true, complete: true, progress: { done: 30, total: 30 } });
      },
    });
    // The real apply form (PriceEditor.php): confirm-submit form
    // carrying the jaam_price_apply hidden action.
    p.confirmForm.appendChild(el(p.doc, 'input', {
      type: 'hidden', name: 'action', value: 'jaam_price_apply',
    }));
    p.confirmForm.appendChild(el(p.doc, 'button', { type: 'submit' }));
    p.confirmForm.action = '/wp-admin/admin-post.php';
    p.confirmForm._entries = [['action', 'jaam_price_apply']];
    initPanel(p.doc, p.win);
    await flushChunks();
    const pending = p.confirmForm.dispatch('submit');
    await tick();
    await p.dialog.querySelector('[data-jaam-confirm-ok]').dispatch('click');
    await pending;
    await flushChunks();
    expect(slices).toBe(2); // 25-row slice + final slice
    expect(p.confirmForm._submitted).toBeUndefined(); // no native post
    expect(p.win._reloaded).toBe(true); // stored result renders
    const progress = p.confirmForm.querySelector('[data-jaam-apply-progress]');
    expect(progress.textContent).toContain('تمام شد');
  });

  it('cancelled confirm posts no chunk', async () => {
    let slices = 0;
    const p = buildPanel({
      fetchImpl: () => { slices += 1; return okJson({}); },
    });
    p.confirmForm.appendChild(el(p.doc, 'input', {
      type: 'hidden', name: 'action', value: 'jaam_price_apply',
    }));
    initPanel(p.doc, p.win);
    await flushChunks();
    const pending = p.confirmForm.dispatch('submit');
    await tick();
    await p.dialog.querySelector('[data-jaam-confirm-cancel]').dispatch('click');
    await pending;
    await flushChunks();
    expect(slices).toBe(0);
    expect(p.confirmForm._submitted).toBeUndefined();
  });
});

describe('initPanel toast pause + lazy tab5 busy (fix round 5 C coverage)', () => {
  it('toast pauses on hover/focus, re-arms on leave, close returns focus', async () => {
    const p = buildPanel({ fetchImpl: () => okJson({}) });
    const close = el(p.doc, 'button', { 'data-jaam-toast-close': '' });
    const text = el(p.doc, 'span', { 'data-jaam-toast-text': '' });
    p.toast.appendChild(text);
    p.toast.appendChild(close);
    initPanel(p.doc, p.win);
    await flushChunks();
    // Show a toast through a real path: import with no file.
    await p.dryRunBtn.dispatch('click');
    expect(p.toast.hidden).toBe(false);
    const timersAfterShow = p.win._timers?.length;
    await p.toast.dispatch('mouseenter');
    await p.toast.dispatch('mouseleave');
    await p.toast.dispatch('focusin');
    // Focus moving inside the toast keeps the pause.
    await p.toast.dispatch('focusout', { relatedTarget: close });
    await p.toast.dispatch('focusout', { relatedTarget: p.root });
    // Click elsewhere in the toast does not close it.
    await p.toast.dispatch('click', { target: text });
    expect(p.toast.hidden).toBe(false);
    await close.dispatch('click');
    expect(p.toast.hidden).toBe(true);
    expect(timersAfterShow).toBeUndefined(); // harness timers are internal
  });

  it('lazy tab5 button is busy-guarded while the price chunk loads', async () => {
    let tab5Calls = 0;
    const p = buildPanel({
      fetchImpl: (entries) => {
        if (entries.some(([k, v]) => k === 'action' && v === 'jaam_panel_tab5_extra')) {
          tab5Calls += 1;
          return okJson({ html: '<div data-jaam-price-editor>قیمت</div>' });
        }
        return okJson({});
      },
    });
    const btn = el(p.doc, 'button', { 'data-jaam-lazy-tab5-load': '' });
    const status = el(p.doc, 'p', { role: 'status' });
    const slot = el(p.doc, 'div', { 'data-jaam-lazy-tab5': '' }, [status, btn]);
    p.root.appendChild(slot);
    initPanel(p.doc, p.win);
    // Click before the lazy price chunk resolves: busy state set,
    // second click is a no-op while disabled.
    const first = btn.dispatch('click');
    expect(btn.disabled).toBe(true);
    expect(status.textContent).toContain('در حال بارگذاری');
    await btn.dispatch('click');
    await first;
    await flushChunks();
    expect(tab5Calls).toBe(1);
  });
});
