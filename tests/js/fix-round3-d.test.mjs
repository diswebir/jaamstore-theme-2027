// Phase 2 fix round 3, agent D (QA): admin-metabox branch coverage.
// Audit round 3 QA: metabox branch 61.83% with floor 61 (margin
// 0.83, under the governing 70). These tests exercise the branches
// the panel-DOM suite never reached — trust-badge raw clear
// (stored/server-checkbox/injected), card/orb/article preview
// variants, preset radio change, media pick/clear edges — so the
// floor can ratchet up on evidence, not on lowering.
// Fake DOM harness mirrors phase2-panel-dom (no jsdom in lockfile).
import { describe, expect, it } from 'vitest';
import { initMetaboxes } from '../../wp-content/themes/jaamstore/assets/js/admin-metabox.js';

function matchCompound(el, compound) {
  if (compound.includes(':checked') && !el.checked) return false;
  compound = compound.replace(':checked', '');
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


function build({ wp } = {}) {
  const holder = {};
  const doc = {
    activeElement: null, _listeners: {},
    createElement: (tag) => new FakeEl(tag, doc),
    querySelector: (s) => queryAll(holder.root, s)[0] ?? null,
    querySelectorAll: (s) => queryAll(holder.root, s),
    addEventListener: (t, fn) => { (doc._listeners[t] ??= []).push(fn); },
  };
  const root = new FakeEl('body', doc);
  holder.root = root; doc.root = root; doc.body = root;
  const win = {
    _listeners: {}, wp,
    Event: class { constructor(type) { this.type = type; } },
    addEventListener: (t, fn) => { win._listeners[t] = fn; },
  };
  const fire = async (type, target) => {
    const ev = { target, preventDefault() { this.defaultPrevented = true; } };
    for (const fn of doc._listeners[type] ?? []) await fn(ev);
    return ev;
  };
  const add = (...nodes) => nodes.forEach((n) => root.appendChild(n));
  return { doc, win, root, fire, add, el: (t, a, c) => el(doc, t, a, c) };
}
const tick = () => new Promise((r) => setTimeout(r, 0));

describe('metabox trust-badge raw clear branches', () => {
  function badgeScene({ stored = true, serverBox = false } = {}) {
    const b = build();
    const wrap = b.el('div', { class: 'jaam-metabox' });
    const raw = b.el('textarea', { name: 'jaam_meta[_jaam_trust_badge_raw]' });
    const desc = b.el('p', { class: 'description' });
    desc.textContent = stored ? 'نماد فعلی ثبت شده است' : 'نماد ثبت نشده';
    wrap.appendChild(desc); wrap.appendChild(raw);
    let box = null;
    if (serverBox) {
      box = b.el('input', { type: 'checkbox', 'data-jaam-badge-raw-clear': '',
        name: 'jaam_meta[_jaam_trust_badge_raw_clear]' });
      wrap.appendChild(box);
    }
    // a row so initMetaboxes does not early-return
    b.add(b.el('div', { 'data-jaam-row': '' }), wrap);
    initMetaboxes(b.doc, b.win);
    return { ...b, raw, box };
  }

  it('stored badge, no server checkbox: injects unnamed box; empty+unchecked submit drops the name (no-change)', async () => {
    const s = badgeScene();
    const injected = s.doc.querySelector('[data-jaam-badge-raw-clear]');
    expect(injected).not.toBeNull();
    expect(injected.name).toBe('');
    await s.fire('submit', s.root);
    expect(s.raw.hasAttribute('name')).toBe(false);
  });

  it('stored badge: non-empty raw keeps its name on submit', async () => {
    const s = badgeScene();
    s.raw.value = '<a href="https://trust.example">x</a>';
    await s.fire('submit', s.root);
    expect(s.raw.name).toBe('jaam_meta[_jaam_trust_badge_raw]');
  });

  it('stored badge: ticked clear box keeps the name (explicit clear reaches server)', async () => {
    const s = badgeScene();
    s.doc.querySelector('[data-jaam-badge-raw-clear]').checked = true;
    await s.fire('submit', s.root);
    expect(s.raw.name).toBe('jaam_meta[_jaam_trust_badge_raw]');
  });

  it('server-rendered clear checkbox is reused, not duplicated', async () => {
    const s = badgeScene({ serverBox: true });
    expect(s.doc.querySelectorAll('[data-jaam-badge-raw-clear]')).toHaveLength(1);
    await s.fire('submit', s.root);
    expect(s.raw.hasAttribute('name')).toBe(false);
  });

  it('no stored badge: no clear box injected, name untouched', async () => {
    const s = badgeScene({ stored: false });
    expect(s.doc.querySelector('[data-jaam-badge-raw-clear]')).toBeNull();
    await s.fire('submit', s.root);
    expect(s.raw.name).toBe('jaam_meta[_jaam_trust_badge_raw]');
  });
});

describe('metabox preview variants', () => {
  it('card preview: inquiry vs buyable, empty title fallback, caption', async () => {
    const b = build();
    const name = b.el('input', { name: 'jaam_meta[_jaam_short_name]', type: 'text' });
    const caption = b.el('input', { name: 'jaam_meta[_jaam_caption]', type: 'text' });
    const mode = b.el('select', { name: 'jaam_meta[_jaam_price_mode]' });
    const card = b.el('div', { 'data-jaam-card-preview': '' },
      [b.el('strong'), b.el('span'), b.el('span')]);
    b.add(b.el('div', { 'data-jaam-row': '' }), name, caption, mode, card);
    initMetaboxes(b.doc, b.win);
    expect(card.getAttribute('aria-hidden')).toBe('true');
    name.value = '  '; caption.value = 'زیرعنوان'; mode.value = 'inquiry';
    await name.dispatch('input');
    expect(card.children[0].textContent).toBe('نام محصول');
    expect(card.children[1].textContent).toBe('زیرعنوان');
    expect(card.children[2].textContent).toBe('استعلام از فروشگاه');
    name.value = 'گوشی'; mode.value = 'auto';
    await mode.dispatch('change');
    expect(card.children[0].textContent).toBe('گوشی');
    expect(card.children[2].textContent).toBe('قابل خرید / خودکار');
  });

  it('orb preview: label fallback, style class, preset change re-renders', async () => {
    const b = build();
    const label = b.el('input', { name: 'jaam_meta[_jaam_short_label]', type: 'text' });
    const style = b.el('select', { name: 'jaam_meta[_jaam_orb_style]' });
    const preset = b.el('input', { type: 'radio',
      name: 'jaam_meta[_jaam_cat_art][preset]', value: 'store/x.webp' });
    const orb = b.el('div', { 'data-jaam-orb-preview': '', class: 'jaam-orb-preview' },
      [b.el('span')]);
    b.add(b.el('div', { 'data-jaam-row': '' }), label, style, preset, orb);
    initMetaboxes(b.doc, b.win);
    label.value = ''; style.value = '';
    await label.dispatch('input');
    expect(orb.children[0].textContent).toBe('گوی دسته');
    expect(orb.className).toBe('jaam-orb-preview');
    label.value = 'موبایل'; style.value = 'sunset';
    await preset.dispatch('change');
    expect(orb.children[0].textContent).toBe('موبایل');
    expect(orb.className).toBe('jaam-orb-preview jaam-orb--sunset');
  });

  it('article preview follows #title, ignores empty title', async () => {
    const b = build();
    const title = b.el('input', { id: 'title', type: 'text' });
    const article = b.el('div', { 'data-jaam-article-preview': '' }, [b.el('strong')]);
    article.children[0].textContent = 'پیش‌فرض';
    b.add(b.el('div', { 'data-jaam-row': '' }), title, article);
    initMetaboxes(b.doc, b.win);
    title.value = '  ';
    await title.dispatch('input');
    expect(article.children[0].textContent).toBe('پیش‌فرض');
    title.value = 'مقاله تازه';
    await title.dispatch('input');
    expect(article.children[0].textContent).toBe('مقاله تازه');
  });
});

describe('metabox image-field preset/media edges', () => {
  function imageScene({ wp } = {}) {
    const b = build({ wp });
    const wrap = b.el('div', { class: 'jaam-metabox' });
    const field = b.el('div', { 'data-jaam-image-field': '' });
    const id = b.el('input', { type: 'hidden', 'data-jaam-image-id': '',
      name: 'jaam_meta[_jaam_cat_art][id]' });
    const preview = b.el('img', { 'data-jaam-image-preview': '' });
    const empty = b.el('span', { 'data-jaam-image-empty': '' });
    const clear = b.el('button', { type: 'button', 'data-jaam-media-clear': '' });
    const pick = b.el('button', { type: 'button', 'data-jaam-media-pick': '' });
    const alt = b.el('input', { type: 'text', name: 'jaam_meta[_jaam_cat_art][alt]' });
    const presetLabel = b.el('label');
    const thumb = b.el('img'); thumb.src = 'thumb.webp';
    const preset = b.el('input', { type: 'radio',
      name: 'jaam_meta[_jaam_cat_art][preset]', value: 'store/a.webp' });
    preset.value = 'store/a.webp';
    presetLabel.appendChild(preset); presetLabel.appendChild(thumb);
    const presetNone = b.el('input', { type: 'radio',
      name: 'jaam_meta[_jaam_cat_art][preset]', value: '' });
    presetNone.value = '';
    [id, preview, empty, clear, pick, alt, presetLabel, presetNone]
      .forEach((n) => field.appendChild(n));
    wrap.appendChild(field);
    b.add(b.el('div', { 'data-jaam-row': '' }), wrap);
    initMetaboxes(b.doc, b.win);
    return { ...b, field, id, preview, empty, clear, pick, alt, preset, presetNone };
  }

  it('initial sync: no image -> empty hint shown, clear disabled', () => {
    const s = imageScene();
    expect(s.empty.hidden).toBe(false);
    expect(s.clear.disabled).toBe(true);
  });

  it('preset checked with thumb: preview shows, attachment id cleared', async () => {
    const s = imageScene();
    s.id.value = '42';
    s.preset.checked = true;
    await s.fire('change', s.preset);
    expect(s.id.value).toBe('');
    expect(s.preview.src).toBe('thumb.webp');
    expect(s.preview.hidden).toBe(false);
    expect(s.clear.disabled).toBe(false);
  });

  it('preset none checked: preview hidden; unchecked preset is a no-op render', async () => {
    const s = imageScene();
    s.preview.src = 'x.webp'; s.preview.hidden = false;
    s.presetNone.checked = true;
    await s.fire('change', s.presetNone);
    expect(s.preview.hidden).toBe(true);
    expect(s.preview.hasAttribute('src')).toBe(false);
    s.preset.checked = false;
    await s.fire('change', s.preset);
    expect(s.preview.hidden).toBe(true);
  });

  it('media pick without wp.media opens the honest unavailable dialog', async () => {
    const s = imageScene();
    await s.fire('click', s.pick);
    await tick();
    const dialog = s.doc.querySelector('[data-jaam-confirm]');
    expect(dialog).not.toBeNull();
    expect(dialog.querySelector('[data-jaam-confirm-message]').textContent)
      .toContain('کتابخانه رسانه وردپرس در دسترس نیست');
    expect(s.id.value).toBe('');
  });

  it('clear cancelled keeps image; clear confirmed wipes id/alt/focal/decorative', async () => {
    const s = imageScene();
    s.id.value = '7'; s.alt.value = 'متن'; s.preview.src = 'y.webp';
    const focal = s.el('input', { type: 'text', name: 'jaam_meta[_jaam_cat_art][focal_x]' });
    focal.value = '10';
    const deco = s.el('input', { type: 'checkbox', name: 'jaam_meta[_jaam_cat_art][decorative]' });
    deco.checked = true;
    s.field.appendChild(focal); s.field.appendChild(deco);
    const pending = s.fire('click', s.clear);
    await tick();
    s.doc.querySelector('[data-jaam-confirm-cancel]').dispatch('click');
    await pending;
    expect(s.id.value).toBe('7');
    const pending2 = s.fire('click', s.clear);
    await tick();
    s.doc.querySelector('[data-jaam-confirm-ok]').dispatch('click');
    await pending2;
    expect(s.id.value).toBe('');
    expect(s.alt.value).toBe('');
    expect(focal.value).toBe('50');
    expect(deco.checked).toBe(false);
    expect(s.preview.hidden).toBe(true);
  });

  it('badge-row media pick without row input still labels the button via picker', async () => {
    let selectCb = null;
    const frame = {
      on: (ev, cb) => { if (ev === 'select') selectCb = cb; },
      open: () => {},
      state: () => ({ get: () => ({ first: () => ({ toJSON: () => ({ id: 99 }) }) }) }),
    };
    const b = build({ wp: { media: () => frame } });
    const row = b.el('div', { 'data-jaam-row': '' });
    const btn = b.el('button', { type: 'button', 'data-jaam-media-pick-row': '' });
    const input = b.el('input', { type: 'hidden', 'data-jaam-badge-image-id': '' });
    row.appendChild(btn); row.appendChild(input);
    b.add(row);
    initMetaboxes(b.doc, b.win);
    await b.fire('click', btn);
    selectCb();
    expect(String(input.value)).toBe('99');
    expect(btn.textContent).toContain('تغییر تصویر نماد');
  });

  it('click/change outside a metabox image field is ignored', async () => {
    const b = build();
    const stray = b.el('button', { type: 'button', 'data-jaam-media-pick': '' });
    const strayPreset = b.el('input', { type: 'radio', name: 'x[preset]', value: 'a' });
    strayPreset.checked = true;
    b.add(b.el('div', { 'data-jaam-row': '' }), stray, strayPreset);
    initMetaboxes(b.doc, b.win);
    await b.fire('click', stray);
    await b.fire('change', strayPreset);
    await b.fire('click', b.root);
    expect(b.doc.querySelector('[data-jaam-confirm]')?.open ?? false).toBe(false);
  });
});

describe('metabox repeater cap/counter/empty/reset (fix-round-3 code)', () => {
  function repeaterScene({ max = '2', values = ['مشکی'] } = {}) {
    const b = build();
    const container = b.el('div', { 'data-jaam-repeater': 'colors',
      'data-jaam-max-items': max });
    const empty = b.el('p', { 'data-jaam-repeater-empty': '' });
    container.appendChild(empty);
    const rows = values.map((v, i) => {
      const row = b.el('div', { 'data-jaam-row': '' });
      const legend = b.el('legend'); legend.textContent = `رنگ ${i + 1}`;
      const input = b.el('input', { type: 'text',
        name: `jaam_meta[_jaam_colors][${i}][name]`,
        'aria-describedby': `hint-${i} name-${i}-error`, 'aria-invalid': 'true' });
      input.value = v;
      const color = b.el('input', { type: 'color',
        name: `jaam_meta[_jaam_colors][${i}][hex]` });
      color.value = '#ff0000';
      const focal = b.el('input', { type: 'text',
        name: `jaam_meta[_jaam_colors][${i}][focal_x]` });
      focal.value = '10';
      const err = b.el('span', { class: 'jaam-field-error' });
      const remove = b.el('button', { type: 'button', 'data-jaam-remove': '' });
      [legend, input, color, focal, err, remove].forEach((n) => row.appendChild(n));
      container.appendChild(row);
      return row;
    });
    const counter = b.el('span', { 'data-jaam-repeater-counter': '' });
    const addBtn = b.el('button', { type: 'button', 'data-jaam-add': '' });
    const addWrap = b.el('p', {}, [counter, addBtn]);
    b.add(container, addWrap);
    initMetaboxes(b.doc, b.win);
    return { ...b, container, empty, rows, counter, addBtn };
  }

  it('initial sync: Persian counter, empty hidden with content, add enabled under cap', () => {
    const s = repeaterScene();
    expect(s.counter.textContent).toBe('جای ردیف ۱ از ۲');
    expect(s.empty.hidden).toBe(true);
    expect(s.addBtn.disabled).toBe(false);
  });

  it('add clones with full stale-state reset and disables at cap; cap add announces', async () => {
    const s = repeaterScene();
    await s.fire('click', s.addBtn);
    const rows = s.container.querySelectorAll('[data-jaam-row]');
    expect(rows).toHaveLength(2);
    const clone = rows[1];
    expect(clone.querySelector('input[type="text"]').value).toBe('');
    expect(clone.querySelector('input[type="color"]').value).toBe('#111111');
    expect(clone.querySelector('[name$="[focal_x]"]').value).toBe('50');
    expect(clone.querySelector('.jaam-field-error')).toBeNull();
    expect(clone.querySelector('input').hasAttribute('aria-invalid')).toBe(false);
    expect(s.counter.textContent).toBe('جای ردیف ۲ از ۲');
    expect(s.addBtn.disabled).toBe(true);
    await s.fire('click', s.addBtn);
    expect(s.container.querySelectorAll('[data-jaam-row]')).toHaveLength(2);
    expect(s.doc.querySelector('[data-jaam-metabox-live]').textContent)
      .toContain('سقف');
  });

  it('colour-only row counts as filled (r4); typing syncs ancestors', async () => {
    const s = repeaterScene({ values: [''] });
    // Fixture colour is #ff0000 (non-default): the row is not
    // empty even with a blank name (audit r4 UX metabox).
    expect(s.empty.hidden).toBe(true);
    const input = s.rows[0].querySelector('input[type="text"]');
    input.value = 'سفید';
    await s.fire('input', input);
    expect(s.empty.hidden).toBe(true);
    input.value = '  ';
    s.rows[0].querySelector('input[type="color"]').value = '#111111';
    await s.fire('change', input);
    expect(s.empty.hidden).toBe(false);
  });

  it('deleting every row keeps add working from the stashed template', async () => {
    const s = repeaterScene({ values: [''] });
    const pending = s.fire('click', s.rows[0].querySelector('[data-jaam-remove]'));
    await tick();
    s.doc.querySelector('[data-jaam-confirm-ok]')?.dispatch('click');
    await pending;
    expect(s.container.querySelectorAll('[data-jaam-row]')).toHaveLength(0);
    expect(s.empty.hidden).toBe(false);
    await s.fire('click', s.addBtn);
    const rows = s.container.querySelectorAll('[data-jaam-row]');
    expect(rows).toHaveLength(1);
    expect(rows[0].querySelector('input[type="text"]').value).toBe('');
  });

  it('no max-items: counter untouched and add never cap-disabled', async () => {
    const s = repeaterScene({ max: '', values: ['الف', 'ب', 'ج'] });
    expect(s.counter.textContent).toBe('');
    expect(s.addBtn.disabled).toBe(false);
    await s.fire('click', s.addBtn);
    expect(s.container.querySelectorAll('[data-jaam-row]')).toHaveLength(4);
  });
});
