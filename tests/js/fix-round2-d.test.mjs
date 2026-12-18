// Phase 2 fix round 2, agent D (QA): branch coverage for the
// classic-admin JS. Audit round 2 measured admin-panel.js branches
// at 66.53% (floor 65, governing threshold 70) — the uncovered arms
// were mostly null/empty/fail-closed edges of the pure helpers and
// the no-config/no-dialog paths. These tests pin those edges
// behaviourally (not coverage-only): every assertion is a contract
// the panel relies on (fail-closed confirm, preview-message origin
// + nonce gate, search hiding, save-failure classification).
import { describe, expect, it } from 'vitest';
import {
  createDirtyTracker, entriesToObject, graphemeLength, initPanel,
  isValidPreviewMessage, moveItem, normalizeFa, previewMessage,
  reindexBracketName, reindexId, rowHasContent, saveFailureKind,
  searchSettings, toFaDigits,
} from '../../wp-content/themes/jaamstore/assets/js/admin-panel.js';
import {
  createConfirm, directChild,
} from '../../wp-content/themes/jaamstore/assets/js/admin-shared.js';
// Fix round 4 (C): warm the lazy-chunk module cache so the
// panel's dynamic import() resolves in microtasks in tests.
await import('../../wp-content/themes/jaamstore/assets/js/admin-price.js');
await import('../../wp-content/themes/jaamstore/assets/js/admin-picker.js');
await import('../../wp-content/themes/jaamstore/assets/js/admin-tools.js');
const flushChunks = async () => { for (let i = 0; i < 6; i += 1) await new Promise((r) => { setTimeout(r, 0); }); };

describe('normalizeFa / toFaDigits / graphemeLength edges', () => {
  it('null and undefined normalize to empty', () => {
    expect(normalizeFa(null)).toBe('');
    expect(normalizeFa(undefined)).toBe('');
    expect(toFaDigits(null)).toBe('');
    expect(graphemeLength(null)).toBe(0);
    expect(graphemeLength(undefined)).toBe(0);
  });
  it('folds Arabic letters, ZWNJ, Persian/Arabic digits, case', () => {
    expect(normalizeFa('مي‌شود ۱۲٣ ABC')).toBe('می شود 123 abc');
    expect(toFaDigits('a12b')).toBe('a۱۲b');
    expect(toFaDigits(42)).toBe('۴۲');
  });
  it('counts grapheme clusters, not code units', () => {
    expect(graphemeLength('سلام')).toBe(4);
    expect(graphemeLength('é')).toBe(1);
  });
});

describe('searchSettings edges', () => {
  const index = [
    { key: 'brand_name', label: 'نام برند', tab: '1' },
    { key: 'secret', label: 'نام مخفی', tab: '1', hidden: true },
    { key: 'phone', label: 'موبایل', tab: '2', description: 'تماس', tabLabel: 'تماس' },
  ];
  it('empty query matches nothing', () => {
    expect(searchSettings(index, '')).toEqual([]);
    expect(searchSettings(index, '   ')).toEqual([]);
    expect(searchSettings(index, null)).toEqual([]);
  });
  it('hidden items never surface; missing description/tabLabel tolerated', () => {
    expect(searchSettings(index, 'نام').map((i) => i.key)).toEqual(['brand_name']);
    expect(searchSettings(index, 'موبایل تماس').map((i) => i.key)).toEqual(['phone']);
    expect(searchSettings(index, 'نبود')).toEqual([]);
  });
});

