// Phase 6 integration E: behavioural coverage for tray/picker/
// compare/orders/daily-buy/variation-store paths, minimal fake
// DOM (no jsdom in lockfile, mirroring phase5-e). Assertions on
// visible state and Store/fetch calls, not internals.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { initCompareTray } from '../../wp-content/themes/jaamstore/assets/js/compare-tray.js';
import { initComparePicker } from '../../wp-content/themes/jaamstore/assets/js/compare-picker.js';
import { initComparePage } from '../../wp-content/themes/jaamstore/assets/js/compare.js';
import { initDailyPrice } from '../../wp-content/themes/jaamstore/assets/js/daily-price.js';
import { initVariationPicker } from '../../wp-content/themes/jaamstore/assets/js/variation-picker.js';
import { bindStoreDom, createStore, unifyStore } from '../../wp-content/themes/jaamstore/assets/js/store.js';
import {
	addToCompare, clearCompare, compareIdsFrom, readCompareIds,
	removeFromCompare, showToast, subscribeStore,
} from '../../wp-content/themes/jaamstore/assets/js/compare-store.js';
import { normalizeFa } from '../../wp-content/themes/jaamstore/assets/js/compare.js';

const kebab = (s) => s.replace(/[A-Z]/g, (c) => `-${c.toLowerCase()}`);
class El {
	constructor(tag = 'div') {
		this.tagName = tag.toUpperCase(); this.children = [];
		this.parentNode = null; this._attrs = {}; this._listeners = {};
		this._classes = new Set(); this._text = ''; this.hidden = false;
		this.disabled = false; this.checked = false; this.value = '';
		this.name = ''; this.type = ''; this.href = ''; this.src = '';
		this.alt = ''; this.open = false; this.scrollLeft = 0;
		const self = this;
		this.dataset = new Proxy({}, {
			get: (_, k) => self._attrs[`data-${kebab(String(k))}`],
			set: (_, k, v) => { self._attrs[`data-${kebab(String(k))}`] = String(v); return true; },
			has: (_, k) => `data-${kebab(String(k))}` in self._attrs,
			deleteProperty: (_, k) => { delete self._attrs[`data-${kebab(String(k))}`]; return true; },
		});
		this.classList = {
			add: (...n) => n.forEach((x) => this._classes.add(x)),
			remove: (...n) => n.forEach((x) => this._classes.delete(x)),
			contains: (n) => this._classes.has(n),
			toggle: (n, f) => {
				const on = f === undefined ? !this._classes.has(n) : !!f;
				if (on) this._classes.add(n); else this._classes.delete(n);
				return on;
			},
		};
	}
	set className(v) { this._classes = new Set(String(v).split(/\s+/).filter(Boolean)); }
	get className() { return [...this._classes].join(' '); }
	set textContent(v) { this._text = String(v); if (v === '') this.children = []; }
	get textContent() { return this._text + this.children.map((c) => c.textContent).join(''); }
	set innerHTML(v) {
		this._html = String(v); this.children = [];
		// Parse only the buttons orders.js binds after innerHTML.
		for (const m of this._html.matchAll(/data-(wish-add|wish-remove)="(\d+)"/g)) {
			const b = new El('button'); b.setAttribute(`data-${m[1]}`, m[2]); this.append(b);
		}
		if (this._html.includes('data-copy-code')) {
			const b = new El('button'); b.setAttribute('data-copy-code', ''); this.append(b);
		}
		if (this._html.includes('data-cart-discount')) {
			const b = new El('b'); b.setAttribute('data-cart-discount', ''); this.append(b);
		}
		if (this._html.includes('data-cart-empty')) {
			const p = new El('p'); p.setAttribute('data-cart-empty', ''); this.append(p);
		}
		if (this._html.includes('data-wish-retry')) {
			const b = new El('button'); b.setAttribute('data-wish-retry', ''); this.append(b);
		}
		if (this._html.includes('code-box')) {
			const d = new El('div'); d.className = 'code-box';
			d.append(new El('strong')); this.append(d);
		}
	}
	get innerHTML() { return this._html || ''; }
	get childNodes() { return this.children; }
	append(...kids) { kids.forEach((k) => { k.parentNode = this; this.children.push(k); }); return this; }
	appendChild(k) { return this.append(k), k; }
	before(node) {
		if (!this.parentNode) return;
		node.parentNode = this.parentNode;
		const i = this.parentNode.children.indexOf(this);
		this.parentNode.children.splice(i, 0, node);
	}
	replaceChildren(...kids) { this.children = []; this.append(...kids); }
	remove() {
		if (this.parentNode) {
			this.parentNode.children = this.parentNode.children.filter((c) => c !== this);
			this.parentNode = null;
		}
	}
	contains(node) { for (let n = node; n; n = n.parentNode) if (n === this) return true; return false; }
	setAttribute(k, v) { this._attrs[k] = String(v); }
	getAttribute(k) { return k in this._attrs ? this._attrs[k] : null; }
	hasAttribute(k) { return k in this._attrs; }
	removeAttribute(k) { delete this._attrs[k]; }
	addEventListener(t, fn) { (this._listeners[t] ??= []).push(fn); }
	removeEventListener(t, fn) { this._listeners[t] = (this._listeners[t] || []).filter((f) => f !== fn); }
	dispatch(t, ev = {}) {
		const e = { target: this, preventDefault: vi.fn(), ...ev };
		for (let n = this; n; n = n.parentNode) (n._listeners[t] || []).slice().forEach((fn) => fn(e));
		return e;
	}
	focus() { this._focused = true; }
	scrollIntoView() { this._scrolled = true; }
	showModal() { this.open = true; }
	close() { this.open = false; }
	matches(sel) {
		return sel.split(',').some((raw) => {
			let s = raw.trim();
			if (s.includes(':checked')) {
				if (!this.checked) return false;
				s = s.replace(':checked', '');
			}
			const tag = s.match(/^[a-zA-Z][\w-]*/);
			if (tag && this.tagName !== tag[0].toUpperCase()) return false;
			for (const m of s.matchAll(/\.([\w-]+)/g)) if (!this._classes.has(m[1])) return false;
			for (const m of s.matchAll(/\[([\w-]+)(?:="([^"]*)")?\]/g)) {
				let actual = this.getAttribute(m[1]);
				if (actual === null && m[1] === 'name') actual = this.name || null;
				if (actual === null && m[1] === 'type') actual = this.type || null;
				if (actual === null) return false;
				if (m[2] !== undefined && actual !== m[2]) return false;
			}
			return true;
		});
	}
	closest(sel) { for (let n = this; n; n = n.parentNode) if (n.matches(sel)) return n; return null; }
	querySelectorAll(sel) {
		const parts = sel.trim().split(/\s+/); let level = [this];
		for (const part of parts) {
			const out = [];
			const walk = (el) => el.children.forEach((c) => { if (c.matches(part)) out.push(c); walk(c); });
			level.forEach(walk); level = out;
		}
		return level;
	}
	querySelector(sel) { return this.querySelectorAll(sel)[0] || null; }
}
function el(tag, attrs = {}, kids = []) {
	const e = new El(tag);
	for (const [k, v] of Object.entries(attrs)) {
		if (k === 'class') e.className = v;
		else if (k === 'text') e.textContent = v;
		else if (['name', 'type', 'value', 'href', 'src', 'alt', 'checked', 'hidden'].includes(k)) e[k] = v;
		else e.setAttribute(k, v);
	}
	e.append(...kids); return e;
}
function makeDoc(root) {
	const doc = {
		body: root || new El('body'), _listeners: {},
		createElement: (tag) => { const e = new El(tag); e.ownerDocument = doc; return e; },
		createTextNode: (t) => { const e = new El('#text'); e.textContent = t; return e; },
		importNode: (node) => node,
		addEventListener(t, fn) { (this._listeners[t] ??= []).push(fn); },
		removeEventListener() {},
		dispatch(t, target) {
			const e = { target, preventDefault: vi.fn() };
			(this._listeners[t] || []).forEach((fn) => fn(e));
		},
		querySelector: (sel) => doc.body.querySelector(sel),
		querySelectorAll: (sel) => doc.body.querySelectorAll(sel),
		getElementById: (id) => doc.body.querySelector(`[id="${id}"]`)
			|| (doc.body.getAttribute('id') === id ? doc.body : null),
	};
	if (root) { root.ownerDocument = doc; const walk = (n) => { n.ownerDocument = doc; n.children.forEach(walk); }; walk(root); }
	return doc;
}
const flush = async () => { for (let i = 0; i < 6; i += 1) await new Promise((r) => setTimeout(r, 0)); };
function fakeStore(initial = []) {
	let ids = [...initial]; const subs = [];
	return {
		state: { compare: { ids } },
		getState: () => ({ compare: { ids: [...ids] } }),
		subscribe: (fn) => { subs.push(fn); return () => {}; },
		toggleCompare: vi.fn(async (id) => {
			ids = ids.includes(id) ? ids.filter((x) => x !== id) : [...ids, id];
			subs.forEach((fn) => fn({ compare: { ids: [...ids] } }));
			return { active: ids.includes(id), ids: [...ids] };
		}),
		clearCompare: vi.fn(async () => { ids = []; subs.forEach((fn) => fn({ compare: { ids: [] } })); return []; }),
		addToCart: vi.fn(async () => ({})),
		ids: () => [...ids],
	};
}
const okJson = (data) => ({ ok: true, status: 200, json: async () => ({ data }) });
afterEach(() => { vi.unstubAllGlobals(); vi.restoreAllMocks(); });

describe('compare tray', () => {
	it('renders names from catalog, collapse persists, remove/clear sync', async () => {
		const list = el('div', { 'data-tray-products': '' });
		const counter = el('strong', { 'data-tray-counter': '' });
		const toggle = el('button', { 'data-tray-toggle': '' });
		const clear = el('button', { 'data-tray-clear': '' });
		const tray = el('section', { 'data-compare-tray': '', 'data-rest-base': '/wp-json/jaamstore/v1' },
			[counter, list, clear, toggle]);
		const doc = makeDoc(tray);
		const store = fakeStore([5, 9]);
		const storage = { _v: {}, getItem(k) { return this._v[k] ?? null; }, setItem(k, v) { this._v[k] = v; } };
		const fetchFn = vi.fn(async (url) => {
			expect(String(url)).toContain('ids=5%2C9');
			return okJson({ items: [
				{ id: 5, title: 'گوشی پنج', image: { src: '/a.jpg' } },
				{ id: 9, short_name: 'نه', image: null },
			] });
		});
		vi.stubGlobal('window', { addEventListener: vi.fn(), jaamUi: { bars: { update: vi.fn(), setTrayPreferred: vi.fn() } } });
		const api = initCompareTray(tray, { document: doc, store, sessionStorage: storage, fetch: fetchFn, toast: { show: vi.fn() } });
		await flush();
		expect(tray.hidden).toBe(false);
		expect(counter.textContent).toContain('۲ از ۴');
		expect(list.textContent).toContain('گوشی پنج');
		toggle.dispatch('click');
		expect(api.collapsed).toBe(true);
		expect(storage._v['jaam-compare-tray-capsule']).toBe('1');
		expect(toggle.getAttribute('aria-expanded')).toBe('false');
		list.querySelector('[data-tray-remove="5"]').dispatch('click');
		await flush();
		expect(store.ids()).toEqual([9]);
		clear.dispatch('click');
		await flush();
		expect(store.ids()).toEqual([]);
		expect(tray.hidden).toBe(true);
	});
	it('catalog failure keeps counter/remove usable', async () => {
		const tray = el('section', { 'data-compare-tray': '', 'data-rest-base': '/r' }, [
			el('strong', { 'data-tray-counter': '' }),
			el('div', { 'data-tray-products': '' }),
			el('button', { 'data-tray-toggle': '' }),
		]);
		const doc = makeDoc(tray);
		vi.stubGlobal('window', { addEventListener: vi.fn() });
		initCompareTray(tray, {
			document: doc, store: fakeStore([3]), sessionStorage: null,
			fetch: vi.fn(async () => { throw new Error('down'); }),
		});
		await flush();
		expect(tray.hidden).toBe(false);
		expect(tray.querySelector('[data-tray-remove="3"]')).not.toBeNull();
		expect(initCompareTray(null, { document: makeDoc(el('div')) })).toBeNull();
	});
});

describe('compare picker', () => {
	it('loads, selects, paginates, errors with retry, suggestions', async () => {
		const search = el('input', { 'data-picker-search': '' });
		const category = el('select', { 'data-picker-category': '' });
		const items = el('div', { 'data-picker-items': '' });
		const state = el('div', { 'data-picker-state': '' });
		const page = el('span', { 'data-picker-page': '' });
		const prev = el('button', { 'data-picker-prev': '' });
		const next = el('button', { 'data-picker-next': '' });
		const clearSearch = el('button', { 'data-picker-clear-search': '' });
		const dialog = el('dialog', { 'data-compare-picker': '', 'data-rest-base': '/r' },
			[search, category, items, state, page, prev, next, clearSearch]);
		const rail = el('div', { 'data-compare-suggestions': '' });
		const opener = el('button', { 'data-compare-add': '' });
		const root = el('div', {}, [dialog, rail, opener]);
		const doc = makeDoc(root);
		const store = fakeStore([1]);
		let mode = 'ok';
		const fetchFn = vi.fn(async (url) => {
			if (mode === 'fail') throw new Error('down');
			if (String(url).includes('in_stock=1')) {
				return okJson({ items: [{ id: 7, title: 'پیشنهاد', price: { price_toman: 500 } }], meta: { total_pages: 1 } });
			}
			return okJson({ items: [
				{ id: 1, title: 'انتخاب‌شده', in_stock: true, price: { price_toman: 100 } },
				{ id: 2, title: 'استعلامی', in_stock: true, price: { is_inquiry: true, price_toman: null } },
				{ id: 3, title: 'ناموجود', in_stock: false, price: { price_toman: 200 } },
			], meta: { total_pages: 2 } });
		});
		vi.stubGlobal('window', { addEventListener: vi.fn() });
		vi.stubGlobal('navigator', { onLine: true });
		const api = initComparePicker(dialog, {
			document: doc, store, fetch: fetchFn, toast: { show: vi.fn() }, debounceMs: 0,
		});
		await flush();
		expect(rail.textContent).toContain('پیشنهاد');
		rail.querySelector('[data-suggestion-item="7"]').dispatch('click');
		await flush();
		expect(store.ids()).toContain(7);
		doc.dispatch('click', opener);
		await flush();
		expect(dialog.open).toBe(true);
		expect(items.querySelector('[data-picker-item="1"]').disabled).toBe(true);
		expect(items.textContent).toContain('استعلامی');
		expect(items.textContent).toContain('ناموجود');
		doc.dispatch('click', items.querySelector('[data-picker-item="2"]'));
		await flush();
		expect(store.ids()).toContain(2);
		doc.dispatch('click', next); await flush();
		expect(page.textContent).toContain('صفحه ۲ از ۲');
		doc.dispatch('click', prev); await flush();
		expect(page.textContent).toContain('صفحه ۱ از ۲');
		search.value = 'گوشی'; search.dispatch('input');
		await flush();
		expect(fetchFn.mock.calls.some(([u]) => String(u).includes('q='))).toBe(true);
		doc.dispatch('click', clearSearch); await flush();
		expect(search.value).toBe('');
		mode = 'fail';
		await api.load();
		expect(state.textContent).toContain('انجام نشد');
		mode = 'ok';
		doc.dispatch('click', state.querySelector('[data-picker-retry]'));
		await flush();
		expect(items.querySelector('[data-picker-item="3"]')).not.toBeNull();
		api.close();
		expect(dialog.open).toBe(false);
	});
});

describe('compare page', () => {
	it('filters, cart price_changed, remove rebuilds board', async () => {
		const diff = el('input', { 'data-compare-diff': '', type: 'checkbox' });
		const search = el('input', { 'data-compare-search': '' });
		const clearBtn = el('button', { 'data-compare-filter-clear': '' });
		const rowA = el('tr', { class: 'compare-spec', 'data-diff': '1', 'data-search': 'نمایشگر بزرگ' });
		const rowB = el('tr', { class: 'compare-spec', 'data-diff': '0', 'data-search': 'باتری' });
		const group = el('tbody', { class: 'compare-group' }, [rowA, rowB]);
		const empty = el('p', { 'data-compare-filter-empty': '' });
		const boardIds = el('div', { 'data-board-ids': '5,9' });
		const dynamic = el('div', { 'data-compare-dynamic': '' }, [el('p', { text: 'قدیمی' })]);
		const label = el('span', { 'data-price-label': '5', text: '۱۰۰٬۰۰۰ تومان' });
		const cartBtn = el('button', { 'data-compare-cart': '5' });
		const removeBtn = el('button', { 'data-compare-remove': '9' });
		const board = el('div', { class: 'comparison-board' }, [group]);
		const page = el('main', { 'data-compare-page': '', 'data-compare-url': 'http://x/compare/' },
			[diff, search, clearBtn, board, empty, boardIds, dynamic, label, cartBtn, removeBtn]);
		const doc = makeDoc(page);
		const store = fakeStore([5, 9]);
		store.addToCart = vi.fn(async () => ({ price_changed: true, priceLabel: '۱۱۰٬۰۰۰ تومان' }));
		const toast = { show: vi.fn() };
		const fresh = el('div', { 'data-compare-dynamic': '' }, [el('p', { text: 'تازه' })]);
		class FakeParser { parseFromString() { return { querySelector: () => fresh }; } }
		vi.stubGlobal('window', { addEventListener: vi.fn() });
		vi.stubGlobal('location', { href: 'http://x/compare/' });
		vi.stubGlobal('history', { replaceState: vi.fn() });
		vi.stubGlobal('navigator', { onLine: true });
		const fetchFn = vi.fn(async () => ({ ok: true, text: async () => '<html></html>' }));
		const api = initComparePage(page, {
			document: doc, store, toast, fetch: fetchFn, DOMParser: FakeParser,
		});
		await flush();
		diff.checked = true; diff.dispatch('change');
		expect(rowA.hidden).toBe(false); expect(rowB.hidden).toBe(true);
		search.value = 'باتری'; search.dispatch('input');
		expect(api.applyFilters()).toBe(0);
		expect(empty.hidden).toBe(false);
		clearBtn.dispatch('click');
		expect(rowB.hidden).toBe(false);
		cartBtn.dispatch('click');
		await flush();
		expect(store.addToCart).toHaveBeenCalledWith(
			expect.objectContaining({ productId: 5, expectedPriceToman: 100000 }));
		expect(label.textContent).toBe('۱۱۰٬۰۰۰ تومان');
		expect(toast.show.mock.calls.some(([m]) => String(m).includes('قیمت تغییر'))).toBe(true);
		removeBtn.dispatch('click');
		await flush();
		expect(store.ids()).toEqual([5]);
		expect(dynamic.textContent).toContain('تازه');
		// Rebuild failure keeps board + toast.
		const api2fetch = vi.fn(async () => ({ ok: false, text: async () => '' }));
		const page2 = el('main', { 'data-compare-page': '', 'data-compare-url': 'http://x/compare/' },
			[el('div', { 'data-board-ids': '5' }), el('div', { 'data-compare-dynamic': '' })]);
		makeDoc(page2);
		const api2 = initComparePage(page2, {
			document: page2.ownerDocument, store: fakeStore([5]), toast,
			fetch: api2fetch, DOMParser: FakeParser,
		});
		expect(await api2.rebuild([5, 9])).toBe(false);
	});
});

describe('daily buy + variation store path', () => {
	it('daily can_buy buys via store; inquiry row has no buy', async () => {
		const rows = [
			{ id: 5, title: 'قابل خرید', price_toman: 1000, can_buy: true, in_stock: true, url: '/p/5' },
			{ id: 6, title: 'استعلامی', price_toman: null, is_inquiry: true, can_buy: false, in_stock: true, url: '/p/6' },
		];
		const tbody = el('tbody', { 'data-jaam-daily-rows': '' });
		const root = el('div', {}, [
			el('script', { 'data-jaam-daily-data': '', text: JSON.stringify({ rows, per_page: 100 }) }),
			tbody,
			el('input', { 'data-jaam-daily-search': '' }),
			el('select', { 'data-jaam-daily-brand': '' }),
			el('select', { 'data-jaam-daily-sort': '' }),
			el('button', { 'data-jaam-daily-more': '' }),
			el('p', { 'data-jaam-daily-count': '' }),
			el('p', { 'data-jaam-daily-empty': '' }),
		]);
		makeDoc(root);
		const store = fakeStore([]);
		store.addToCart = vi.fn(async () => ({ price_changed: true, priceLabel: '۱٬۱۰۰' }));
		const toast = { show: vi.fn() };
		vi.stubGlobal('window', { jaamStore: store, jaamUi: { toast } });
		initDailyPrice(root, { store, toast });
		expect(tbody.querySelector('[data-jaam-daily-buy="6"]')).toBeNull();
		tbody.querySelector('[data-jaam-daily-buy="5"]').dispatch('click');
		await flush();
		expect(store.addToCart).toHaveBeenCalledWith(
			expect.objectContaining({ productId: 5, expectedPriceToman: 1000 }));
		expect(toast.show.mock.calls.some(([m]) => String(m).includes('قیمت تغییر'))).toBe(true);
		store.addToCart = vi.fn(async () => { throw { messageFa: 'خطای سرور' }; });
		toast.show.mockClear();
		tbody.querySelector('[data-jaam-daily-buy="5"]').dispatch('click');
		await flush();
		expect(toast.show).not.toHaveBeenCalled(); // store already toasted
	});
	it('variation buy goes through unified store with attributes', async () => {
		const payload = {
			inquiry: false,
			groups: [{ key: 'pa_color', label: 'رنگ', options: [{ value: 'black', label: 'مشکی' }] }],
			variations: [{
				id: 11, attributes: { pa_color: 'black' }, price_toman: 1000,
				regular_price_toman: 1000, in_stock: true, purchasable: true,
				enabled: true, sku: 'A', image: null,
			}],
		};
		const opt = el('a', { 'data-jaam-option': '', 'data-group': 'pa_color', 'data-value': 'black', href: '#' });
		const buy = el('button', { 'data-jaam-buy': '' });
		const form = el('form', {
			'data-jaam-buy-form': '', 'data-endpoint': '/r/cart/add',
			'data-product-id': '5', 'data-nonce': 'n',
		}, [el('input', { name: 'variation_id' }), el('input', { name: 'attribute_pa_color' })]);
		const root = el('div', {}, [
			el('script', { 'data-jaam-variation-data': '', text: JSON.stringify(payload) }),
			opt, el('span', { 'data-jaam-price': '' }),
			el('span', { 'data-jaam-stock': '' }), el('span', { 'data-jaam-sku': '' }),
			el('p', { 'data-jaam-variation-message': '' }), buy, form,
		]);
		makeDoc(root);
		const store = fakeStore([]);
		store.addToCart = vi.fn(async () => ({ price_changed: false }));
		vi.stubGlobal('window', { jaamStore: store, jaamUi: { toast: { show: vi.fn() } } });
		vi.stubGlobal('location', { href: 'http://x/p/5' });
		vi.stubGlobal('history', { replaceState: vi.fn() });
		initVariationPicker(root, { toast: { show: vi.fn() } });
		opt.dispatch('click');
		buy.dispatch('click');
		await flush();
		expect(store.addToCart).toHaveBeenCalledWith(expect.objectContaining({
			productId: 5, variationId: 11,
			attributes: { attribute_pa_color: 'black' },
		}));
	});
});

describe('orders client (IIFE)', () => {
	async function boot(root, fetchFn, extra = {}) {
		const doc = makeDoc(root);
		vi.stubGlobal('document', doc);
		// Fix round 1 item 2: orders.js runs on the ONE real
		// Store client over the stubbed fetch.
		const mem = new Map();
		const realStore = unifyStore(createStore({
			fetch: fetchFn, restBase: '/r',
			toast: { show: vi.fn() },
			storage: {
				getItem: (k) => mem.get(k) ?? null,
				setItem: (k, v) => mem.set(k, String(v)),
				removeItem: (k) => mem.delete(k),
			},
		}));
		vi.stubGlobal('window', {
			jaamStore: realStore,
			crypto: { randomUUID: () => 'uuid-1' },
			location: { reload: vi.fn() },
			...extra,
		});
		vi.stubGlobal('navigator', { onLine: true, clipboard: { writeText: vi.fn(async () => {}) } });
		vi.stubGlobal('fetch', fetchFn);
		vi.resetModules();
		await import('../../wp-content/themes/jaamstore/assets/js/orders.js');
		await flush();
		return doc;
	}
	const jsonRes = (data, ok = true, status = 200) => ({
		ok, status, json: async () => (ok ? { data } : { error: data }),
	});
	it('cart inc/remove/wishlist-move update from server cart', async () => {
		const row = el('div', { 'data-cart-item': 'k1' }, [
			el('span', { 'data-cart-qty': '', text: '۱' }),
			el('span', { 'data-cart-line': '' }),
			el('button', { 'data-cart-inc': '' }),
			el('button', { 'data-cart-dec': '' }),
			el('button', { 'data-cart-remove': '' }),
			el('button', { 'data-cart-wishlist': '', 'data-product-id': '5' }),
			el('p', { 'data-cart-error': '' }),
		]);
		const cart = el('div', { id: 'jaam-cart', 'data-nonce': 'n', 'data-rest-base': '/r' }, [
			row, el('span', { 'data-cart-subtotal': '' }), el('span', { 'data-cart-total': '' }),
		]);
		const calls = [];
		const fetchFn = vi.fn(async (url, opts) => {
			calls.push([String(url), opts]);
			if (String(url).endsWith('/state')) return jsonRes({ wishlist_ids: [], compare_ids: [], cart: { items: [], count: 0 } });
			if (String(url).includes('/state/wishlist/toggle')) return jsonRes({ ids: [5] });
			const body = JSON.parse(opts.body);
			return jsonRes({
				items: body.quantity > 0
					? [{ key: 'k1', quantity: body.quantity, line_total_toman: 2000 }] : [],
				subtotal_toman: 2000, total_toman: 2000,
			});
		});
		await boot(cart, fetchFn);
		row.querySelector('[data-cart-inc]').dispatch('click');
		await flush();
		expect(row.querySelector('[data-cart-qty]').textContent).toBe('۲');
		expect(row.querySelector('[data-cart-total]')?.textContent ?? cart.querySelector('[data-cart-total]').textContent)
			.toContain('تومان');
		row.querySelector('[data-cart-wishlist]').dispatch('click');
		await flush();
		expect(calls.some(([u]) => u.includes('/state/wishlist/toggle'))).toBe(true);
	});
	it('checkout quote + submit success shows code once; error maps fields', async () => {
		const fields = {};
		const mk = (name, value = '') => { const i = el('input', { name, value }); fields[name] = i; return i; };
		const form = el('form', { id: 'jaam-order-form', 'data-nonce': 'n', 'data-rest-base': '/r' }, [
			mk('name', 'رضا'), mk('mobile', '09120000000'), mk('province', 'اصفهان'),
			mk('city', 'اصفهان'), mk('postcode', '1234567890'), mk('address', 'خیابان'),
			mk('note'), mk('email'), mk('coupon'), mk('honeypot'), mk('form_token', 't'),
			el('input', { name: 'terms_accepted', type: 'checkbox', checked: true }),
			el('p', { 'data-error': 'mobile' }), el('p', { 'data-error': 'form' }),
		]);
		fields.terms_accepted = form.querySelector('[name="terms_accepted"]');
		form.elements = { namedItem: (n) => fields[n] || null };
		const shipping = el('div', { id: 'jaam-shipping-methods' },
			[el('p', { 'data-shipping-state': '' })]);
		const submit = el('button', { id: 'jaam-order-submit' });
		const success = el('div', { id: 'jaam-order-success', hidden: true });
		const root = el('div', {}, [form, shipping, submit, success]);
		let failOrder = false;
		const fetchFn = vi.fn(async (url, opts) => {
			if (String(url).includes('/shipping/quote')) {
				return jsonRes({ methods: [{ id: 'post', label: 'پست', cost_toman: 50000 }], selected_method_id: 'post' });
			}
			if (failOrder) {
				return jsonRes({ message_fa: 'خطا', fields: { mobile: 'موبایل نادرست' } }, false, 422);
			}
			expect(opts.headers['Idempotency-Key']).toBeTruthy();
			return jsonRes({ code: 'JM-1234', totals: { total_toman: 150000, shipping_unknown: false } });
		});
		await boot(root, fetchFn);
		fields.province.dispatch('change');
		await flush();
		expect(shipping.textContent).toContain('پست');
		failOrder = true;
		form.dispatch('submit');
		await flush();
		expect(form.querySelector('[data-error="mobile"]').textContent).toBe('موبایل نادرست');
		failOrder = false;
		form.dispatch('submit');
		await flush();
		expect(success.hidden).toBe(false);
		expect(success.innerHTML).toContain('JM-1234');
		success.querySelector('[data-copy-code]').dispatch('click');
		expect(navigator.clipboard.writeText).toHaveBeenCalledWith('JM-1234');
	});
	it('trace + wishlist render, inquiry has no buy, add/remove sync', async () => {
		const traceFields = {
			code: el('input', { name: 'code', value: 'JM-1' }),
			mobile: el('input', { name: 'mobile', value: '0912' }),
		};
		const traceForm = el('form', { id: 'jaam-trace-form', 'data-rest-base': '/r' }, [
			traceFields.code, traceFields.mobile, el('p', { 'data-trace-error': '' }),
		]);
		traceForm.elements = { namedItem: (n) => traceFields[n] || null };
		const result = el('div', { 'data-trace-result': '', hidden: true });
		const grid = el('div', { 'data-wishlist-grid': '' });
		const wishlist = el('div', { id: 'jaam-wishlist', 'data-nonce': 'n' }, [
			grid, el('p', { 'data-wishlist-empty': '' }), el('p', { 'data-wishlist-error': '' }),
		]);
		const counter = el('span', { 'data-wishlist-count': '' });
		const root = el('div', {}, [traceForm, result, wishlist, counter]);
		let wishIds = [5, 6];
		const fetchFn = vi.fn(async (url) => {
			const u = String(url);
			if (u.includes('/orders/trace')) {
				return jsonRes({
					status_label: 'در انتظار تأیید', created_at_jalali: '1405/09/28',
					items: [{ title: '<گوشی>', quantity: 1, line_total_toman: 1000 }],
					totals: { total_toman: 1000, shipping_unknown: true },
				});
			}
			if (u.endsWith('/state')) return jsonRes({ wishlist_ids: wishIds, compare_ids: [], cart: { items: [], count: 0 } });
			if (u.includes('/catalog')) {
				return jsonRes({ items: [
					{ id: 5, title: 'قابل خرید', url: '/p/5', type: 'simple', purchasable: true, price: { is_inquiry: false, price_toman: 1000 } },
					{ id: 6, title: 'استعلامی', url: '/p/6', type: 'simple', purchasable: true, price: { is_inquiry: true, price_toman: null } },
				] });
			}
			if (u.includes('/cart/add')) return jsonRes({ items: [] });
			if (u.includes('/state/wishlist/toggle')) { wishIds = [6]; return jsonRes({ ids: wishIds }); }
			return jsonRes({});
		});
		await boot(root, fetchFn);
		await flush();
		expect(counter.textContent).toBe('۲');
		expect(grid.querySelector('[data-wish-add="5"]')).not.toBeNull();
		expect(grid.querySelector('[data-wish-add="6"]')).toBeNull();
		grid.querySelector('[data-wish-add="5"]').dispatch('click');
		await flush();
		expect(grid.querySelector('[data-wish-add="5"]').textContent).toContain('اضافه شد');
		grid.querySelector('[data-wish-remove="5"]').dispatch('click');
		await flush();
		expect(counter.textContent).toBe('۱');
		traceForm.dispatch('submit');
		await flush();
		expect(result.hidden).toBe(false);
		expect(result.innerHTML).toContain('&lt;گوشی&gt;');
		expect(result.innerHTML).toContain('در انتظار تأیید');
	});
});

describe('store DOM binding + unified contract', () => {
	it('badges/pressed sync, fallback card clicks, no double toggle', async () => {
		const badgeW = el('span', { 'data-jaam-badge': 'wishlist' });
		const badgeC = el('span', { 'data-jaam-badge': 'cart' });
		const count = el('span', { 'data-jaam-compare-count': '' });
		const fav = el('button', { 'data-jaam-card-action': 'favorite' });
		const cmp = el('button', { 'data-jaam-card-action': 'compare' });
		const cart = el('button', { 'data-jaam-card-action': 'cart' });
		const card = el('article', { 'data-product-id': '5' }, [fav, cmp, cart]);
		const solo = el('button', { 'data-jaam-compare': '5', text: 'افزودن به مقایسه' });
		const root = el('div', {}, [badgeW, badgeC, count, card, solo]);
		const doc = makeDoc(root);
		doc.documentElement = el('html');
		const subs = [];
		const state = {
			wishlist: { ids: [5] }, compare: { ids: [] },
			cart: { data: { count: 2 } }, loaded: true,
		};
		const store = {
			state,
			subscribe: (fn) => { subs.push(fn); return () => {}; },
			toggleWishlist: vi.fn(async () => [5]),
			toggleCompare: vi.fn(async () => {
				state.compare.ids = [5];
				subs.forEach((fn) => fn(state));
				return [5];
			}),
			addToCart: vi.fn(async () => ({})),
			load: vi.fn(async () => {}),
		};
		bindStoreDom(store, doc);
		expect(badgeW.hidden).toBe(false);
		expect(badgeW.textContent).toBe('۱');
		expect(badgeC.textContent).toBe('۲');
		expect(fav.getAttribute('aria-pressed')).toBe('true');
		expect(count.hidden).toBe(true);
		doc.dispatch('click', cmp);
		await flush();
		expect(store.toggleCompare).toHaveBeenCalledWith(5);
		expect(solo.textContent).toBe('حذف از مقایسه');
		expect(count.hidden).toBe(false);
		doc.dispatch('click', cart);
		await flush();
		expect(store.addToCart).toHaveBeenCalledWith({ productId: 5 });
		// product-card.js present: fallback stands down.
		doc.documentElement.dataset.jaamCards = '1';
		store.toggleWishlist.mockClear();
		doc.dispatch('click', fav);
		expect(store.toggleWishlist).not.toHaveBeenCalled();
	});
	it('createStore load/clear/updateCartItem through unified wrapper', async () => {
		const calls = [];
		const fetchImpl = vi.fn(async (url, opts) => {
			calls.push([String(url), opts]);
			const data = String(url).endsWith('/state')
				? { wishlist_ids: [5], compare_ids: [9], nonce: 'n1',
					cart: { items: [], count: 0, subtotal_toman: 0, discount_toman: 0, total_toman: 0, coupon: null } }
				: String(url).includes('/cart/update')
					? { items: [], count: 0, subtotal_toman: 0, discount_toman: 0, total_toman: 0, coupon: null }
					: { ids: [] };
			return { ok: true, status: 200, headers: { get: () => null },
				json: async () => ({ data }) };
		});
		const storage = { getItem: () => null, setItem: vi.fn(), removeItem: vi.fn() };
		const raw = createStore({ fetch: fetchImpl, toast: { show: vi.fn() }, storage, restBase: '/r' });
		const store = unifyStore(raw);
		await store.load();
		expect(store.getState().wishlist.ids).toEqual([5]);
		expect(await store.toggleFavorite(5)).toMatchObject({ active: false });
		await store.clearCompare();
		await store.updateCartItem('k1', 3);
		expect(calls.some(([u]) => u.includes('/cart/update'))).toBe(true);
		expect(store.refreshState).not.toBe(store.load); // fix round 2: fresh re-read
	});
});

/* Fix round 1 integration: coverage for the rewritten client
 * paths (audit item 19 — floors were red on compare/tray/
 * picker/compare-store/orders). Behavioural, same harness. */
describe('compare-store guards', () => {
	it('toast variants, id shapes, subscribe channels', () => {
		const fn = vi.fn(); showToast({ toast: fn }, 'پیام', 'success');
		expect(fn).toHaveBeenCalledWith('پیام', 'success');
		const obj = { show: vi.fn() }; showToast({ toast: obj }, 'خطا');
		expect(obj.show).toHaveBeenCalledWith('خطا', { type: 'error' });
		showToast({}, ''); showToast({ toast: obj }, '');
		expect(compareIdsFrom({ compare: { ids: [{ id: 5 }, '9', 5, 0, -1] } }))
			.toEqual([5, 9]);
		expect(compareIdsFrom({ compareIds: [1, 2, 3, 4, 5] })).toEqual([1, 2, 3, 4]);
		expect(compareIdsFrom({ compare: 'x' })).toEqual([]);
		expect(compareIdsFrom(null)).toEqual([]);
		expect(readCompareIds(null)).toEqual([]);
		expect(readCompareIds({ getState: () => { throw new Error('x'); } })).toEqual([]);
		expect(readCompareIds({ state: { compare: { ids: [7] } } })).toEqual([7]);
		const seen = [];
		const off1 = subscribeStore(
			{ onChange: (h) => { h({ compare: { ids: [3] } }); return () => seen.push('off'); } },
			(ids) => seen.push(ids));
		off1();
		let eventFn; const removed = [];
		const win = {
			addEventListener: (t, f) => { eventFn = f; },
			removeEventListener: (t) => removed.push(t),
		};
		const off2 = subscribeStore({}, (ids) => seen.push(ids), win);
		eventFn({ detail: { compare: { ids: [8] } } });
		eventFn({});
		off2();
		expect(seen).toEqual([[3], 'off', [8], []]);
		expect(removed).toEqual(['jaam:store']);
	});

	it('add/remove/clear guard rails never call the store blindly', async () => {
		const toast = { show: vi.fn() };
		const full = fakeStore([1, 2, 3, 4]);
		expect(await addToCompare(full, 2, { toast }))
			.toMatchObject({ ok: false, reason: 'duplicate' });
		expect(await addToCompare(full, 9, { toast }))
			.toMatchObject({ ok: false, reason: 'full' });
		expect(full.toggleCompare).not.toHaveBeenCalled();
		expect(await removeFromCompare(full, 99, { toast }))
			.toMatchObject({ ok: true });
		expect(await addToCompare(null, 5, { toast }))
			.toMatchObject({ ok: false, reason: 'not-ready' });
		expect(await addToCompare(fakeStore([]), 5,
			{ toast, isOnline: () => false }))
			.toMatchObject({ ok: false, reason: 'offline' });
		const msgStore = fakeStore([]);
		msgStore.toggleCompare = vi.fn(async () => ({ message: 'افزوده شد' }));
		expect((await addToCompare(msgStore, 5, { toast })).ok).toBe(true);
		for (const err of [{ code: 'compare_full' }, { messageFa: 'سرور' }, {}]) {
			const s = fakeStore([]);
			s.toggleCompare = vi.fn(async () => { throw err; });
			expect((await addToCompare(s, 5,
				{ toast, isOnline: () => true })).ok).toBe(false);
		}
		const offStore = fakeStore([]);
		offStore.toggleCompare = vi.fn(async () => { throw {}; });
		expect(await addToCompare(offStore, 5,
			{ toast, isOnline: () => false }))
			.toMatchObject({ ok: false, reason: 'offline' });
		expect(offStore.toggleCompare).not.toHaveBeenCalled();
		expect(await clearCompare(fakeStore([]), { toast }))
			.toMatchObject({ ok: true, ids: [] });
		expect(await clearCompare(fakeStore([1]),
			{ toast, isOnline: () => false }))
			.toMatchObject({ ok: false, reason: 'offline' });
		const toggleOnly = fakeStore([1, 2]); delete toggleOnly.clearCompare;
		expect((await clearCompare(toggleOnly, { toast })).ok).toBe(true);
		expect(toggleOnly.ids()).toEqual([]);
		expect(await clearCompare({ state: { compare: { ids: [1] } } }, { toast }))
			.toMatchObject({ ok: false, reason: 'not-ready' });
		const failClear = fakeStore([1]);
		failClear.clearCompare = vi.fn(async () => { throw { code: 'x' }; });
		expect(await clearCompare(failClear, { toast }))
			.toMatchObject({ ok: false, reason: 'x' });
	});
});

describe('compare page fix-round paths', () => {
	it('normalizeFa arabic digits/letters; null page', () => {
		expect(normalizeFa('١٢٣ يك ة')).toBe('123 یک ه');
		expect(normalizeFa(null)).toBe('');
		expect(initComparePage(null, { document: makeDoc(el('div')) })).toBeNull();
	});

	it('queued rebuild restores focus/group/scroll/filter', async () => {
		const search = el('input', { 'data-compare-search': '', value: 'باتری' });
		search.selectionStart = 2; search.setSelectionRange = vi.fn();
		const diff = el('input', { 'data-compare-diff': '', type: 'checkbox', checked: true });
		const summary = el('summary', { text: 'نمایشگر' });
		const group = el('details', { class: 'compare-group' }, [summary]);
		group.open = true;
		const board = el('div', { class: 'comparison-board', 'data-board-ids': '5' }, [group]);
		board.scrollLeft = 42;
		const dynamic = el('div', { 'data-compare-dynamic': '' }, [search, diff, board]);
		const page = el('main', { 'data-compare-page': '', 'data-compare-url': 'http://x/compare/?ids=5' }, [dynamic]);
		const doc = makeDoc(page); doc.activeElement = search;
		const mkFresh = (ids) => {
			const s2 = el('input', { 'data-compare-search': '' });
			s2.setSelectionRange = vi.fn();
			const d2 = el('input', { 'data-compare-diff': '', type: 'checkbox' });
			const g2 = el('details', { class: 'compare-group' },
				[el('summary', { text: 'نمایشگر' })]);
			const b2 = el('div', { class: 'comparison-board', 'data-board-ids': ids }, [g2]);
			return { frag: el('div', { 'data-compare-dynamic': '' }, [s2, d2, b2]), s2, d2, g2, b2 };
		};
		const fresh1 = mkFresh('5'); const fresh2 = mkFresh('5,9');
		let release; let call = 0;
		const urls = [];
		const fetchFn = vi.fn((url) => {
			urls.push(String(url)); call += 1;
			if (call === 1) return new Promise((res) => {
				release = () => res({ ok: true, text: async () => 'a' });
			});
			return Promise.resolve({ ok: true, text: async () => 'b' });
		});
		class P { parseFromString(html) {
			return { querySelector: () => (html === 'a' ? fresh1.frag : fresh2.frag) };
		} }
		const handlers = {};
		vi.stubGlobal('window', { addEventListener: (t, f) => { handlers[t] = f; } });
		vi.stubGlobal('location', { href: 'http://x/compare/' });
		vi.stubGlobal('history', { replaceState: vi.fn() });
		vi.stubGlobal('navigator', { onLine: true });
		const store = fakeStore([5]);
		const api = initComparePage(page, {
			document: doc, store, toast: { show: vi.fn() }, fetch: fetchFn, DOMParser: P,
		});
		await flush();
		const p1 = api.rebuild([5]);
		const p2 = api.rebuild([5, 9]); // queued, latest wins
		expect(p2).toBe(p1);
		release();
		expect(await p1).toBe(true);
		expect(urls).toHaveLength(2);
		expect(urls[1]).toContain('ids=5%2C9');
		expect(fresh2.s2.value).toBe('باتری');
		expect(fresh2.d2.checked).toBe(true);
		expect(fresh2.g2.open).toBe(true);
		expect(fresh2.b2.scrollLeft).toBe(42);
		expect(fresh2.s2._focused).toBe(true);
		expect(fresh2.s2.setSelectionRange).toHaveBeenCalledWith(2, 2);
		handlers['jaam:store-ready']();
		await flush();
		// Empty ids: param deleted, missing fragment keeps board.
		class P2 { parseFromString() { return { querySelector: () => null }; } }
		const page2 = el('main', { 'data-compare-page': '', 'data-compare-url': 'http://x/compare/?ids=5' },
			[el('div', { 'data-board-ids': '5' }), el('div', { 'data-compare-dynamic': '' })]);
		makeDoc(page2);
		const toast2 = { show: vi.fn() };
		const api2 = initComparePage(page2, {
			document: page2.ownerDocument, store: fakeStore([]), toast: toast2,
			fetch: vi.fn(async () => ({ ok: true, text: async () => '' })), DOMParser: P2,
		});
		expect(await api2.rebuild([])).toBe(false);
		expect(toast2.show).toHaveBeenCalled();
	});

	it('add intent lazy-loads picker; cart guards', async () => {
		const dialog = el('dialog', { 'data-compare-picker': '', 'data-rest-base': '/r' }, [
			el('input', { 'data-picker-search': '' }),
			el('select', { 'data-picker-category': '' }),
			el('div', { 'data-picker-items': '' }),
			el('div', { 'data-picker-state': '' }),
			el('span', { 'data-picker-page': '' }),
			el('button', { 'data-picker-prev': '' }),
			el('button', { 'data-picker-next': '' }),
		]);
		const rail = el('div', { 'data-compare-suggestions': '' });
		const add = el('button', { 'data-compare-add': '' });
		const label = el('span', { 'data-price-label': '5', text: '۱۰۰ تومان' });
		const cartBtn = el('button', { 'data-compare-cart': '5' });
		const page = el('main', { 'data-compare-page': '', 'data-compare-url': 'http://x/compare/' },
			[el('div', { 'data-board-ids': '' }), add, rail, dialog, label, cartBtn]);
		const doc = makeDoc(page);
		let ioCb;
		vi.stubGlobal('IntersectionObserver', class {
			constructor(cb) { ioCb = cb; } observe() {} disconnect() {}
		});
		vi.stubGlobal('window', { addEventListener: vi.fn() });
		vi.stubGlobal('location', { href: 'http://x/compare/' });
		vi.stubGlobal('navigator', { onLine: true });
		const fetchFn = vi.fn(async () => okJson({
			items: [{ id: 7, title: 'پیشنهاد', in_stock: true, price: { price_toman: 1 } }],
			meta: { total_pages: 1 },
		}));
		const store = fakeStore([]);
		delete store.addToCart;
		const toast = { show: vi.fn() };
		initComparePage(page, { document: doc, store, toast, fetch: fetchFn });
		ioCb([{ isIntersecting: true }]);
		// Picker arrives via dynamic import(); under v8 coverage
		// load that outlasts a fixed 6-tick flush (named flake,
		// fix round 2 integration). Wait on the condition.
		await vi.waitFor(
			() => expect(rail.textContent).toContain('پیشنهاد'),
			{ timeout: 10000, interval: 20 });
		add.dispatch('click');
		await flush();
		expect(dialog.open).toBe(true);
		cartBtn.dispatch('click'); // no addToCart: not-ready toast
		await flush();
		expect(toast.show.mock.calls.some(([m]) => String(m).includes('فعال نشده'))).toBe(true);
		store.addToCart = vi.fn(async () => { throw { priceLabel: '۱۱۰ تومان' }; });
		cartBtn.dispatch('click');
		await flush();
		expect(label.textContent).toBe('۱۱۰ تومان');
		expect(cartBtn.disabled).toBe(false);
	});
});

describe('tray/picker fix-round paths', () => {
	it('tray: stale catalog, deleted name, focus, clear focus, errors', async () => {
		const list = el('div', { 'data-tray-products': '' });
		const toggle = el('button', { 'data-tray-toggle': '' });
		const clear = el('button', { 'data-tray-clear': '' });
		const tray = el('section', { 'data-compare-tray': '', 'data-rest-base': '/r' },
			[list, clear, toggle]);
		const compareCtl = el('button', { 'data-jaam-compare': '5' });
		const root = el('div', {}, [tray, compareCtl]);
		const doc = makeDoc(root);
		vi.stubGlobal('window', { addEventListener: vi.fn() });
		const store = fakeStore([5, 9]);
		let release;
		const fetchFn = vi.fn(() => new Promise((res) => { release = res; }));
		const storage = { getItem: () => null, setItem: () => { throw new Error('x'); } };
		const api = initCompareTray(tray, {
			document: doc, store, sessionStorage: storage, fetch: fetchFn,
		});
		await flush();
		expect(list.textContent).toContain('محصول ۵');
		doc.activeElement = list.querySelector('[data-tray-remove="9"]');
		release({ ok: true, json: async () => ({ data: { items: [
			{ id: 5, title: 'پنج', image: { src: '/a.jpg' } },
		] } }) });
		await flush();
		expect(list.textContent).toContain('محصول حذف‌شده');
		expect(list.querySelector('[data-tray-remove="9"]')._focused).toBe(true);
		toggle.dispatch('click'); // storage throws, still collapses
		expect(api.collapsed).toBe(true);
		store.toggleCompare = vi.fn(async () => { throw new Error('x'); });
		list.querySelector('[data-tray-remove="5"]').dispatch('click');
		await flush();
		expect(store.ids()).toEqual([5, 9]);
		clear.dispatch('click');
		await flush();
		expect(tray.hidden).toBe(true);
		expect(compareCtl._focused).toBe(true);
		api.destroy();
		// No list element / no restBase branches.
		const bare = el('section', { 'data-compare-tray': '' }, []);
		makeDoc(bare);
		const api2 = initCompareTray(bare, {
			document: bare.ownerDocument, store: fakeStore([3]), sessionStorage: null,
		});
		await flush();
		expect(bare.hidden).toBe(false);
		api2.destroy();
	});

	it('picker: same-category fallback, focus, empty, offline, cap, modals', async () => {
		const search = el('input', { 'data-picker-search': '' });
		const category = el('select', { 'data-picker-category': '' });
		const items = el('div', { 'data-picker-items': '' });
		const state = el('div', { 'data-picker-state': '' });
		const page = el('span', { 'data-picker-page': '' });
		const prev = el('button', { 'data-picker-prev': '' });
		const next = el('button', { 'data-picker-next': '' });
		const dialog = el('dialog', { 'data-compare-picker': '', 'data-rest-base': '/r' },
			[search, category, items, state, page, prev, next]);
		const rail = el('div', { 'data-compare-suggestions': '' });
		const board = el('div', { 'data-category-slug': 'mobile' });
		const root = el('div', {}, [dialog, rail, board]);
		const doc = makeDoc(root);
		vi.stubGlobal('window', { addEventListener: vi.fn() });
		vi.stubGlobal('navigator', { onLine: true });
		const store = fakeStore([1, 2, 3]);
		const urls = [];
		let mode = 'ok';
		const fetchFn = vi.fn(async (url) => {
			urls.push(String(url));
			if (mode === 'fail') throw new Error('down');
			if (String(url).includes('category=mobile')) {
				return okJson({ items: [], meta: { total_pages: 1 } });
			}
			if (mode === 'empty') return okJson({ items: [], meta: { total_pages: 1 } });
			return okJson({ items: [
				{ id: 4, title: 'چهار', in_stock: true, image: { src: '/4.jpg' }, price: { price_toman: 4 } },
			], meta: { total_pages: 1 } });
		});
		const modals = { open: vi.fn(), close: vi.fn() };
		const api = initComparePicker(dialog, {
			document: doc, store, fetch: fetchFn, toast: { show: vi.fn() },
			debounceMs: 0, modals,
		});
		await flush();
		// Same-category empty -> unfiltered fallback filled the rail.
		expect(urls.some((u) => u.includes('category=mobile'))).toBe(true);
		expect(rail.textContent).toContain('چهار');
		api.open(null);
		await flush();
		expect(modals.open).toHaveBeenCalled();
		// Default category is the board slug until manually changed.
		expect(urls.at(-1)).toContain('category=mobile');
		category.value = 'laptop'; category.dispatch('change');
		await flush();
		expect(urls.at(-1)).toContain('category=laptop');
		category.value = ''; category.dispatch('change');
		await flush();
		expect(urls.at(-1)).not.toContain('category=');
		// Focus restore on re-render (item + pager).
		doc.activeElement = items.querySelector('[data-picker-item="4"]');
		api.renderItems([{ id: 4, title: 'چهار', in_stock: true, price: { price_toman: 4 } }]);
		expect(items.querySelector('[data-picker-item="4"]')._focused).toBe(true);
		doc.activeElement = next;
		api.renderItems([{ id: 4, title: 'چهار', in_stock: true, price: { price_toman: 4 } }]);
		// Selecting the 4th closes via modals.
		doc.dispatch('click', items.querySelector('[data-picker-item="4"]'));
		await flush();
		expect(store.ids()).toEqual([1, 2, 3, 4]);
		expect(modals.close).toHaveBeenCalled();
		// Empty + offline error states.
		mode = 'empty'; search.value = 'xyz'; await api.load();
		expect(state.textContent).toContain('پیدا نشد');
		search.value = ''; await api.load();
		expect(state.textContent).toContain('برای انتخاب نیست');
		mode = 'fail'; vi.stubGlobal('navigator', { onLine: false }); await api.load();
		expect(state.textContent).toContain('اتصال اینترنت قطع است');
		expect(initComparePicker(null, { document: makeDoc(el('div')) })).toBeNull();
		// Suggestion add failure re-enables the button.
		const railBtn = rail.querySelector('[data-suggestion-item="4"]');
		railBtn.dispatch('click'); // duplicate now: ok=false
		await flush();
		expect(railBtn.disabled).toBe(false);
	});
});

describe('orders fix-round paths', () => {
	async function boot(root, fetchFn, extra = {}) {
		const doc = makeDoc(root);
		vi.stubGlobal('document', doc);
		const mem = new Map();
		const realStore = unifyStore(createStore({
			fetch: fetchFn, restBase: '/r', toast: { show: vi.fn() },
			storage: {
				getItem: (k) => mem.get(k) ?? null,
				setItem: (k, v) => mem.set(k, String(v)),
				removeItem: (k) => mem.delete(k),
			},
		}));
		vi.stubGlobal('window', {
			jaamStore: realStore,
			crypto: { randomUUID: () => 'uuid-1' },
			location: { reload: vi.fn() },
			...extra,
		});
		vi.stubGlobal('navigator', extra.navigator
			|| { onLine: true, clipboard: { writeText: vi.fn(async () => {}) } });
		vi.stubGlobal('fetch', fetchFn);
		vi.resetModules();
		await import('../../wp-content/themes/jaamstore/assets/js/orders.js');
		await flush();
		return doc;
	}
	const jsonRes = (data, ok = true, status = 200) => ({
		ok, status, json: async () => (ok ? { data } : { error: data }),
	});
	const cartRow = (key, qty, pid) => el('div', { 'data-cart-item': key }, [
		el('span', { 'data-cart-qty': '', text: qty }),
		el('span', { 'data-cart-line': '' }),
		el('button', { 'data-cart-inc': '' }),
		el('button', { 'data-cart-dec': '' }),
		el('button', { 'data-cart-remove': '' }),
		el('button', { 'data-cart-wishlist': '', 'data-product-id': String(pid) }),
		el('p', { 'data-cart-error': '' }),
	]);

	it('cart discount line, dec/remove focus, empty state, errors', async () => {
		const row1 = cartRow('k1', '۲', 5);
		const row2 = cartRow('k2', '۱', 9);
		const itemsBox = el('div', { class: 'cart-items' }, [row1, row2]);
		const total = el('b', { 'data-cart-total': '' });
		const costLine = el('div', { class: 'cost-line' }, [total]);
		const summary = el('div', { class: 'summary-box' },
			[el('a', { class: 'button', href: '/checkout' })]);
		const cart = el('div', { id: 'jaam-cart' }, [
			itemsBox, el('span', { 'data-cart-subtotal': '' }), costLine, summary,
		]);
		let step = 0;
		const fetchFn = vi.fn(async (url, opts) => {
			const u = String(url);
			if (u.endsWith('/state')) {
				return jsonRes({ wishlist_ids: [5], compare_ids: [], cart: { items: [], count: 0 } });
			}
			step += 1;
			if (step === 1) { // dec k1 2->1, discount appears
				return jsonRes({ items: [
					{ key: 'k1', quantity: 1, line_total_toman: 1000 },
					{ key: 'k2', quantity: 1, line_total_toman: null },
				], subtotal_toman: 2000, discount_toman: 500, total_toman: 1500 });
			}
			if (step === 2) { // wish-move k1 (already wishlisted): removed, discount hides
				return jsonRes({ items: [
					{ key: 'k2', quantity: 1, line_total_toman: 1000 },
				], subtotal_toman: 1000, discount_toman: 0, total_toman: 1000 });
			}
			if (step === 3) return jsonRes({ message_fa: 'خطای سبد' }, false, 422);
			return jsonRes({ items: [], subtotal_toman: 0, discount_toman: 0, total_toman: 0 });
		});
		const doc = await boot(cart, fetchFn);
		expect(row2.querySelector('[data-cart-dec]').getAttribute('aria-disabled')).toBe('true');
		row1.querySelector('[data-cart-dec]').dispatch('click');
		await flush();
		expect(cart.querySelector('[data-cart-discount]').textContent).toContain('۵۰۰');
		doc.activeElement = row1.querySelector('[data-cart-wishlist]');
		row1.querySelector('[data-cart-wishlist]').dispatch('click');
		await flush();
		expect(cart.querySelector('[data-cart-item="k1"]')).toBeNull();
		expect(cart.querySelector('[data-cart-discount]')
			.closest('.cost-line').hidden).toBe(true);
		row2.querySelector('[data-cart-inc]').dispatch('click');
		await flush();
		expect(row2.querySelector('[data-cart-error]').textContent).toContain('خطای سبد');
		row2.querySelector('[data-cart-remove]').dispatch('click');
		await flush();
		expect(cart.querySelector('[data-cart-empty]')).not.toBeNull();
		expect(summary.querySelector('a').getAttribute('aria-disabled')).toBe('true');
		expect(summary.querySelector('a').getAttribute('href')).toBeNull();
	});

	it('checkout quote states, key rotation, no-code success, copy fallback', async () => {
		const fields = {};
		const mk = (name, value = '') => { const i = el('input', { name, value }); fields[name] = i; return i; };
		const form = el('form', { id: 'jaam-order-form' }, [
			mk('name', 'رضا'), mk('mobile', '09120000000'), mk('province'),
			mk('city'), mk('postcode'), mk('address', 'خیابان'),
			mk('note'), mk('email'), mk('coupon'), mk('honeypot'), mk('form_token', 't'),
			el('input', { name: 'terms_accepted', type: 'checkbox', checked: true }),
			el('p', { 'data-error': 'mobile' }), el('p', { 'data-error': 'form' }),
		]);
		fields.terms_accepted = form.querySelector('[name="terms_accepted"]');
		form.elements = { namedItem: (n) => fields[n] || null };
		const shipping = el('div', { id: 'jaam-shipping-methods' },
			[el('p', { 'data-shipping-state': '' })]);
		const submit = el('button', { id: 'jaam-order-submit' });
		const success = el('div', { id: 'jaam-order-success', hidden: true });
		const root = el('div', {}, [form, shipping, submit, success]);
		let quoteMode = 'empty'; let orderMode = 'fail';
		const keys = [];
		const fetchFn = vi.fn(async (url, opts) => {
			const u = String(url);
			if (u.includes('/shipping/quote')) {
				if (quoteMode === 'fail') return jsonRes({ message_fa: 'خطای حمل' }, false, 422);
				if (quoteMode === 'methods') {
					return jsonRes({ methods: [
						{ id: 'post', label: 'پست', cost_toman: null },
						{ id: 'tipax', label: 'تیپاکس', cost_toman: 90000 },
					], selected_method_id: 'tipax' });
				}
				return jsonRes({ methods: [], selected_method_id: null });
			}
			keys.push(opts.headers['Idempotency-Key']);
			if (orderMode === 'fail') {
				return jsonRes({ message_fa: 'خطا', fields: { mobile: 'موبایل نادرست' } }, false, 422);
			}
			return jsonRes({ code: 'JM-9', totals: { total_toman: 100, shipping_unknown: true } });
		});
		let uuidN = 0;
		const doc = await boot(root, fetchFn, {
			crypto: { randomUUID: () => `uuid-${++uuidN}` },
			navigator: { onLine: true, clipboard: { writeText: vi.fn(async () => { throw new Error('no'); }) } },
			getSelection: () => ({ removeAllRanges: vi.fn(), addRange: vi.fn() }),
		});
		doc.createRange = () => ({ selectNodeContents: vi.fn() });
		// No province/city yet: guidance, no request.
		fields.province.dispatch('change');
		await flush();
		expect(shipping.textContent).toContain('پس از انتخاب استان');
		fields.province.value = 'اصفهان'; fields.city.value = 'اصفهان';
		fields.city.dispatch('change');
		await flush();
		expect(shipping.textContent).toContain('پس از تماس مشخص می‌شود');
		quoteMode = 'fail';
		fields.postcode.dispatch('change');
		await flush();
		expect(shipping.textContent).toContain('خطای حمل');
		quoteMode = 'methods';
		fields.postcode.dispatch('change');
		await flush();
		expect(shipping.textContent).toContain('تیپاکس');
		expect(shipping.textContent).toContain('پس از تماس');
		form.dispatch('submit');
		await flush();
		expect(form.querySelector('[data-error="mobile"]').textContent)
			.toBe('موبایل نادرست');
		expect(fields.mobile.getAttribute('aria-invalid')).toBe('true');
		// Edit after attempt rotates the idempotency key and
		// clears the field error.
		fields.mobile.dispatch('input');
		expect(form.querySelector('[data-error="mobile"]').textContent).toBe('');
		orderMode = 'code';
		form.dispatch('submit');
		await flush();
		expect(success.innerHTML).toContain('JM-9');
		expect(keys[0]).not.toBe(keys[1]);
		// Clipboard rejects -> selection fallback.
		success.querySelector('[data-copy-code]').dispatch('click');
		await flush();
		expect(success.querySelector('[data-copy-code]').textContent)
			.toContain('دستی کپی کنید');
	});

	it('trace lock/error; wishlist deleted/variable/retry/errors', async () => {
		const traceFields = {
			code: el('input', { name: 'code', value: 'JM-1' }),
			mobile: el('input', { name: 'mobile', value: '0912' }),
		};
		const traceForm = el('form', { id: 'jaam-trace-form' }, [
			traceFields.code, traceFields.mobile,
			el('button', { type: 'submit' }), el('p', { 'data-trace-error': '' }),
		]);
		traceForm.elements = { namedItem: (n) => traceFields[n] || null };
		const result = el('div', { 'data-trace-result': '', hidden: true });
		const grid = el('div', { 'data-wishlist-grid': '' });
		const wError = el('p', { 'data-wishlist-error': '' });
		const wishlist = el('div', { id: 'jaam-wishlist' }, [
			grid, el('p', { 'data-wishlist-empty': '' }), wError,
		]);
		const counter = el('span', { 'data-wishlist-count': '' });
		const h1 = el('h1', { text: 'علاقه‌مندی‌ها' });
		const root = el('div', {}, [traceForm, result, wishlist, counter, h1]);
		let catalogFail = true; let toggleFail = false; let traceCalls = 0;
		const fetchFn = vi.fn(async (url) => {
			const u = String(url);
			if (u.includes('/orders/trace')) {
				traceCalls += 1;
				return jsonRes({ message_fa: 'یافت نشد' }, false, 404);
			}
			if (u.endsWith('/state')) {
				return jsonRes({ wishlist_ids: [5, 99], compare_ids: [], cart: { items: [], count: 0 } });
			}
			if (u.includes('/catalog')) {
				if (catalogFail) return jsonRes({ message_fa: 'خطای کاتالوگ' }, false, 500);
				return jsonRes({ items: [
					{ id: 5, title: 'متغیر', url: '/p/5', type: 'variable', purchasable: true, price: { is_inquiry: false, price_toman: 1000 } },
				] });
			}
			if (u.includes('/state/wishlist/toggle')) {
				if (toggleFail) return jsonRes({ message_fa: 'خطای حذف' }, false, 422);
				return jsonRes({ ids: [5] });
			}
			return jsonRes({});
		});
		await boot(root, fetchFn);
		await flush();
		expect(wError.innerHTML).toContain('خطای کاتالوگ');
		catalogFail = false;
		wError.querySelector('[data-wish-retry]').dispatch('click');
		await flush();
		expect(counter.textContent).toBe('۲');
		expect(grid.children.map((c) => c.innerHTML).join('')).toContain('دیگر در دسترس نیست');
		expect(grid.querySelector('[data-wish-add="5"]')).toBeNull(); // variable
		toggleFail = true;
		grid.querySelector('[data-wish-remove="99"]').dispatch('click');
		await flush();
		expect(wError.textContent).toContain('خطای حذف');
		toggleFail = false;
		grid.querySelector('[data-wish-remove="99"]').dispatch('click');
		grid.querySelector('[data-wish-remove="99"]').dispatch('click'); // busy lock
		await flush();
		expect(counter.textContent).toBe('۱');
		traceForm.dispatch('submit');
		traceForm.dispatch('submit'); // pending lock
		await flush();
		expect(traceCalls).toBe(1);
		expect(traceForm.querySelector('[data-trace-error]').textContent)
			.toContain('یافت نشد');
	});
});
