// Phase 2 fix round 4 (B): panel/metabox UX — lazy focus +
// announce, collapsible gallery, toast close/pause, drag
// reset/drop-after-last/announce, Persian diff, draft percent
// warning, focal picker, colour empty state, counter cap,
// aria-invalid element. Fake DOM mirrors phase2-fix-round3-b.
import { describe, expect, it } from 'vitest';
import { readFileSync } from 'node:fs';
import { initPanel } from '../../wp-content/themes/jaamstore/assets/js/admin-panel.js';
import { initMetaboxes } from '../../wp-content/themes/jaamstore/assets/js/admin-metabox.js';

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
  const timers = []; const calls = []; const cleared = [];
  const win = {
    jaamPanel: { nonce: 'n1', ajaxUrl: '/ajax', revisionToken: 't0', strings: {} },
    location: { hash, origin: 'https://example.test', reload: () => {} },
    history: { replaceState: (a, b, url) => { win._hash = url; } },
    confirm: () => true, FormData: FakeFormData,
    Event: class { constructor(type, opts) { this.type = type; this.opts = opts; } },
    setTimeout: (fn, ms) => { timers.push({ fn, ms, id: timers.length + 1 }); return timers.length; },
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

function lazyPanel(fetchImpl) {
  const p = buildRoot({ fetchImpl });
  const announcer = el(p.doc, 'p', { 'data-jaam-announcer': '' });
  p.root.appendChild(announcer);
  const status = el(p.doc, 'p', { role: 'status' });
  const loadBtn = el(p.doc, 'button', { 'data-jaam-lazy-tab-load': 'home' });
  const placeholder = el(p.doc, 'div', { 'data-jaam-lazy-tab': 'home' },
    [status, loadBtn]);
  const home = p.section('home', [placeholder]);
  home.setAttribute('data-jaam-tab-label', 'صفحه اصلی');
  const heading = el(p.doc, 'h2', { 'data-jaam-tab-heading': '', tabindex: '-1' });
  Object.defineProperty(home, 'innerHTML', {
    set() { home.children = []; home.appendChild(heading); },
    get() { return ''; },
  });
  p.root.appendChild(p.link('identity'));
  p.root.appendChild(p.link('home'));
  p.root.appendChild(p.section('identity'));
  p.root.appendChild(home);
  return { ...p, announcer, loadBtn, home, heading, status };
}

describe('fix round 4 B: lazy tab focus + announce', () => {
  it('manual load moves focus to heading and announces', async () => {
    const p = lazyPanel(async () => ({ ok: true, status: 200,
      json: async () => ({ success: true, data: { html: '<h2>home</h2>' } }) }));
    initPanel(p.doc, p.win);
    p.loadBtn.focus();
    await p.loadBtn.dispatch('click');
    await tick(); await tick();
    expect(p.doc.activeElement).toBe(p.heading);
    expect(p.announcer.textContent).toContain('بارگذاری شد');
  });

  it('failure announces honest Persian error, focus stays', async () => {
    const p = lazyPanel(async () => ({ ok: false, status: 403,
      json: async () => ({ success: false,
        data: { message: 'مشاهده این بخش برای حساب شما مجاز نیست.' } }) }));
    initPanel(p.doc, p.win);
    p.loadBtn.focus();
    await p.loadBtn.dispatch('click');
    await tick(); await tick();
    expect(p.announcer.textContent).toContain('مجاز نیست');
    expect(p.loadBtn.disabled).toBe(false);
    expect(p.doc.activeElement).toBe(p.loadBtn);
  });
});

describe('fix round 4 B: gallery, toast, drag', () => {
  it('gallery collapses, opener never disabled, focus in/out', async () => {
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
    const current = el(p.doc, 'input', {
      type: 'hidden', name: 'fields[hero][preset]',
      'data-jaam-preset-current': '', value: '',
    });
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
    await open.dispatch('click');
    expect(open.disabled).toBe(false);
    expect(open.getAttribute('aria-expanded')).toBe('true');
    expect(p.doc.activeElement).toBe(slot.querySelector('[data-jaam-preset]'));
    await open.dispatch('click'); // collapse
    expect(slot.hidden).toBe(true);
    expect(open.getAttribute('aria-expanded')).toBe('false');
    await open.dispatch('click'); // reopen, no duplicate clone
    expect(slot.hidden).toBe(false);
    expect(slot.querySelectorAll('[data-jaam-preset]').length).toBe(2);
  });

  it('toast has close button and pauses on hover/focus', async () => {
    const p = buildRoot({
      fetchImpl: async () => ({ ok: false, status: 500,
        json: async () => ({ success: false, data: { message: 'خطا' } }) }),
    });
    const text = el(p.doc, 'span', { 'data-jaam-toast-text': '' });
    const close = el(p.doc, 'button', { 'data-jaam-toast-close': '' });
    p.toast.append(text, close);
    const loadBtn = el(p.doc, 'button', { 'data-jaam-lazy-tab-load': 'home' });
    const placeholder = el(p.doc, 'div', { 'data-jaam-lazy-tab': 'home' },
      [el(p.doc, 'p', { role: 'status' }), loadBtn]);
    p.root.appendChild(p.link('identity'));
    p.root.appendChild(p.link('home'));
    p.root.appendChild(p.section('identity'));
    p.root.appendChild(p.section('home', [placeholder]));
    initPanel(p.doc, p.win);
    await loadBtn.dispatch('click');
    await tick(); await tick();
    expect(p.toast.hidden).toBe(false);
    expect(text.textContent).toContain('خطا');
    await p.toast.dispatch('mouseenter'); // pause: timer cleared
    expect(p.cleared.length).toBeGreaterThan(0);
    await close.dispatch('click');
    expect(p.toast.hidden).toBe(true);
    expect(text.textContent).toBe('');
  });

  it('drag: mouseup resets, drop after last appends + announces', async () => {
    const p = buildRoot();
    const mkItem = (i) => el(p.doc, 'div', { 'data-jaam-repeater-item': '' }, [
      el(p.doc, 'legend', { 'data-jaam-repeater-legend': '' }),
      el(p.doc, 'div', { class: 'jaam-repeater-tools' }, [
        el(p.doc, 'button', { 'data-jaam-repeater-drag': '' }),
        el(p.doc, 'button', { 'data-jaam-repeater-up': '' }),
        el(p.doc, 'button', { 'data-jaam-repeater-down': '' }),
        el(p.doc, 'button', { 'data-jaam-repeater-remove': '' }),
      ]),
      el(p.doc, 'input', { name: `fields[links][${i}][label]` }),
    ]);
    const items = [mkItem(0), mkItem(1), mkItem(2)];
    const wrap = el(p.doc, 'div', { 'data-jaam-repeater-items': '' }, items);
    const state = el(p.doc, 'span', { 'data-jaam-save-state': '' });
    const repeater = el(p.doc, 'div', {
      'data-jaam-repeater': '', 'data-jaam-max-items': '5',
      'data-jaam-repeater-label': 'لینک',
    }, [wrap, el(p.doc, 'button', { 'data-jaam-repeater-add': '' })]);
    const form = el(p.doc, 'form', { 'data-jaam-tab-form': 'identity' },
      [repeater, state]);
    p.root.appendChild(p.link('identity'));
    p.root.appendChild(p.section('identity', [form]));
    initPanel(p.doc, p.win);
    const handle = items[0].querySelector('[data-jaam-repeater-drag]');
    await handle.dispatch('mousedown');
    expect(items[0].getAttribute('draggable')).toBe('true');
    await handle.dispatch('mouseup'); // no drag happened
    expect(items[0].getAttribute('draggable')).toBe('false');
    await handle.dispatch('mousedown');
    await handle.dispatch('dragstart');
    await wrap.dispatch('drop'); // below last row
    expect(wrap.children[2]).toBe(items[0]);
    expect(state.textContent).toContain('جایگاه ۳ از ۳');
  });
});

describe('fix round 4 B: diff, draft percent, focal, colour, counter', () => {
  it('import diff: Persian label, nested values, focus', async () => {
    const p = buildRoot({
      fetchImpl: async () => ({ ok: true, status: 200,
        json: async () => ({ success: true, data: {
          apply_token: 'tok',
          diff: [
            { field: 'brand_name', label: 'نام برند', change: 'changed',
              before: 'الف', after: 'ب' },
            { field: 'hero_slides', label: 'اسلایدهای هیرو', change: 'changed',
              before: [{ title: 'یک' }], after: [{ title: 'دو' }, { title: 'سه' }] },
            { field: 'back_to_top_enabled', label: 'دکمه بازگشت',
              change: 'changed', before: true, after: false },
          ],
        } }) }),
    });
    const file = el(p.doc, 'input', { 'data-jaam-import-file': '' });
    file.files = [{ text: async () => '{}' }];
    const diff = el(p.doc, 'div', { 'data-jaam-import-diff': '', tabindex: '-1' });
    diff.hidden = true;
    const dry = el(p.doc, 'button', { 'data-jaam-import-dry-run': '' });
    const apply = el(p.doc, 'button', { 'data-jaam-import-apply': '' });
    const tools = el(p.doc, 'div', {}, [file, dry, diff, apply]);
    p.root.appendChild(p.link('tools'));
    p.root.appendChild(p.section('tools', [tools]));
    initPanel(p.doc, p.win);
    for (let i = 0; i < 30; i += 1) await tick(); // lazy tools chunk (C split)
    await dry.dispatch('click');
    await tick(); await tick();
    expect(diff.textContent).toContain('نام برند');
    expect(diff.textContent).not.toContain('brand_name');
    expect(diff.textContent).not.toContain('[object Object]');
    expect(diff.textContent).toContain('۲ مورد');
    expect(diff.textContent).toContain('روشن');
    expect(p.doc.activeElement).toBe(diff);
  });

  it('draft with multiple percents warns last-wins', async () => {
    const p = buildRoot();
    const box = (id) => {
      const b = el(p.doc, 'input',
        { type: 'checkbox', 'data-jaam-price-select': '', value: String(id) });
      b.value = String(id); return b;
    };
    const input = (name, value) => {
      const i = el(p.doc, 'input', { name }); i.value = value; return i;
    };
    const form = el(p.doc, 'form', { 'data-jaam-price-form': '' }, [
      el(p.doc, 'span', { 'data-jaam-price-selected-count': '' }),
      box(11), box(12),
      input('jaam_regular[11]', '100'), input('jaam_regular[12]', '200'),
      input('jaam_percent_regular', ''), input('jaam_percent_sale', ''),
    ]);
    const draft = {
      11: { regular_price: 90, percent_regular: -10 },
      12: { regular_price: 180, percent_regular: -20 },
    };
    const applyBtn = el(p.doc, 'button', { 'data-jaam-price-draft-apply': '' });
    const holder = el(p.doc, 'div',
      { 'data-jaam-price-draft': JSON.stringify(draft) }, [applyBtn]);
    p.root.appendChild(p.link('shop'));
    p.root.appendChild(p.section('shop', [form, holder]));
    initPanel(p.doc, p.win);
    await applyBtn.dispatch('click');
    for (let i = 0; i < 30 && !p.toast.textContent.includes('چند درصد'); i += 1) {
      await tick(); // lazy price chunk (C split)
    }
    expect(p.toast.textContent).toContain('چند درصد متفاوت');
    expect(form.querySelector('[name="jaam_percent_regular"]').value).toBe(-20);
  });

  it('focal click sets axes + marker; colour empty class; counter cap', async () => {
    const p = buildRoot();
    const img = el(p.doc, 'img', { 'data-jaam-image-preview': '' });
    img._rect = { left: 0, top: 0, width: 200, height: 100 };
    const marker = el(p.doc, 'span', { 'data-jaam-focal-marker': '' });
    const focalWrap = el(p.doc, 'span', { 'data-jaam-focal-wrap': '' }, [img, marker]);
    const axis = (name) => {
      const i = el(p.doc, 'input',
        { name: `fields[hero][${name}]`, 'data-jaam-focal-axis': name });
      i.value = '50'; return i;
    };
    const fx = axis('focal_x'); const fy = axis('focal_y');
    const imageField = el(p.doc, 'div', { 'data-jaam-image-field': '' },
      [focalWrap, fx, fy]);
    const picker = el(p.doc, 'input',
      { type: 'color', 'data-jaam-color-picker': '' });
    const hex = el(p.doc, 'input', { type: 'text', 'data-jaam-color-text': '' });
    const colorField = el(p.doc, 'span',
      { class: 'jaam-color-field is-empty' }, [picker, hex]);
    const capped = el(p.doc, 'input',
      { type: 'text', 'data-jaam-max-length': '3', maxlength: '3' });
    capped.value = 'ابپ';
    const counter = el(p.doc, 'span', { 'data-jaam-counter': '' });
    const cappedWrap = el(p.doc, 'div', {}, [capped, counter]);
    p.root.appendChild(p.link('identity'));
    p.root.appendChild(p.section('identity',
      [imageField, colorField, cappedWrap]));
    initPanel(p.doc, p.win);
    expect(counter.textContent).toContain('به سقف رسیدید');
    await img.dispatch('click', { clientX: 50, clientY: 75 });
    expect(fx.value).toBe('25');
    expect(fy.value).toBe('75');
    expect(marker.style.left).toBe('25%');
    expect(marker.style.top).toBe('75%');
    hex.value = '#112233';
    await hex.dispatch('input');
    expect(colorField.classList.contains('is-empty')).toBe(false);
    hex.value = '';
    await hex.dispatch('input');
    expect(colorField.classList.contains('is-empty')).toBe(true);
  });

  it('aria-invalid lands on fieldset, not the media button', async () => {
    const p = buildRoot({
      fetchImpl: async () => ({ ok: false, status: 422,
        json: async () => ({ success: false, data: {
          message: 'ذخیره نشد', errors: { hero_image: 'تصویر لازم است' },
        } }) }),
    });
    const pick = el(p.doc, 'button',
      { 'data-jaam-media-pick': '', 'data-jaam-error-target': '' });
    const fieldset = el(p.doc, 'fieldset',
      { 'data-jaam-field': 'hero_image' }, [
        el(p.doc, 'legend', {}), pick,
        el(p.doc, 'p', { class: 'jaam-error', id: 'jaam-field-hero_image-error' }),
      ]);
    const summary = el(p.doc, 'div', { 'data-jaam-error-summary': '' });
    const form = el(p.doc, 'form', { 'data-jaam-tab-form': 'home' },
      [summary, fieldset,
        el(p.doc, 'button', { 'data-jaam-save': '', 'data-jaam-can-save': '1' }),
        el(p.doc, 'span', { 'data-jaam-save-state': '' })]);
    form._entries = [];
    p.root.appendChild(p.link('home'));
    p.root.appendChild(p.section('home', [form]));
    initPanel(p.doc, p.win);
    await form.dispatch('submit');
    await tick(); await tick();
    expect(fieldset.getAttribute('aria-invalid')).toBe('true');
    expect(pick.getAttribute('aria-invalid')).toBeNull();
  });
});

describe('fix round 4 B: metabox badge + focal', () => {
  function metaboxDoc() {
    const holder = {};
    const doc = {
      activeElement: null, _listeners: {},
      createElement: (tag) => new FakeEl(tag, doc),
      querySelector: (sel) => queryAll(holder.root, sel)[0] ?? null,
      querySelectorAll: (sel) => queryAll(holder.root, sel),
      addEventListener: (type, fn) => { (doc._listeners[type] ??= []).push(fn); },
    };
    const root = new FakeEl('body', doc);
    holder.root = root; doc.root = root; doc.body = root;
    const win = {
      _listeners: {},
      addEventListener: (type, fn) => { win._listeners[type] = fn; },
      Event: class { constructor(type) { this.type = type; } },
      wp: { media: () => {
        const frame = {
          on: (ev, fn) => { frame._select = fn; },
          open: () => frame._select(),
          state: () => ({ get: () => ({ first: () => ({
            toJSON: () => ({ id: 42, url: 'https://x.test/badge.png', alt: '' }),
          }) }) }),
        };
        return frame;
      } },
    };
    return { doc, win, root };
  }

  it('badge pick shows preview, clear removes it', async () => {
    const { doc, win, root } = metaboxDoc();
    const input = el(doc, 'input',
      { type: 'hidden', name: 'jaam_meta[_jaam_trust_badges][0][image_id]',
        'data-jaam-badge-image-id': '' });
    const preview = el(doc, 'img', { 'data-jaam-badge-preview': '' });
    preview.hidden = true;
    const empty = el(doc, 'span', { 'data-jaam-badge-empty': '' });
    const pick = el(doc, 'button', { 'data-jaam-media-pick-row': '' });
    const clear = el(doc, 'button', { 'data-jaam-badge-image-clear': '' });
    clear.disabled = true;
    const row = el(doc, 'div', { 'data-jaam-row': '' },
      [input, preview, empty, pick, clear]);
    const box = el(doc, 'div', { class: 'jaam-metabox' }, [row]);
    root.appendChild(box);
    initMetaboxes(doc, win);
    await pick.dispatch('click');
    expect(input.value).toBe(42);
    expect(preview.hidden).toBe(false);
    expect(preview.src).toContain('badge.png');
    expect(clear.disabled).toBe(false);
    await clear.dispatch('click');
    expect(input.value).toBe('');
    expect(preview.hidden).toBe(true);
    expect(empty.hidden).toBe(false);
    expect(clear.disabled).toBe(true);
    expect(doc.activeElement).toBe(pick);
  });

  it('metabox focal click sets axes + marker', async () => {
    const { doc, win, root } = metaboxDoc();
    const img = el(doc, 'img', { 'data-jaam-image-preview': '' });
    img._rect = { left: 0, top: 0, width: 100, height: 100 };
    const marker = el(doc, 'span', { 'data-jaam-focal-marker': '' });
    const axis = (name) => {
      const i = el(doc, 'input', {
        name: `jaam_meta[_jaam_contact_store_image][${name}]`,
        'data-jaam-focal-axis': name,
      });
      i.value = '50'; return i;
    };
    const fx = axis('focal_x'); const fy = axis('focal_y');
    const field = el(doc, 'fieldset', { 'data-jaam-image-field': '' },
      [img, marker, fx, fy]);
    root.appendChild(el(doc, 'div', { class: 'jaam-metabox' }, [field]));
    initMetaboxes(doc, win);
    await img.dispatch('click', { clientX: 10, clientY: 90 });
    expect(fx.value).toBe('10');
    expect(fy.value).toBe('90');
    expect(marker.style.left).toBe('10%');
  });

  it('source contracts: mobile cards + switch + thead accessible', () => {
    const css = readFileSync(
      'wp-content/themes/jaamstore/assets/css/admin-panel.css', 'utf8');
    expect(css).toContain('.jaam-price-diff td::before');
    expect(css).toContain('clip-path: inset(50%)');
    expect(css).not.toContain('.jaam-price-table thead { display: none; }');
    expect(css).toContain("input[type='checkbox']:checked::after");
    expect(css).toContain('.jaam-toast-close');
  });
});

describe('fix round 4 E: migration banner dismiss', () => {
  it('hides only on confirmed server answer, posts the action', async () => {
    const p = buildRoot();
    const banner = el(p.doc, 'div', { 'data-jaam-migration-banner': '' });
    const btn = el(p.doc, 'button', { 'data-jaam-migration-dismiss': '' });
    banner.appendChild(btn);
    p.root.appendChild(banner);
    p.root.appendChild(p.link('identity'));
    p.root.appendChild(p.section('identity'));
    initPanel(p.doc, p.win);
    await btn.dispatch('click');
    await tick(); await tick();
    expect(banner.hidden).toBe(true);
    const actions = p.calls.flatMap((c) => c.entries
      .filter(([k]) => k === 'action').map(([, v]) => v));
    expect(actions).toContain('jaam_panel_dismiss_migration');
  });

  it('failure keeps the banner visible', async () => {
    const p = buildRoot({ fetchImpl: async () => ({ ok: false, status: 500,
      json: async () => ({ success: false,
        data: { message: 'ثبت گزارش انجام نشد.' } }) }) });
    const banner = el(p.doc, 'div', { 'data-jaam-migration-banner': '' });
    const btn = el(p.doc, 'button', { 'data-jaam-migration-dismiss': '' });
    banner.appendChild(btn);
    p.root.appendChild(banner);
    p.root.appendChild(p.link('identity'));
    p.root.appendChild(p.section('identity'));
    initPanel(p.doc, p.win);
    await btn.dispatch('click');
    await tick(); await tick();
    expect(banner.hidden).toBe(false);
  });
});