describe('moveItem / dirty tracker edges', () => {
  it('out-of-range and same-index moves are no-ops (copy returned)', () => {
    const list = ['a', 'b', 'c'];
    for (const [from, to] of [[-1, 0], [0, -1], [3, 0], [0, 3], [1, 1]]) {
      const out = moveItem(list, from, to);
      expect(out).toEqual(list);
      expect(out).not.toBe(list);
    }
    expect(moveItem(list, 0, 2)).toEqual(['b', 'c', 'a']);
    expect(list).toEqual(['a', 'b', 'c']);
  });
  it('dirty tracker: per-tab and any-tab queries', () => {
    const dirty = createDirtyTracker();
    expect(dirty.isDirty()).toBe(false);
    dirty.mark(1);
    dirty.mark('2');
    expect(dirty.isDirty()).toBe(true);
    expect(dirty.isDirty('1')).toBe(true);
    expect(dirty.isDirty(3)).toBe(false);
    expect(dirty.tabs().sort()).toEqual(['1', '2']);
    dirty.clear(1);
    dirty.clear('2');
    expect(dirty.isDirty()).toBe(false);
  });
});

describe('entriesToObject / rowHasContent / reindex edges', () => {
  it('builds nested objects and arrays from bracket names', () => {
    expect(entriesToObject([
      ['fields[brand_name]', 'جم'],
      ['fields[groups][0][title]', 'الف'],
      ['fields[groups][1][title]', 'ب'],
      ['plain', 'x'],
    ])).toEqual({
      fields: { brand_name: 'جم', groups: [{ title: 'الف' }, { title: 'ب' }] },
      plain: 'x',
    });
  });
  it('scalar overwritten by nested path becomes a container', () => {
    expect(entriesToObject([['a', '1'], ['a[b]', '2']])).toEqual({ a: { b: '2' } });
    expect(entriesToObject([])).toEqual({});
  });
  it('rowHasContent ignores null, blanks and zero', () => {
    expect(rowHasContent(null)).toBe(false);
    expect(rowHasContent(undefined)).toBe(false);
    expect(rowHasContent(['', '  ', '0', null])).toBe(false);
    expect(rowHasContent(['0', 'متن'])).toBe(true);
  });
  it('reindex only rewrites the bracket at the requested depth', () => {
    expect(reindexBracketName('f[g][2][cols][__INDEX__][t]', 2, 5))
      .toBe('f[g][2][cols][5][t]');
    expect(reindexBracketName('f[g][2]', 3, 5)).toBe('f[g][2]');
    expect(reindexId('f-g-2-cols-__INDEX__-t', 2, 5)).toBe('f-g-2-cols-5-t');
    expect(reindexId('plain', 1, 5)).toBe('plain');
  });
});

describe('preview message gate (origin + nonce, fail-closed)', () => {
  const origin = 'https://example.test';
  const good = { origin, data: { type: 'jaam-preview', nonce: 'n1' } };
  it('accepts only the exact origin/type/nonce', () => {
    expect(isValidPreviewMessage(good, origin, 'n1')).toBe(true);
    expect(previewMessage('n1', { a: 1 }))
      .toEqual({ type: 'jaam-preview', nonce: 'n1', fields: { a: 1 } });
  });
  it('rejects every mismatched arm', () => {
    expect(isValidPreviewMessage(null, origin, 'n1')).toBeFalsy();
    expect(isValidPreviewMessage({ ...good, origin: 'https://evil.test' }, origin, 'n1')).toBeFalsy();
    expect(isValidPreviewMessage({ origin, data: null }, origin, 'n1')).toBeFalsy();
    expect(isValidPreviewMessage(
      { origin, data: { type: 'other', nonce: 'n1' } }, origin, 'n1')).toBeFalsy();
    expect(isValidPreviewMessage(good, origin, '')).toBeFalsy();
    expect(isValidPreviewMessage(
      { origin, data: { type: 'jaam-preview', nonce: 'n2' } }, origin, 'n1')).toBeFalsy();
  });
});

describe('saveFailureKind classification', () => {
  it('maps every status/code arm', () => {
    expect(saveFailureKind(403, '')).toBe('nonce_expired');
    expect(saveFailureKind(200, 'nonce_expired')).toBe('nonce_expired');
    expect(saveFailureKind(409, '')).toBe('conflict');
    expect(saveFailureKind(428, '')).toBe('contact_confirmation');
    expect(saveFailureKind(200, 'contact_confirmation_required'))
      .toBe('contact_confirmation');
    expect(saveFailureKind(0, '')).toBe('network');
    expect(saveFailureKind(422, 'validation_failed')).toBe('validation');
    expect(saveFailureKind(500, '')).toBe('validation');
  });
});

