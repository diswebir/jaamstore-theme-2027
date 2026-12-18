// Phase 2 fix round 6 (B): apply double-submit lock + clear
// confirmed + focus return, busy focus record/restore, picker
// seq-on-input/Enter/readonly/current+clear, progress %/ETA,
// announcer stale restore, focal desync/invalid, import
// dry-run busy, draft seating focus. Fake DOM mirrors r5.
import { describe, expect, it, vi } from 'vitest';
import { readFileSync } from 'node:fs';
import { initPanel } from '../../wp-content/themes/jaamstore/assets/js/admin-panel.js';
import { createItemSearch } from '../../wp-content/themes/jaamstore/assets/js/admin-picker.js';
import { createApplyTools } from '../../wp-content/themes/jaamstore/assets/js/admin-apply.js';
import { createPriceTools } from '../../wp-content/themes/jaamstore/assets/js/admin-price.js';
import { createTools } from '../../wp-content/themes/jaamstore/assets/js/admin-tools.js';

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
      type, target: this, currentTarget: this,
      preventDefault() { this.defaultPrevented = true; },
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


const confirmDialog = (doc) => el(doc, 'dialog', { 'data-jaam-confirm': '' }, [
  el(doc, 'h2', { 'data-jaam-confirm-title': '' }),
  el(doc, 'p', { 'data-jaam-confirm-message': '' }),
  el(doc, 'button', { 'data-jaam-confirm-ok': '' }),
  el(doc, 'button', { 'data-jaam-confirm-cancel': '' }),
]);

function applyForm(p) {
  const form = el(p.doc, 'form', {
    'data-jaam-confirm-submit': '',
    'data-jaam-confirm-title': 'اعمال قیمت‌ها',
    'data-jaam-confirm-message': 'اعمال شود؟',
    'data-jaam-confirm-ok': 'اعمال',
  });
  form.action = '/apply';
  const action = el(p.doc, 'input', { name: 'action', value: 'jaam_price_apply' });
  action.value = 'jaam_price_apply';
  const btn = el(p.doc, 'button', { type: 'submit' });
  form.append(action, btn);
  return { form, btn };
}

describe('fix round 6 B: apply double-submit lock', () => {
  it('second submit during confirm/import never native-posts; one loop', async () => {
    let fetches = 0;
    const p = buildRoot({
      fetchImpl: async () => {
        fetches += 1;
        return { ok: true, status: 200,
          json: async () => ({ data: { ok: true, complete: true } }) };
      },
    });
    const dialog = confirmDialog(p.doc);
    const { form, btn } = applyForm(p);
    p.root.append(dialog, p.link('shop'), p.section('shop', [form]));
    initPanel(p.doc, p.win);
    btn.focus();
    const first = form.dispatch('submit');
    const second = form.dispatch('submit');
    await tick();
    expect(btn.disabled).toBe(false); // still confirming
    await dialog.querySelector('[data-jaam-confirm-ok]').dispatch('click');
    await Promise.all([first, second]);
    await tick();
    expect(fetches).toBe(1);
    expect(form._submitted).toBeUndefined();
    // Even after completion a stray submit cannot native-post.
    await form.dispatch('submit');
    expect(form._submitted).toBeUndefined();
    expect(fetches).toBe(1);
  });

  it('failure clears confirmed, unlocks, focus returns, retry re-confirms', async () => {
    let fetches = 0;
    const p = buildRoot({
      fetchImpl: async () => {
        fetches += 1;
        return { ok: false, status: 500, json: async () => ({}) };
      },
    });
    const dialog = confirmDialog(p.doc);
    const { form, btn } = applyForm(p);
    p.root.append(dialog, p.link('shop'), p.section('shop', [form]));
    initPanel(p.doc, p.win);
    btn.focus();
    const pending = form.dispatch('submit');
    await tick();
    await dialog.querySelector('[data-jaam-confirm-ok]').dispatch('click');
    await pending; await tick();
    expect(fetches).toBe(1);
    expect(form._jaamConfirmed).toBe(false);
    expect(form._jaamSubmitting).toBe(false);
    expect(btn.disabled).toBe(false);
    expect(p.doc.activeElement).toBe(btn);
    expect(form._submitted).toBeUndefined();
    // Retry asks again (dialog), it does not apply silently.
    const retry = form.dispatch('submit');
    await tick();
    expect(dialog.querySelector('[data-jaam-confirm-message]').textContent)
      .toContain('اعمال شود؟');
    await dialog.querySelector('[data-jaam-confirm-cancel]').dispatch('click');
    await retry; await tick();
    expect(fetches).toBe(1);
    expect(form._jaamSubmitting).toBe(false);
  });
});

