// Phase 2 fix round 7 (B): price-result kind labels + Persian
// error map (PHP), continue-form lock/busy, picker note
// restore/no-load-announce, focus-steal guards, focal empty
// axis + decimal, progress pct99 + claim_lost slice cap.
import { describe, expect, it } from 'vitest';
import { readFileSync } from 'node:fs';
import { initPanel, toFaDigits } from '../../wp-content/themes/jaamstore/assets/js/admin-panel.js';
import { createItemSearch } from '../../wp-content/themes/jaamstore/assets/js/admin-picker.js';
import { createApplyTools } from '../../wp-content/themes/jaamstore/assets/js/admin-apply.js';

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


describe('fix round 7 B: continue forms lock/busy', () => {
  it('second submit swallowed, button busy/disabled, first native', async () => {
    const p = buildRoot();
    const form = el(p.doc, 'form', { 'data-jaam-continue-submit': '' });
    const btn = el(p.doc, 'button', { type: 'submit' });
    form.appendChild(btn);
    p.root.append(p.link('shop'), p.section('shop', [form]));
    initPanel(p.doc, p.win);
    let prevented1 = false;
    await form.dispatch('submit', { preventDefault() { prevented1 = true; } });
    expect(prevented1).toBe(false); // native post proceeds
    expect(btn.disabled).toBe(true);
    expect(btn.getAttribute('aria-busy')).toBe('true');
    let prevented2 = false;
    await form.dispatch('submit', { preventDefault() { prevented2 = true; } });
    expect(prevented2).toBe(true);
  });
});

describe('fix round 7 B: picker note restore + silent load', () => {
  function setup() {
    const p = buildRoot();
    const field = el(p.doc, 'div', { 'data-jaam-field': 'hero_product_id' },
      [el(p.doc, 'label', {})]);
    const input = el(p.doc, 'input', {
      'data-jaam-item-search': 'product',
      'data-jaam-current-title': 'گوشی تست',
    });
    input.value = '7';
    field.appendChild(input);
    p.root.appendChild(field);
    const timers = [];
    const win = { ...p.win,
      setTimeout: (fn, ms) => { timers.push({ fn, ms }); return timers.length; },
      clearTimeout: () => {} };
    createItemSearch({ doc: p.doc, win,
      post: async () => ({ ok: true, data: { items: [{ id: 9, title: 'تازه' }] } }) })(input);
    return { p, input, timers,
      search: field.querySelector('input[type="search"]'),
      note: field.querySelector('[role="status"]'),
      flush: async () => { while (timers.length) await timers.shift().fn(); } };
  }

  it('clearing search restores current-selection note', async () => {
    const s = setup();
    expect(s.note.textContent).toContain('انتخاب فعلی: گوشی تست');
    s.search.value = 'گو';
    await s.search.dispatch('input');
    expect(s.note.textContent).toContain('در حال جستجو');
    await s.flush();
    expect(s.note.textContent).toContain('۱ مورد پیدا شد');
    s.search.value = '';
    await s.search.dispatch('input');
    expect(s.note.hidden).toBe(false);
    expect(s.note.textContent).toContain('انتخاب فعلی: گوشی تست');
    // One char then delete: same restore.
    s.search.value = 'گ';
    await s.search.dispatch('input');
    expect(s.note.textContent).toContain('دست‌کم دو حرف');
    s.search.value = '';
    await s.search.dispatch('input');
    expect(s.note.textContent).toContain('انتخاب فعلی: گوشی تست');
  });

  it('note is populated before live region enters DOM', () => {
    const src = readFileSync(
      'wp-content/themes/jaamstore/assets/js/admin-picker.js', 'utf8');
    expect(src.indexOf('showCurrent();'))
      .toBeLessThan(src.indexOf('wrap.append(search, results, note, clearBtn)'));
  });
});

describe('fix round 7 B: focus-steal guards', () => {
  it('banner failure/success never pull focus from elsewhere', async () => {
    let release;
    const p = buildRoot({
      fetchImpl: () => new Promise((r) => { release = r; }),
    });
    const btn = el(p.doc, 'button', { 'data-jaam-migration-dismiss': '' });
    const banner = el(p.doc, 'div', { 'data-jaam-migration-banner': '' }, [btn]);
    const heading = el(p.doc, 'h1', { 'data-jaam-panel-heading': '' });
    const outside = el(p.doc, 'a', {}); // WP admin menu stand-in
    p.root.append(heading, banner, p.link('identity'), p.section('identity'));
    initPanel(p.doc, p.win);
    btn.focus();
    const pending = btn.dispatch('click');
    await tick();
    expect(btn.disabled).toBe(true);
    outside.focus(); // user moved away while waiting
    release({ ok: false, status: 500,
      json: async () => ({ success: false, data: { message: 'خطا' } }) });
    await pending; await tick();
    expect(btn.disabled).toBe(false);
    expect(p.doc.activeElement).toBe(outside);
  });

  it('banner success with focus lost to body lands on heading', async () => {
    const p = buildRoot();
    const btn = el(p.doc, 'button', { 'data-jaam-migration-dismiss': '' });
    const banner = el(p.doc, 'div', { 'data-jaam-migration-banner': '' }, [btn]);
    const heading = el(p.doc, 'h1', { 'data-jaam-panel-heading': '' });
    p.root.append(heading, banner, p.link('identity'), p.section('identity'));
    initPanel(p.doc, p.win);
    btn.focus();
    await btn.dispatch('click');
    await tick();
    expect(banner.hidden).toBe(true);
    expect(p.doc.activeElement).toBe(heading);
  });

  it('apply failure does not steal focus from elsewhere', async () => {
    const p = buildRoot();
    const form = el(p.doc, 'form', {});
    form.action = '/apply';
    const btn = el(p.doc, 'button', { type: 'submit' });
    form.appendChild(btn);
    p.root.appendChild(form);
    btn.focus();
    const outside = el(p.doc, 'a', {});
    const win = { ...p.win, fetch: async () => {
      outside.focus();
      return { ok: false, json: async () => ({}) };
    } };
    const done = await createApplyTools(
      { win, doc: p.doc, announce: () => {} }).applyChunked(form);
    expect(done).toBe(false);
    expect(btn.disabled).toBe(false);
    expect(p.doc.activeElement).toBe(outside);
  });
});