describe('directChild edges', () => {
  const el = (attrs) => ({ hasAttribute: (a) => attrs.includes(a) });
  it('null scope, no children, no match, match', () => {
    expect(directChild(null, 'data-x')).toBeNull();
    expect(directChild({}, 'data-x')).toBeNull();
    expect(directChild({ children: [el([])] }, 'data-x')).toBeNull();
    const hit = el(['data-x']);
    expect(directChild({ children: [el([]), hit] }, 'data-x')).toBe(hit);
    expect(directChild({ children: [{}] }, 'data-x')).toBeNull();
  });
});

// --- createConfirm fail-closed + dialog paths -----------------------
function fakeButton() {
  return {
    textContent: '', focused: false, _listeners: {},
    addEventListener(type, fn) { this._listeners[type] = fn; },
    focus() { this.focused = true; },
    click() { this._listeners.click?.(); },
  };
}
function fakeDialog() {
  const parts = {
    '[data-jaam-confirm-title]': { textContent: '' },
    '[data-jaam-confirm-message]': { textContent: '' },
    '[data-jaam-confirm-ok]': fakeButton(),
    '[data-jaam-confirm-cancel]': fakeButton(),
  };
  return {
    parts, shown: false, closed: false, _listeners: {},
    querySelector: (s) => parts[s] ?? null,
    querySelectorAll: () => [parts['[data-jaam-confirm-cancel]'], parts['[data-jaam-confirm-ok]']],
    addEventListener(type, fn) { this._listeners[type] = fn; },
    showModal() { this.shown = true; },
    close() { this.closed = true; },
  };
}

describe('createConfirm', () => {
  it('fails closed when no dialog can be built', async () => {
    let unavailable = 0;
    const confirm = createConfirm(
      { querySelector: () => null }, null, () => { unavailable += 1; });
    await expect(confirm('عنوان', 'پیام', 'حذف')).resolves.toBe(false);
    expect(unavailable).toBe(1);
  });
  it('ok resolves true, cancel resolves false, focus starts on cancel', async () => {
    const dialog = fakeDialog();
    const doc = { querySelector: () => dialog, activeElement: null };
    const confirm = createConfirm(doc, null, () => {});
    const pending = confirm('حذف ردیف', 'مطمئنید؟', 'حذف ردیف');
    expect(dialog.shown).toBe(true);
    expect(dialog.parts['[data-jaam-confirm-title]'].textContent).toBe('حذف ردیف');
    expect(dialog.parts['[data-jaam-confirm-ok]'].textContent).toBe('حذف ردیف');
    expect(dialog.parts['[data-jaam-confirm-cancel]'].focused).toBe(true);
    dialog.parts['[data-jaam-confirm-ok]'].click();
    await expect(pending).resolves.toBe(true);
    expect(dialog.closed).toBe(true);

    const pending2 = confirm('عنوان', 'پیام', 'انجام');
    dialog.parts['[data-jaam-confirm-cancel]'].click();
    await expect(pending2).resolves.toBe(false);
  });
  it('Esc (cancel event) resolves false; Tab trap wraps focus', async () => {
    const dialog = fakeDialog();
    const doc = { querySelector: () => dialog, activeElement: null };
    const confirm = createConfirm(doc, null, () => {});
    const pending = confirm('عنوان', 'پیام', 'انجام');
    let prevented = false;
    dialog._listeners.cancel({ preventDefault: () => { prevented = true; } });
    await expect(pending).resolves.toBe(false);
    expect(prevented).toBe(true);

    // Focus trap: shift+Tab on first wraps to last and vice versa.
    const [cancel, ok] = dialog.querySelectorAll();
    doc.activeElement = cancel;
    dialog._listeners.keydown({ key: 'Tab', shiftKey: true, preventDefault: () => {} });
    expect(ok.focused).toBe(true);
    doc.activeElement = ok;
    dialog._listeners.keydown({ key: 'Tab', shiftKey: false, preventDefault: () => {} });
    expect(cancel.focused).toBe(true);
    // Non-Tab keys untouched.
    dialog._listeners.keydown({ key: 'Enter', shiftKey: false, preventDefault: () => {} });
  });
});