describe('fix round 6 B: apply progress %/ETA + failure focus', () => {
  it('status carries percent and ETA; failure focuses, no toast arg', async () => {
    const p = buildRoot();
    const form = el(p.doc, 'form', {});
    form.action = '/apply';
    const btn = el(p.doc, 'button', { type: 'submit' });
    const status = el(p.doc, 'p', { 'data-jaam-apply-progress': '' });
    form.append(btn, status);
    p.root.appendChild(form);
    btn.focus();
    let call = 0;
    const win = {
      ...p.win,
      fetch: async () => {
        call += 1;
        if (call === 1) {
          return { ok: true, json: async () => ({ data: {
            ok: true, complete: false, progress: { done: 25, total: 100 } } }) };
        }
        return { ok: false, json: async () => ({}) };
      },
    };
    const tools = createApplyTools({ win, doc: p.doc, announce: () => {} });
    const done = await tools.applyChunked(form);
    expect(done).toBe(false);
    expect(status.textContent).toContain('کامل نشد');
    expect(btn.disabled).toBe(false);
    expect(p.doc.activeElement).toBe(btn);
  });

  it('progress text includes ۲۵٪ and an ETA while running', async () => {
    const p = buildRoot();
    const form = el(p.doc, 'form', {});
    form.action = '/apply';
    const btn = el(p.doc, 'button', { type: 'submit' });
    const status = el(p.doc, 'p', { 'data-jaam-apply-progress': '' });
    form.append(btn, status);
    p.root.appendChild(form);
    let release;
    let call = 0;
    const win = {
      ...p.win,
      fetch: async () => {
        call += 1;
        if (call === 1) {
          return { ok: true, json: async () => ({ data: {
            ok: true, complete: false, progress: { done: 25, total: 100 } } }) };
        }
        await new Promise((r) => { release = r; });
        return { ok: true, json: async () => ({ data: { ok: true, complete: true } }) };
      },
    };
    const tools = createApplyTools({ win, doc: p.doc, announce: () => {} });
    const pending = tools.applyChunked(form);
    await tick(); await tick();
    expect(status.textContent).toContain('۲۵ از ۱۰۰ ردیف (۲۵٪)');
    expect(status.textContent).toMatch(/حدود .+ دیگر/);
    release();
    await expect(pending).resolves.toBe(true);
  });
});

describe('fix round 6 B: picker seq/Enter/readonly/current+clear', () => {
  function pickerSetup(postImpl, { value = '', title = '' } = {}) {
    const p = buildRoot();
    const wrapField = el(p.doc, 'div', { 'data-jaam-field': 'hero_product_id' }, [
      el(p.doc, 'label', {}),
    ]);
    const input = el(p.doc, 'input', {
      'data-jaam-item-search': 'product',
      ...(title ? { 'data-jaam-current-title': title } : {}),
    });
    input.value = value;
    wrapField.appendChild(input);
    p.root.appendChild(wrapField);
    const timers = [];
    const win = {
      ...p.win,
      setTimeout: (fn, ms) => { timers.push({ fn, ms }); return timers.length; },
      clearTimeout: () => {},
    };
    const enhance = createItemSearch({ doc: p.doc, win, post: postImpl });
    enhance(input);
    const search = wrapField.querySelector('input[type="search"]');
    const results = wrapField.querySelector('[role="listbox"]');
    const note = wrapField.querySelector('[role="status"]');
    const clear = wrapField.querySelector('button');
    return { p, input, search, results, note, clear, timers, enhance,
      flush: async () => { while (timers.length) await timers.shift().fn(); } };
  }

  it('stale reply after a new keystroke never reopens the list', async () => {
    const resolvers = [];
    const post = () => new Promise((r) => { resolvers.push(r); });
    const s = pickerSetup(post);
    s.search.value = 'ab';
    await s.search.dispatch('input');
    const firstTimer = s.timers.shift();
    const firstRun = firstTimer.fn(); // post in flight
    await tick();
    expect(resolvers).toHaveLength(1);
    // New keystroke while the first answer is in flight.
    s.search.value = 'abc';
    await s.search.dispatch('input');
    resolvers[0]({ ok: true, data: { items: [{ id: 1, title: 'کهنه' }] } });
    await firstRun; await tick();
    expect(s.results.hidden).toBe(true);
    expect(s.results.textContent).not.toContain('کهنه');
    expect(s.note.textContent).toContain('در حال جستجو');
    // The newer query still resolves and shows.
    const secondRun = s.timers.shift().fn();
    await tick();
    resolvers[1]({ ok: true, data: { items: [{ id: 2, title: 'تازه' }] } });
    await secondRun; await tick();
    expect(s.results.hidden).toBe(false);
    expect(s.results.textContent).toContain('تازه');
  });

  it('Enter never submits; current selection named and clearable', async () => {
    const s = pickerSetup(async () => ({ ok: true, data: { items: [] } }),
      { value: '7', title: 'گوشی تست' });
    expect(s.note.hidden).toBe(false);
    expect(s.note.textContent).toContain('انتخاب فعلی: گوشی تست');
    expect(s.clear.hidden).toBe(false);
    const ev = { key: 'Enter', preventDefault() { ev.defaultPrevented = true; } };
    await s.search.dispatch('keydown', ev);
    expect(ev.defaultPrevented).toBe(true);
    await s.clear.dispatch('click');
    expect(s.input.value).toBe('');
    expect(s.clear.hidden).toBe(true);
    expect(s.note.textContent).toContain('انتخاب پاک شد');
    expect(s.p.doc.activeElement).toBe(s.search);
  });

  it('readonly field gets no picker', async () => {
    const p = buildRoot();
    const input = el(p.doc, 'input',
      { 'data-jaam-item-search': 'product', readonly: '' });
    input.readOnly = true;
    p.root.appendChild(input);
    createItemSearch({ doc: p.doc, win: p.win, post: async () => ({}) })(input);
    expect(p.root.querySelector('input[type="search"]')).toBeNull();
  });
});