describe('fix round 7 B: focal empty axis + decimal', () => {
  it('empty axis never jumps marker; decimal announce is Persian', async () => {
    const p = buildRoot();
    const announcer = el(p.doc, 'p', { 'data-jaam-announcer': '' });
    const wrap = el(p.doc, 'div', { 'data-jaam-image-field': '' });
    const img = el(p.doc, 'img', { 'data-jaam-image-preview': '' });
    const marker = el(p.doc, 'span', { 'data-jaam-focal-marker': '' });
    marker.style.left = '30%'; marker.style.top = '70%';
    const fx = el(p.doc, 'input', { 'data-jaam-focal-axis': 'focal_x' });
    const fy = el(p.doc, 'input', { 'data-jaam-focal-axis': 'focal_y' });
    fx.value = ''; fy.value = '40'; // empty x, valid y
    const label = el(p.doc, 'label', {}, [img]);
    const preset = el(p.doc, 'input', { 'data-jaam-preset': '', value: 'a.webp' });
    preset.value = 'a.webp'; preset.checked = true;
    label.appendChild(preset);
    const controls = el(p.doc, 'div', { 'data-jaam-focal-controls': '' }, [fx, fy]);
    wrap.append(label, marker, controls);
    p.root.append(announcer, p.link('identity'), p.section('identity', [wrap]));
    initPanel(p.doc, p.win);
    await preset.dispatch('change');
    expect(marker.style.left).toBe('30%'); // empty axis: no jump to 0%
    expect(marker.style.top).toBe('40%');
    fx.value = '33.5';
    await fx.dispatch('change');
    expect(marker.style.left).toBe('33.5%');
    expect(announcer.textContent).toContain('۳۳٫۵');
    expect(announcer.textContent).not.toContain('۳۳.۵');
    expect(toFaDigits(33.5)).toBe('۳۳٫۵');
    expect(toFaDigits('صفحه 2 از 10')).toBe('صفحه ۲ از ۱۰');
  });

  it('metabox mirror guards empty axis too', () => {
    const src = readFileSync(
      'wp-content/themes/jaamstore/assets/js/admin-metabox.js', 'utf8');
    expect(src).toContain("String(raw ?? '').trim() && Number.isFinite(v)");
  });
});

describe('fix round 7 B: progress pct99 + claim_lost slices', () => {
  function applySetup(fetchImpl) {
    const p = buildRoot();
    const form = el(p.doc, 'form', {});
    form.action = '/apply';
    const btn = el(p.doc, 'button', { type: 'submit' });
    const status = el(p.doc, 'p', { 'data-jaam-apply-progress': '' });
    form.append(btn, status);
    p.root.appendChild(form);
    const win = { ...p.win, setTimeout: (fn) => { fn(); return 1; },
      fetch: fetchImpl };
    return { p, form, status,
      tools: createApplyTools({ win, doc: p.doc, announce: () => {} }) };
  }

  it('999/1000 reads ۹۹٪, never ۱۰۰٪ before seal', async () => {
    let mid = '';
    let n = 0;
    const s2 = applySetup(async () => {
      n += 1;
      if (n === 1) return { ok: true, json: async () => ({ data: {
        ok: true, complete: false, progress: { done: 999, total: 1000 } } }) };
      mid = s2.status.textContent;
      return { ok: true, json: async () => ({ data: { ok: true, complete: true } }) };
    });
    await s2.tools.applyChunked(s2.form);
    expect(mid).toContain('(۹۹٪)');
    expect(mid).not.toContain('۱۰۰٪');
  });

  it('claim_lost waits do not eat the 60-slice cap', async () => {
    let slices = 0;
    const s = applySetup(async () => {
      slices += 1;
      // Alternate claim_lost / progress: 60 progress slices
      // need 119 calls; waits must not consume the cap.
      if (slices % 2 === 1 && slices < 119) {
        return { ok: false, json: async () => ({ data: {
          ok: false, error: 'claim_lost' } }) };
      }
      const done = Math.ceil(slices / 2);
      return { ok: true, json: async () => ({ data: {
        ok: true, complete: done >= 60,
        progress: { done, total: 60 } } }) };
    });
    await expect(s.tools.applyChunked(s.form)).resolves.toBe(true);
    expect(slices).toBe(119);
  });
});