// --- initPanel minimal-DOM edges ------------------------------------
function fakeRoot() {
  return {
    querySelector: () => null,
    querySelectorAll: () => [],
    getAttribute: () => null,
    addEventListener: () => {},
  };
}
function fakeWin(extra = {}) {
  return {
    location: { hash: '' },
    addEventListener: () => {},
    setTimeout: () => 0,
    clearTimeout: () => {},
    ...extra,
  };
}

describe('initPanel minimal edges', () => {
  it('no panel root is a no-op', () => {
    const doc = { querySelector: () => null, addEventListener: () => {} };
    expect(() => initPanel(doc, fakeWin())).not.toThrow();
  });
  it('empty panel without config/strings/history initializes', () => {
    const root = fakeRoot();
    const doc = {
      querySelector: (s) => (s === '[data-jaam-panel]' ? root : null),
      querySelectorAll: () => [],
      addEventListener: () => {},
    };
    expect(() => initPanel(doc, fakeWin())).not.toThrow();
  });
  it('empty panel with config and unknown hash initializes', () => {
    const root = fakeRoot();
    const doc = {
      querySelector: (s) => (s === '[data-jaam-panel]' ? root : null),
      querySelectorAll: () => [],
      addEventListener: () => {},
    };
    const win = fakeWin({
      jaamPanel: { strings: {}, revisionToken: 'tok', nonce: 'n' },
      location: { hash: '#jaam-tab-99' },
      history: { replaceState: () => {} },
    });
    expect(() => initPanel(doc, win)).not.toThrow();
  });
});