describe('fix round 6 B: busy focus + announcer + focal', () => {
  it('lazy tab failure restores focus recorded before disable', async () => {
    let release;
    const p = buildRoot({
      fetchImpl: () => new Promise((r) => { release = r; }),
    });
    const loadBtn = el(p.doc, 'button', { 'data-jaam-lazy-tab-load': 'home' });
    const placeholder = el(p.doc, 'div', { 'data-jaam-lazy-tab': 'home' },
      [el(p.doc, 'p', { role: 'status' }), loadBtn]);
    p.root.append(p.link('identity'), p.link('home'),
      p.section('identity'), p.section('home', [placeholder]));
    initPanel(p.doc, p.win);
    loadBtn.focus();
    const pending = loadBtn.dispatch('click');
    await tick();
    expect(loadBtn.disabled).toBe(true);
    p.doc.activeElement = null; // browser drops focus to body
    release({ ok: false, status: 500,
      json: async () => ({ success: false, data: { message: 'خطا' } }) });
    await pending; await tick(); await tick();
    expect(loadBtn.disabled).toBe(false);
    expect(p.doc.activeElement).toBe(loadBtn);
  });

  it('announcer: newer message is not overwritten by stale restore', async () => {
    const p = buildRoot();
    const announcer = el(p.doc, 'p', { 'data-jaam-announcer': '' });
    const wrap = el(p.doc, 'div', { 'data-jaam-image-field': '' });
    const img = el(p.doc, 'img', { 'data-jaam-image-preview': '' });
    img._rect = { left: 0, top: 0, width: 100, height: 100 };
    const marker = el(p.doc, 'span', { 'data-jaam-focal-marker': '' });
    const fx = el(p.doc, 'input', { 'data-jaam-focal-axis': 'focal_x' });
    const fy = el(p.doc, 'input', { 'data-jaam-focal-axis': 'focal_y' });
    fx.value = '50'; fy.value = '50';
    wrap.append(img, marker, fx, fy);
    p.root.append(announcer, p.link('identity'), p.section('identity', [wrap]));
    initPanel(p.doc, p.win);
    await img.dispatch('click', { clientX: 30, clientY: 70 });
    await img.dispatch('click', { clientX: 30, clientY: 70 }); // repeat: clear+timer
    expect(announcer.textContent).toBe('');
    await img.dispatch('click', { clientX: 10, clientY: 20 }); // newer message
    expect(announcer.textContent).toContain('افقی ۱۰');
    await p.flushTimers();
    expect(announcer.textContent).toContain('افقی ۱۰');
  });

  it('focal marker resyncs on new image; invalid axis never moves it', async () => {
    const p = buildRoot();
    const announcer = el(p.doc, 'p', { 'data-jaam-announcer': '' });
    const wrap = el(p.doc, 'div', { 'data-jaam-image-field': '' });
    const img = el(p.doc, 'img', { 'data-jaam-image-preview': '' });
    const marker = el(p.doc, 'span', { 'data-jaam-focal-marker': '' });
    marker.style.left = '30%'; marker.style.top = '70%'; // stale spot
    const fx = el(p.doc, 'input', { 'data-jaam-focal-axis': 'focal_x' });
    const fy = el(p.doc, 'input', { 'data-jaam-focal-axis': 'focal_y' });
    fx.value = '50'; fy.value = '50'; // clear reset values
    const label = el(p.doc, 'label', {}, [img]);
    const preset = el(p.doc, 'input', { 'data-jaam-preset': '', value: 'a.webp' });
    preset.value = 'a.webp'; preset.checked = true;
    label.appendChild(preset);
    const controls = el(p.doc, 'div', { 'data-jaam-focal-controls': '' }, [fx, fy]);
    wrap.append(label, marker, controls);
    p.root.append(announcer, p.link('identity'), p.section('identity', [wrap]));
    initPanel(p.doc, p.win);
    await preset.dispatch('change');
    expect(marker.style.left).toBe('50%');
    expect(marker.style.top).toBe('50%');
    fx.value = 'abc';
    await fx.dispatch('input');
    expect(marker.style.left).toBe('50%');
    await fx.dispatch('change');
    expect(announcer.textContent).toContain('بین ۰ تا ۱۰۰');
    fx.value = '150';
    await fx.dispatch('input');
    expect(marker.style.left).toBe('100%'); // clamped marker
    await fx.dispatch('change');
    await p.flushTimers(); // identical repeat: clear+restore
    expect(announcer.textContent).toContain('بین ۰ تا ۱۰۰');
  });
});

