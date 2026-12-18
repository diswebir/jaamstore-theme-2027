// Phase 2 fix round 3, agent C (metabox/perf): metabox repeater
// caps/counters/empty states in the DOM, clone stale-state
// reset (color/badge text/preset/focal/error), alt refresh on
// image swap, and preset-empty not hiding an attachment
// preview. Minimal fake DOM (no jsdom in the pinned lockfile),
// mirroring Metabox/Product.php + Service.php + Fields.php markup.
import { describe, expect, it } from 'vitest';
import { initMetaboxes } from '../../wp-content/themes/jaamstore/assets/js/admin-metabox.js';

function matchCompound(el, compound) {
  const not = compound.match(/:not\(\[([^\]]+)\]\)/);
  if (not && el.hasAttribute(not[1])) return false;
  const rest = compound.replace(/:not\([^)]+\)/g, '');
  const tag = rest.match(/^[a-zA-Z][\w-]*/);
  if (tag && el.tagName !== tag[0].toUpperCase()) return false;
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
function queryAll(scope, selector) {
  const chains = selector.split(',').map((s) => s.trim().split(/\s+/));
  const out = [];
  const walk = (el) => {
    for (const child of el.children) {
      const hit = chains.some((parts) => {
        if (!matchCompound(child, parts[parts.length - 1])) return false;
        let node = child.parentNode;
        for (let i = parts.length - 2; i >= 0; i -= 1) {
          while (node && !matchCompound(node, parts[i])) node = node.parentNode;
          if (!node) return false;
          node = node.parentNode;
        }
        return true;
      });
      if (hit) out.push(child);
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
    this.checked = false;
    this.selectedIndex = 0;
    this._text = '';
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
  get className() { return [...this._classes].join(' '); }
  set className(v) { this._classes = new Set(String(v).split(/\s+/).filter(Boolean)); }
  get id() { return this._attrs.get('id') ?? ''; }
  set id(v) { this._attrs.set('id', String(v)); }
  get name() { return this._attrs.get('name') ?? ''; }
  set name(v) { this._attrs.set('name', String(v)); }
  get textContent() { return this._text + this.children.map((c) => c.textContent).join(''); }
  set textContent(v) { this._text = String(v); this.children = []; }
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
    copy.checked = this.checked;
    copy.hidden = this.hidden;
    copy.disabled = this.disabled;
    copy.selectedIndex = this.selectedIndex;
    if (this.src !== undefined) copy.src = this.src;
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
    const ev = {
      target: this, currentTarget: this,
      preventDefault() { this.defaultPrevented = true; }, ...event,
    };
    const calls = [];
    let node = ev.target;
    while (node) {
      ev.currentTarget = node;
      for (const fn of node._listeners?.[type] ?? []) calls.push(fn(ev));
      node = node.parentNode;
    }
    for (const fn of this.ownerDocument?._listeners?.[type] ?? []) calls.push(fn(ev));
    return Promise.all(calls);
  }
  focus() { this.ownerDocument.activeElement = this; }
  dispatchEvent() { return true; }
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

function buildDoc() {
  const holder = {};
  const doc = {
    activeElement: null,
    _listeners: {},
    createElement: (tag) => new FakeEl(tag, doc),
    querySelector: (sel) => queryAll(holder.root, sel)[0] ?? null,
    querySelectorAll: (sel) => queryAll(holder.root, sel),
    addEventListener: (type, fn) => { (doc._listeners[type] ??= []).push(fn); },
  };
  const root = new FakeEl('body', doc);
  holder.root = root;
  doc.root = root;
  doc.body = root;
  const win = {
    _listeners: {},
    addEventListener: (type, fn) => { win._listeners[type] = fn; },
    Event: class { constructor(type) { this.type = type; } },
  };
  return { doc, win, root };
}

function colorRow(doc, i, name = '') {
  const nameInput = el(doc, 'input', {
    id: `jaam-color-name-${i}`, type: 'text',
    name: `jaam_meta[_jaam_colors][${i}][name]`,
  });
  nameInput.value = name;
  const hex = el(doc, 'input', {
    id: `jaam-color-hex-${i}`, type: 'color',
    name: `jaam_meta[_jaam_colors][${i}][hex]`,
  });
  hex.value = '#111111';
  return el(doc, 'div', { 'data-jaam-row': '', class: 'jaam-repeater-row' }, [
    el(doc, 'label', { for: `jaam-color-name-${i}` }),
    nameInput,
    el(doc, 'label', { for: `jaam-color-hex-${i}` }),
    hex,
    el(doc, 'button', { 'data-jaam-move': 'up', type: 'button', 'aria-label': `انتقال رنگ ${i + 1} به بالا` }),
    el(doc, 'button', { 'data-jaam-move': 'down', type: 'button', 'aria-label': `انتقال رنگ ${i + 1} به پایین` }),
    el(doc, 'button', { 'data-jaam-remove': '', type: 'button', 'aria-label': `حذف رنگ ${i + 1}` }),
  ]);
}

describe('metabox repeater caps/counters/empty (fix round 3 C)', () => {
  it('counter, empty state and add-disabled follow the cap; add after deleting all rows works', async () => {
    const { doc, win, root } = buildDoc();
    const empty = el(doc, 'p', { 'data-jaam-repeater-empty': '', class: 'description' });
    empty.textContent = 'هنوز رنگی ثبت نشده است';
    const repeater = el(doc, 'div', {
      'data-jaam-repeater': 'colors', 'data-jaam-max-items': '2',
      id: 'jaam-field-_jaam_colors',
    }, [empty, colorRow(doc, 0)]);
    const addBtn = el(doc, 'button', { 'data-jaam-add': '', type: 'button' });
    const counter = el(doc, 'span', { 'data-jaam-repeater-counter': '' });
    const addWrap = el(doc, 'p', {}, [addBtn, counter]);
    root.appendChild(el(doc, 'div', { class: 'jaam-metabox' }, [repeater, addWrap]));

    initMetaboxes(doc, win);
    const rows = () => repeater.children.filter((c) => c.hasAttribute('data-jaam-row'));
    expect(counter.textContent).toBe('جای ردیف ۱ از ۲');
    expect(empty.hidden).toBe(false); // blank slot, nothing stored
    expect(addBtn.disabled).toBe(false);
    // Boundary move buttons correct from first render.
    expect(rows()[0].querySelector('[data-jaam-move="up"]').disabled).toBe(true);
    expect(rows()[0].querySelector('[data-jaam-move="down"]').disabled).toBe(true);

    await addBtn.dispatch('click');
    expect(rows()).toHaveLength(2);
    expect(counter.textContent).toBe('جای ردیف ۲ از ۲');
    expect(addBtn.disabled).toBe(true); // at cap

    await addBtn.dispatch('click'); // even a forced click is capped
    expect(rows()).toHaveLength(2);

    // Typing content hides the empty state.
    const nameInput = rows()[0].querySelector('input[type="text"]');
    nameInput.value = 'مشکی';
    await nameInput.dispatch('input');
    expect(empty.hidden).toBe(true);

    // Removing the blank row re-enables add and updates counter.
    await rows()[1].querySelector('[data-jaam-remove]').dispatch('click');
    expect(rows()).toHaveLength(1);
    expect(counter.textContent).toBe('جای ردیف ۱ از ۲');
    expect(addBtn.disabled).toBe(false);

    // Delete the last (now blanked) row: empty state returns and
    // add still works from the stashed clean template.
    nameInput.value = '';
    await nameInput.dispatch('input');
    expect(empty.hidden).toBe(false);
    await rows()[0].querySelector('[data-jaam-remove]').dispatch('click');
    expect(rows()).toHaveLength(0);
    expect(counter.textContent).toBe('جای ردیف ۰ از ۲');
    expect(empty.hidden).toBe(false);
    await addBtn.dispatch('click');
    expect(rows()).toHaveLength(1);
    expect(rows()[0].querySelector('input[type="text"]').name)
      .toBe('jaam_meta[_jaam_colors][0][name]');
    expect(counter.textContent).toBe('جای ردیف ۱ از ۲');
  });

  it('clone resets color, badge text, preset, focal, alt and error state', async () => {
    const { doc, win, root } = buildDoc();
    const nameInput = el(doc, 'input', {
      type: 'text', name: 'jaam_meta[_jaam_trust_badges][0][id]',
      'aria-invalid': 'true',
      'aria-describedby': 'jaam-field-x-hint jaam-field-x-error',
    });
    nameInput.value = '123';
    const hex = el(doc, 'input', { type: 'color', name: 'jaam_meta[_jaam_colors][0][hex]' });
    hex.value = '#ff0000';
    const badgeId = el(doc, 'input', {
      type: 'hidden', 'data-jaam-badge-image-id': '',
      name: 'jaam_meta[_jaam_trust_badges][0][image_id]',
    });
    badgeId.value = '9';
    const badgeBtn = el(doc, 'button', { 'data-jaam-media-pick-row': '', type: 'button' });
    badgeBtn.textContent = 'تغییر تصویر نماد از رسانه';
    const presetNone = el(doc, 'input', {
      type: 'radio', name: 'jaam_meta[_jaam_cat_art][preset]', value: '',
    });
    const presetOrange = el(doc, 'input', {
      type: 'radio', name: 'jaam_meta[_jaam_cat_art][preset]', value: 'orange.webp',
    });
    presetOrange.value = 'orange.webp';
    presetOrange.checked = true;
    const focalX = el(doc, 'input', { type: 'number', name: 'jaam_meta[_jaam_cat_art][focal_x]' });
    focalX.value = '10';
    const focalY = el(doc, 'input', { type: 'number', name: 'jaam_meta[_jaam_cat_art][focal_y]' });
    focalY.value = '90';
    const alt = el(doc, 'input', { type: 'text', name: 'jaam_meta[_jaam_cat_art][alt]' });
    alt.value = 'متن قبلی';
    const error = el(doc, 'p', { class: 'jaam-field-error', id: 'jaam-field-x-error' });
    error.textContent = 'خطای ردیف مبدأ';
    const preview = el(doc, 'img', { 'data-jaam-image-preview': '', src: 'https://example.test/a.png' });
    preview.src = 'https://example.test/a.png';
    const row = el(doc, 'div', { 'data-jaam-row': '' }, [
      nameInput, hex, badgeId, badgeBtn, presetNone, presetOrange,
      focalX, focalY, alt, error, preview,
      el(doc, 'button', { 'data-jaam-remove': '', type: 'button' }),
    ]);
    const repeater = el(doc, 'div', {
      'data-jaam-repeater': 'badges', 'data-jaam-max-items': '6',
    }, [row]);
    const addBtn = el(doc, 'button', { 'data-jaam-add': '', type: 'button' });
    const counter = el(doc, 'span', { 'data-jaam-repeater-counter': '' });
    root.appendChild(el(doc, 'div', { class: 'jaam-metabox' },
      [repeater, el(doc, 'p', {}, [addBtn, counter])]));

    initMetaboxes(doc, win);
    await addBtn.dispatch('click');
    const clone = repeater.children[1];
    expect(clone).toBeDefined();
    expect(clone.querySelector('input[type="color"]').value).toBe('#111111');
    expect(clone.querySelector('[data-jaam-media-pick-row]').textContent)
      .toBe('انتخاب تصویر نماد از رسانه');
    expect(clone.querySelector('[data-jaam-badge-image-id]').value).toBe('');
    const radios = clone.querySelectorAll('input[type="radio"]');
    expect(radios[0].checked).toBe(true); // «بدون تصویر آماده»
    expect(radios[1].checked).toBe(false);
    const focals = clone.querySelectorAll('input[type="number"]');
    expect(focals.map((f) => f.value)).toEqual(['50', '50']);
    expect(clone.querySelector('[name$="[alt]"]').value).toBe('');
    expect(clone.querySelector('.jaam-field-error')).toBeNull();
    const clonedName = clone.querySelector('input[type="text"]');
    expect(clonedName.value).toBe('');
    expect(clonedName.getAttribute('aria-invalid')).toBeNull();
    expect(clonedName.getAttribute('aria-describedby')).not.toContain('-error');
    const clonedPreview = clone.querySelector('[data-jaam-image-preview]');
    expect(clonedPreview.hidden).toBe(true);
    expect(clonedPreview.getAttribute('src')).toBeNull();
    // Source row untouched.
    expect(hex.value).toBe('#ff0000');
    expect(presetOrange.checked).toBe(true);
  });

  it('alt refreshes on image swap; preset-empty keeps attachment preview', async () => {
    const { doc, win, root } = buildDoc();
    const idInput = el(doc, 'input', {
      type: 'hidden', 'data-jaam-image-id': '', name: 'jaam_meta[_jaam_cat_art][id]',
    });
    idInput.value = '42';
    const preview = el(doc, 'img', { 'data-jaam-image-preview': '', src: 'https://example.test/old.png' });
    preview.src = 'https://example.test/old.png';
    const empty = el(doc, 'p', { 'data-jaam-image-empty': '' });
    empty.hidden = true;
    const pick = el(doc, 'button', { 'data-jaam-media-pick': '', type: 'button' });
    const clear = el(doc, 'button', { 'data-jaam-media-clear': '', type: 'button' });
    const alt = el(doc, 'input', { type: 'text', name: 'jaam_meta[_jaam_cat_art][alt]' });
    alt.value = 'alt تصویر قبلی';
    const presetNone = el(doc, 'input', {
      type: 'radio', name: 'jaam_meta[_jaam_cat_art][preset]', value: '',
    });
    presetNone.checked = true;
    const thumb = el(doc, 'img', { src: 'https://example.test/store/orange.webp' });
    thumb.src = 'https://example.test/store/orange.webp';
    const presetOrange = el(doc, 'input', {
      type: 'radio', name: 'jaam_meta[_jaam_cat_art][preset]', value: 'orange.webp',
    });
    presetOrange.value = 'orange.webp';
    const imageField = el(doc, 'div', { 'data-jaam-image-field': '' }, [
      idInput, preview, empty, pick, clear, alt, presetNone,
      el(doc, 'label', {}, [presetOrange, thumb]),
    ]);
    root.appendChild(el(doc, 'div', { class: 'jaam-metabox' }, [imageField]));

    let attachment = {
      id: 43, alt: 'alt تصویر تازه', url: 'https://example.test/new.png',
      sizes: { medium: { url: 'https://example.test/new-medium.png' } },
    };
    let selectCb = null;
    win.wp = {
      media: () => ({
        on: (ev, cb) => { if (ev === 'select') selectCb = cb; },
        open: () => {},
        state: () => ({ get: () => ({ first: () => ({ toJSON: () => attachment }) }) }),
      }),
    };
    initMetaboxes(doc, win);

    // Swap: alt follows the new attachment, never the old one.
    await pick.dispatch('click');
    selectCb();
    expect(idInput.value).toBe(43);
    expect(alt.value).toBe('alt تصویر تازه');
    expect(preview.src).toBe('https://example.test/new-medium.png');

    // Swap to an attachment without alt: stale alt cleared.
    attachment = { id: 44, alt: '', url: 'https://example.test/noalt.png' };
    await pick.dispatch('click');
    selectCb();
    expect(alt.value).toBe('');

    // «بدون تصویر آماده» with an attachment present must not
    // hide the attachment preview (preview/value agreement).
    presetNone.checked = true;
    await presetNone.dispatch('change');
    expect(preview.hidden).toBe(false);
    expect(idInput.value).toBe(44);

    // Choosing a preset clears the attachment; back to empty
    // preset then hides the preview.
    presetOrange.checked = true;
    await presetOrange.dispatch('change');
    expect(idInput.value).toBe('');
    expect(preview.src).toBe('https://example.test/store/orange.webp');
    presetNone.checked = true;
    await presetNone.dispatch('change');
    expect(preview.hidden).toBe(true);
  });
});