// --- initPanel: draft autosave/recovery, tool button, item search --
// Compact fake DOM for the fix-round-2 panel behaviours (T61 draft,
// tools slot, T12 combobox) that audit round 2 found branch-thin.
class FakeEl {
  constructor(tag) {
    this.tagName = tag.toUpperCase();
    this.children = []; this.parentNode = null;
    this._attrs = new Map(); this._listeners = {};
    this.dataset = {}; this.style = {};
    this.hidden = false; this.disabled = false; this.checked = false;
    this.value = ''; this._text = ''; this.id = ''; this.className = '';
    this.classList = {
      _set: new Set(),
      add(c) { this._set.add(c); }, remove(c) { this._set.delete(c); },
      contains(c) { return this._set.has(c); },
      toggle(c, force) { if (force) this._set.add(c); else this._set.delete(c); },
    };
  }
  get parentElement() { return this.parentNode; }
  get name() { return this._attrs.get('name') ?? ''; }
  get type() { return this._attrs.get('type') ?? ''; }
  set type(v) { this._attrs.set('type', v); }
  get textContent() { return this._text + this.children.map((c) => c.textContent).join(''); }
  set textContent(v) { this._text = String(v); this.children = []; }
  set innerHTML(v) { if (v === '') { this.children = []; this._text = ''; } }
  get innerHTML() { return this._text; }
  setAttribute(n, v) { this._attrs.set(n, String(v)); if (n === 'id') this.id = String(v); }
  getAttribute(n) { return this._attrs.has(n) ? this._attrs.get(n) : null; }
  hasAttribute(n) { return this._attrs.has(n) || (n === 'id' && this.id !== ''); }
  removeAttribute(n) { this._attrs.delete(n); }
  appendChild(c) { c.parentNode = this; this.children.push(c); return c; }
  append(...cs) { cs.forEach((c) => this.appendChild(c)); }
  after(node) {
    const i = this.parentNode.children.indexOf(this);
    node.parentNode = this.parentNode;
    this.parentNode.children.splice(i + 1, 0, node);
  }
  remove() {
    if (this.parentNode) {
      this.parentNode.children = this.parentNode.children.filter((c) => c !== this);
      this.parentNode = null;
    }
  }
  addEventListener(t, fn) { (this._listeners[t] ??= []).push(fn); }
  async fire(t, event = {}) {
    // Bubble like a browser (fix round 3: draft apply is
    // root-delegated so lazy tab content works).
    const ev = { target: this, currentTarget: this, preventDefault: () => {}, ...event };
    let node = this;
    while (node) {
      ev.currentTarget = node;
      for (const fn of node._listeners?.[t] ?? []) await fn(ev);
      node = node.parentNode;
    }
  }
  dispatchEvent() { return true; }
  focus() { this.focused = true; }
  scrollIntoView() {}
  _match(sel) {
    const not = sel.match(/:not\(\[([^\]]+)\]\)/);
    if (not && this.hasAttribute(not[1])) return false;
    const rest = sel.replace(/:not\([^)]+\)/g, '');
    const tag = rest.match(/^[a-zA-Z][\w-]*/);
    if (tag && this.tagName !== tag[0].toUpperCase()) return false;
    for (const m of rest.matchAll(/\.([\w-]+)/g)) {
      if (!this.className.split(/\s+/).includes(m[1]) && !this.classList.contains(m[1])) return false;
    }
    for (const m of rest.matchAll(/\[([\w-]+)(?:="([^"]*)")?\]/g)) {
      if (!this.hasAttribute(m[1])) return false;
      if (m[2] !== undefined && this.getAttribute(m[1]) !== m[2]) return false;
    }
    return true;
  }
  querySelectorAll(sel) {
    const parts = sel.split(',').map((s) => s.trim().split(/\s+/).pop());
    const out = [];
    const walk = (el) => el.children.forEach((c) => {
      if (parts.some((p) => c._match(p))) out.push(c);
      walk(c);
    });
    walk(this);
    return out;
  }
  querySelector(sel) { return this.querySelectorAll(sel)[0] ?? null; }
  closest(sel) {
    let node = this;
    while (node) { if (node._match?.(sel)) return node; node = node.parentNode; }
    return null;
  }
}
function el(tag, attrs = {}, children = []) {
  const node = new FakeEl(tag);
  Object.entries(attrs).forEach(([k, v]) => node.setAttribute(k, v));
  children.forEach((c) => node.appendChild(c));
  return node;
}
function panelFixture(fetchImpl) {
  const toast = el('div', { 'data-jaam-toast': '' }); toast.hidden = true;
  const dialogParts = {
    title: el('h2', { 'data-jaam-confirm-title': '' }),
    message: el('p', { 'data-jaam-confirm-message': '' }),
    ok: el('button', { 'data-jaam-confirm-ok': '' }),
    cancel: el('button', { 'data-jaam-confirm-cancel': '' }),
  };
  const dialog = el('dialog', { 'data-jaam-confirm': '' },
    [dialogParts.title, dialogParts.message, dialogParts.cancel, dialogParts.ok]);
  dialog.showModal = () => { dialog.shown = true; };
  dialog.close = () => { dialog.shown = false; };

  const box1 = el('input', { 'data-jaam-price-select': '', value: '1', type: 'checkbox' });
  box1.value = '1';
  const count = el('span', { 'data-jaam-price-selected-count': '' });
  const selectAll = el('input', { 'data-jaam-price-select-all': '', type: 'checkbox' });
  const regular = el('input', { name: 'jaam_regular[1]' });
  const sale = el('input', { name: 'jaam_sale[1]' });
  const stock = el('input', { name: 'jaam_stock[1]' });
  const priceForm = el('form', {
    'data-jaam-price-form': '', 'data-jaam-draft-nonce': 'dn',
    'data-jaam-draft-url': 'https://example.test/admin-post.php',
  }, [box1, count, selectAll, regular, sale, stock]);
  const draftStatus = el('p', { 'data-jaam-price-draft-status': '' });
  const draftApply = el('button', { 'data-jaam-price-draft-apply': '' });
  const holder = el('div', {
    'data-jaam-price-draft': JSON.stringify({
      1: { regular_price: 1100000, sale_price: null, stock_status: 'instock' },
      99: { regular_price: 5 },
    }),
  }, [draftApply]);
  const tool = el('button', {
    'data-jaam-tool': 'clear_cache', 'data-jaam-tool-title': 'پاک‌کردن کش',
    'data-jaam-tool-message': 'کش پاک شود؟',
  });
  const itemSearch = el('input', { 'data-jaam-item-search': 'product' });
  const root = el('div', { 'data-jaam-panel': '' },
    [toast, dialog, priceForm, draftStatus, holder, tool, itemSearch]);
  const timers = [];
  const win = {
    jaamPanel: { ajaxUrl: 'https://example.test/admin-ajax.php', nonce: 'n', strings: {} },
    location: { hash: '' }, history: { replaceState: () => {} },
    addEventListener: () => {},
    setTimeout: (fn) => { timers.push(fn); return timers.length; },
    clearTimeout: () => {},
    fetch: fetchImpl,
    FormData: class {
      constructor() { this.map = new Map(); }
      append(k, v) { this.map.set(k, v); }
      set(k, v) { this.map.set(k, v); }
      entries() { return this.map.entries(); }
    },
    Event: class { constructor(type) { this.type = type; } },
  };
  const doc = {
    querySelector: (s) => (s === '[data-jaam-panel]' ? root : root.querySelector(s)),
    querySelectorAll: (s) => root.querySelectorAll(s),
    createElement: (t) => new FakeEl(t),
    getElementById: () => null,
    addEventListener: () => {},
    activeElement: null, body: root,
  };
  return { root, doc, win, timers, toast, dialog, dialogParts, priceForm,
    box1, count, selectAll, regular, sale, stock, draftStatus, draftApply,
    holder, tool, itemSearch };
}
const jsonResponse = (data, ok = true, status = 200) => async () => ({
  ok, status, json: async () => ({ success: ok, data }),
});