describe('fix round 6 B: draft seating + import dry-run busy', () => {
  it('full draft seating moves focus to price form, partial back to button', async () => {
    const p = buildRoot();
    const priceForm = el(p.doc, 'form', { 'data-jaam-price-form': '' });
    const rowInput = el(p.doc, 'input', { name: 'jaam_regular[7]' });
    priceForm.appendChild(rowInput);
    const holder = el(p.doc, 'div', {
      'data-jaam-price-draft': JSON.stringify({ 7: { regular_price: '100' } }),
    });
    const apply = el(p.doc, 'button', { 'data-jaam-price-draft-apply': '' });
    holder.appendChild(apply);
    p.root.append(priceForm, holder);
    const tools = createPriceTools({
      root: p.root, win: p.win, doc: p.doc,
      activateTab: () => {}, showToast: () => {}, announce: () => {},
      post: async () => ({ ok: false, data: {} }),
    });
    apply.focus();
    apply._jaamHadFocus = true;
    tools.applyDraft(apply);
    expect(holder.parentNode).toBeNull();
    expect(p.doc.activeElement).toBe(rowInput);

    const holder2 = el(p.doc, 'div', {
      'data-jaam-price-draft': JSON.stringify({ 99: { regular_price: '100' } }),
    });
    const apply2 = el(p.doc, 'button', { 'data-jaam-price-draft-apply': '' });
    holder2.appendChild(apply2);
    p.root.appendChild(holder2);
    apply2.disabled = true;
    apply2._jaamHadFocus = true;
    tools.applyDraft(apply2);
    expect(apply2.disabled).toBe(false);
    expect(p.doc.activeElement).toBe(apply2);
  });

  it('import dry-run is busy, single-flight, focus restored', async () => {
    const p = buildRoot();
    const scope = el(p.doc, 'div', {});
    const file = el(p.doc, 'input', { 'data-jaam-import-file': '' });
    let releaseText;
    file.files = [{ text: () => new Promise((r) => { releaseText = r; }) }];
    const diff = el(p.doc, 'div', { 'data-jaam-import-diff': '' });
    const applyBtn = el(p.doc, 'button', { 'data-jaam-import-apply': '' });
    const btn = el(p.doc, 'button', { 'data-jaam-import-dry-run': '' });
    scope.append(file, diff, applyBtn, btn);
    p.root.appendChild(scope);
    let posts = 0;
    const initTools = createTools({
      doc: p.doc, strings: {}, confirmPost: () => {},
      confirmDestructive: async () => true,
      post: async () => { posts += 1; return { ok: true, data: { diff: [] } }; },
      showToast: vi.fn(), revisionToken: () => 't',
    });
    initTools(scope);
    btn.focus();
    const first = btn.dispatch('click');
    await tick();
    expect(btn.disabled).toBe(true);
    expect(btn.getAttribute('aria-busy')).toBe('true');
    await btn.dispatch('click'); // double-click: guarded
    p.doc.activeElement = null;
    releaseText('{}');
    await first; await tick();
    expect(posts).toBe(1);
    expect(btn.disabled).toBe(false);
    expect(btn.hasAttribute('aria-busy')).toBe(false);
  });

  it('source contracts: locks and focus records are wired', () => {
    const panel = readFileSync(
      'wp-content/themes/jaamstore/assets/js/admin-panel.js', 'utf8');
    expect(panel).toContain('form._jaamSubmitting = true');
    expect(panel).toContain('form._jaamConfirmed = false');
    expect(panel).toContain('btn._jaamHadFocus = true');
    expect(panel).toContain('announceSeq');
    const picker = readFileSync(
      'wp-content/themes/jaamstore/assets/js/admin-picker.js', 'utf8');
    expect(picker).toContain("event.key === 'Enter') event.preventDefault()");
    const tools = readFileSync(
      'wp-content/themes/jaamstore/assets/js/admin-tools.js', 'utf8');
    expect(tools).toContain("btn.setAttribute('aria-busy', 'true')");
  });
});