describe('initPanel draft autosave + recovery (T61)', () => {
  it('autosaves debounced, announces success, never claims price change', async () => {
    const calls = [];
    const f = panelFixture(async (url, opts) => {
      calls.push([url, opts]); return { ok: true, status: 200, json: async () => ({}) };
    });
    initPanel(f.doc, f.win);
    await flushChunks();
    // Fix round 3: only checked rows are in the draft.
    f.box1.checked = true;
    await f.priceForm.fire('input');
    expect(f.timers.length).toBeGreaterThan(0);
    await f.timers[f.timers.length - 1]();
    expect(calls).toHaveLength(1);
    expect(calls[0][1].body.map.get('action')).toBe('jaam_price_draft');
    expect(calls[0][1].body.map.get('_wpnonce')).toBe('dn');
    expect(calls[0][1].redirect).toBe('manual');
    expect(f.draftStatus.textContent).toContain('قیمت واقعی عوض نشده');
  });
  it('announces autosave failure honestly', async () => {
    const f = panelFixture(async () => { throw new Error('offline'); });
    initPanel(f.doc, f.win);
    await flushChunks();
    f.box1.checked = true;
    await f.priceForm.fire('change');
    await f.timers[f.timers.length - 1]();
    expect(f.draftStatus.textContent).toContain('انجام نشد');
  });
  it('recovery applies draft rows present on the page and selects them', async () => {
    const f = panelFixture(jsonResponse({}));
    initPanel(f.doc, f.win);
    await flushChunks();
    await f.draftApply.fire('click');
    expect(f.regular.value).toBe(1100000);
    expect(f.sale.value).toBe(''); // null sale never written
    expect(f.stock.value).toBe('instock');
    expect(f.box1.checked).toBe(true);
    expect(f.toast.textContent).toContain('پیش‌نمایش تفاوت');
    // Fix round 3: row 99 is not on this page, so the offer
    // stays for a retry after changing the filter.
    expect(f.holder.parentNode).not.toBeNull();
  });
  it('select-all + count stay in sync', async () => {
    const f = panelFixture(jsonResponse({}));
    initPanel(f.doc, f.win);
    await flushChunks();
    f.selectAll.checked = true;
    await f.selectAll.fire('change');
    expect(f.box1.checked).toBe(true);
    expect(f.count.textContent).toContain('۱ ردیف');
  });
});

describe('initPanel tool button + item-search combobox (T12)', () => {
  it('tool runs only after named confirm and toasts the result', async () => {
    const f = panelFixture(jsonResponse({ message: 'کش پاک شد.' }));
    initPanel(f.doc, f.win);
    await flushChunks();
    const pending = f.tool.fire('click');
    expect(f.dialog.shown).toBe(true);
    expect(f.dialogParts.ok.textContent).toBe('پاک‌کردن کش');
    await f.dialogParts.ok.fire('click');
    await pending;
    expect(f.toast.textContent).toContain('کش پاک شد.');
  });
  it('cancelled tool confirm posts nothing', async () => {
    let fetched = 0;
    const f = panelFixture(async () => { fetched += 1; return jsonResponse({})(); });
    initPanel(f.doc, f.win);
    await flushChunks();
    const pending = f.tool.fire('click');
    await f.dialogParts.cancel.fire('click');
    await pending;
    expect(fetched).toBe(0);
  });
  it('combobox: min length, results, arrows, Enter pick, Escape', async () => {
    const f = panelFixture(jsonResponse({
      items: [{ id: 5, title: 'آیفون ۱۷' }, { id: 6, title: 'آیفون ۱۶' }],
    }));
    initPanel(f.doc, f.win);
    await flushChunks();
    const search = f.root.querySelectorAll('input')
      .find((i) => i.getAttribute('role') === 'combobox');
    expect(search).toBeTruthy();
    expect(search.getAttribute('aria-expanded')).toBe('false');
    search.value = 'آ';
    await search.fire('input');
    const note = f.root.querySelectorAll('p')
      .find((p) => p.getAttribute('role') === 'status');
    expect(note.textContent).toContain('دست‌کم دو حرف');
    search.value = 'آیفون';
    await search.fire('input');
    await f.timers[f.timers.length - 1]();
    expect(search.getAttribute('aria-expanded')).toBe('true');
    expect(note.textContent).toContain('۲ مورد');
    await search.fire('keydown', { key: 'ArrowDown' });
    expect(search.getAttribute('aria-activedescendant')).toMatch(/-1$/);
    await search.fire('keydown', { key: 'ArrowUp' });
    expect(search.getAttribute('aria-activedescendant')).toMatch(/-0$/);
    await search.fire('keydown', { key: 'Enter' });
    expect(f.itemSearch.value).toBe(5);
    expect(search.value).toBe('آیفون ۱۷');
    expect(search.getAttribute('aria-expanded')).toBe('false');
    await search.fire('keydown', { key: 'Escape' });
  });
  it('combobox empty result keeps previous selection', async () => {
    const f = panelFixture(jsonResponse({ items: [] }));
    initPanel(f.doc, f.win);
    await flushChunks();
    f.itemSearch.value = '7';
    const search = f.root.querySelectorAll('input')
      .find((i) => i.getAttribute('role') === 'combobox');
    search.value = 'ناموجود';
    await search.fire('input');
    await f.timers[f.timers.length - 1]();
    expect(f.itemSearch.value).toBe('7');
    const note = f.root.querySelectorAll('p')
      .find((p) => p.getAttribute('role') === 'status');
    expect(note.textContent).toContain('انتخاب قبلی سر جایش ماند');
  });
});

describe('initPanel failure arms', () => {
  it('tool failure without server message toasts the unwired hint', async () => {
    const f = panelFixture(jsonResponse({}, false, 500));
    initPanel(f.doc, f.win);
    await flushChunks();
    const pending = f.tool.fire('click');
    await f.dialogParts.ok.fire('click');
    await pending;
    expect(f.toast.textContent).toContain('وصل نشده');
  });
  it('draft recovery with no matching rows says so', async () => {
    const f = panelFixture(jsonResponse({}));
    f.holder.setAttribute('data-jaam-price-draft',
      JSON.stringify({ 99: { regular_price: 5 } }));
    initPanel(f.doc, f.win);
    await flushChunks();
    await f.draftApply.fire('click');
    expect(f.toast.textContent).toContain('در این صفحه نیستند');
    expect(f.regular.value).toBe('');
  });
  it('draft recovery with corrupt holder JSON is a no-op toast', async () => {
    const f = panelFixture(jsonResponse({}));
    f.holder.setAttribute('data-jaam-price-draft', '{corrupt');
    initPanel(f.doc, f.win);
    await flushChunks();
    await f.draftApply.fire('click');
    expect(f.toast.textContent).toContain('در این صفحه نیستند');
  });
  it('combobox search failure keeps selection and says so', async () => {
    const f = panelFixture(async () => { throw new Error('offline'); });
    initPanel(f.doc, f.win);
    await flushChunks();
    f.itemSearch.value = '7';
    const search = f.root.querySelectorAll('input')
      .find((i) => i.getAttribute('role') === 'combobox');
    search.value = 'آیفون';
    await search.fire('input');
    await f.timers[f.timers.length - 1]();
    expect(f.itemSearch.value).toBe('7');
    const note = f.root.querySelectorAll('p')
      .find((p) => p.getAttribute('role') === 'status');
    expect(note.textContent).toContain('جستجو انجام نشد');
  });
  it('category picker placeholder + character counter over cap', async () => {
    const f = panelFixture(jsonResponse({}));
    f.itemSearch.setAttribute('data-jaam-item-search', 'category');
    const capped = el('input', { 'data-jaam-max-length': '3' });
    capped.value = 'سلامم';
    const counter = el('span', { 'data-jaam-counter': '' });
    const wrap = el('div', {}, [capped, counter]);
    f.root.appendChild(wrap);
    initPanel(f.doc, f.win);
    await flushChunks();
    const search = f.root.querySelectorAll('input')
      .find((i) => i.getAttribute('role') === 'combobox');
    expect(search.placeholder).toContain('دسته');
    expect(counter.textContent).toContain('۵ از ۳');
    expect(counter.classList.contains('is-over')).toBe(true);
    capped.value = 'سلام';
    await f.root.fire('input', { target: capped });
    expect(counter.textContent).toContain('۴ از ۳');
  });
});

describe('initPanel remaining arms', () => {
  it('autosave without draft nonce/url posts nothing', async () => {
    let fetched = 0;
    const f = panelFixture(async () => { fetched += 1; return jsonResponse({})(); });
    f.priceForm.setAttribute('data-jaam-draft-nonce', '');
    initPanel(f.doc, f.win);
    await flushChunks();
    await f.priceForm.fire('input');
    await f.timers[f.timers.length - 1]();
    expect(fetched).toBe(0);
    expect(f.draftStatus.textContent).toBe('');
  });
  it('focusin enhances a late-added item-search input once', async () => {
    const f = panelFixture(jsonResponse({}));
    initPanel(f.doc, f.win);
    await flushChunks();
    const late = el('input', { 'data-jaam-item-search': 'category' });
    f.root.appendChild(late);
    await f.root.fire('focusin', { target: late });
    expect(late.dataset.jaamPicker).toBe('1');
    const before = f.root.querySelectorAll('input')
      .filter((i) => i.getAttribute('role') === 'combobox').length;
    await f.root.fire('focusin', { target: late });
    const after = f.root.querySelectorAll('input')
      .filter((i) => i.getAttribute('role') === 'combobox').length;
    expect(after).toBe(before); // no double-enhance
  });
});
