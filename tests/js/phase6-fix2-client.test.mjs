/**
 * Phase 6 fix round 2 — client items 1-10 (audit round 2
 * synthesis). Behavioural proofs on the real modules with a
 * minimal fake DOM (no jsdom in lockfile): picker single
 * init + rail refresh, quote dead-end, shipping_method
 * RadioNodeList crash, Store races, aria-disabled focus,
 * wishlist render/rail, toast queue, badge name, tray
 * label, honest JS budget (tray charged, modal/megamenu
 * intent-lazy, fixed session ceilings).
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { readFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';
import { join, posix } from 'node:path';
import { minifyJsChecked } from '../../scripts/js-minify-measure.mjs';
import { bindStoreDom, createStore } from
	'../../wp-content/themes/jaamstore/assets/js/store.js';
import { initComparePicker } from
	'../../wp-content/themes/jaamstore/assets/js/compare-picker.js';
import { initCompareTray } from
	'../../wp-content/themes/jaamstore/assets/js/compare-tray.js';
import { initComparePage } from
	'../../wp-content/themes/jaamstore/assets/js/compare.js';
import { createToast } from
	'../../wp-content/themes/jaamstore/assets/js/ui/toast.js';

const root = process.cwd();
const theme = 'wp-content/themes/jaamstore';
const read = (p) => readFileSync(join(root, p), 'utf8');
const js = (name) => read(`${theme}/assets/js/${name}`);
const flush = async () => {
	for (let i = 0; i < 8; i += 1) await new Promise((r) => setTimeout(r, 0));
};
const deferred = () => {
	let resolve; let reject;
	const promise = new Promise((res, rej) => { resolve = res; reject = rej; });
	return { promise, resolve, reject };
};
const jsonRes = (data, ok = true, status = 200) => ({
	ok, status, headers: { get: () => null },
	json: async () => (ok ? { data } : { error: data }),
});

const kebab = (s) => s.replace(/[A-Z]/g, (c) => `-${c.toLowerCase()}`);
class El {
	constructor(tag = 'div') {
		this.tagName = tag.toUpperCase(); this.children = [];
		this.parentNode = null; this._attrs = {}; this._listeners = {};
		this._classes = new Set(); this._text = ''; this.hidden = false;
		this.disabled = false; this.checked = false; this.value = '';
		this.name = ''; this.type = ''; this.open = false;
		this.options = [];
		const self = this;
		this.dataset = new Proxy({}, {
			get: (_, k) => self._attrs[`data-${kebab(String(k))}`],
			set: (_, k, v) => { self._attrs[`data-${kebab(String(k))}`] = String(v); return true; },
			has: (_, k) => `data-${kebab(String(k))}` in self._attrs,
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
	set id(v) { this._attrs.id = v; }
	get id() { return this._attrs.id || ''; }
	set textContent(v) { this._text = String(v); if (v === '') this.children = []; }
	get textContent() { return this._text + this.children.map((c) => c.textContent).join(''); }
	set innerHTML(v) {
		this._html = String(v); this.children = [];
		for (const m of this._html.matchAll(/data-(wish-add|wish-remove|wish-suggest)="(\d+)"/g)) {
			const b = new El('button'); b.setAttribute(`data-${m[1]}`, m[2]); this.append(b);
		}
		if (this._html.includes('data-wish-retry')) {
			const b = new El('button'); b.setAttribute('data-wish-retry', ''); this.append(b);
		}
	}
	get innerHTML() { return this._html || ''; }
	get childNodes() { return this.children; }
	append(...kids) { kids.forEach((k) => { k.parentNode = this; k.ownerDocument = this.ownerDocument; this.children.push(k); }); return this; }
	appendChild(k) { return this.append(k), k; }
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
	focus() { if (this.ownerDocument) this.ownerDocument.activeElement = this; this._focused = true; }
	showModal() { this.open = true; }
	close() { this.open = false; }
	getBoundingClientRect() { return { left: 0, top: 0, right: 0, bottom: 0, width: 0, height: 0 }; }
	matches(sel) {
		return sel.split(',').some((raw) => {
			let s = raw.trim();
			if (s.includes(':checked')) {
				if (!this.checked) return false;
				s = s.replace(':checked', '');
			}
			if (s.includes(':not([disabled])')) {
				if (this.disabled) return false;
				s = s.replace(':not([disabled])', '');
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
		else if (['name', 'type', 'value', 'checked', 'hidden'].includes(k)) e[k] = v;
		else e.setAttribute(k, v);
	}
	e.append(...kids); return e;
}
function makeDoc(rootEl) {
	const doc = {
		body: rootEl || new El('body'), _listeners: {}, activeElement: null,
		createElement: (tag) => { const e = new El(tag); e.ownerDocument = doc; return e; },
		createTextNode: (t) => { const e = new El('#text'); e.textContent = t; e.ownerDocument = doc; return e; },
		importNode: (node) => node,
		addEventListener(t, fn) { (this._listeners[t] ??= []).push(fn); },
		removeEventListener() {},
		dispatch(t, target, ev = {}) {
			const e = { target, preventDefault: vi.fn(), ...ev };
			(this._listeners[t] || []).forEach((fn) => fn(e));
			return e;
		},
		querySelector: (sel) => doc.body.querySelector(sel),
		querySelectorAll: (sel) => doc.body.querySelectorAll(sel),
		getElementById: (id) => doc.body.querySelector(`[id="${id}"]`),
	};
	const walk = (n) => { n.ownerDocument = doc; n.children.forEach(walk); };
	walk(doc.body);
	doc.activeElement = doc.body;
	return doc;
}
afterEach(() => { vi.unstubAllGlobals(); vi.restoreAllMocks(); });

/* ---------- Item 4: Store races ---------- */
describe('item 4: store races', () => {
	const memStorage = () => {
		const m = new Map();
		return {
			getItem: (k) => m.get(k) ?? null,
			setItem: (k, v) => m.set(k, String(v)),
			removeItem: (k) => m.delete(k),
		};
	};
	it('double-clear both-error: one request, UI and server agree', async () => {
		let clearCalls = 0; const d = deferred();
		const store = createStore({
			restBase: '/r', storage: memStorage(), toast: { show: vi.fn() },
			fetch: async (u) => {
				if (String(u).endsWith('/state')) {
					return jsonRes({ wishlist_ids: [], compare_ids: [1, 2], cart: { items: [], count: 0 } });
				}
				clearCalls += 1; return d.promise;
			},
		});
		await store.load();
		const c1 = store.clearCompare().catch((e) => e);
		const c2 = store.clearCompare().catch((e) => e);
		d.resolve(jsonRes({ code: 'x', message_fa: 'خطا' }, false, 500));
		await Promise.all([c1, c2]);
		expect(clearCalls).toBe(1);
		expect(store.state.compare.ids).toEqual([1, 2]);
	});
	it('load() during toggle never wipes the committed success', async () => {
		const dt = deferred(); const dl = deferred(); let stateCalls = 0;
		const store = createStore({
			restBase: '/r', storage: memStorage(), toast: { show: vi.fn() },
			fetch: async (u) => {
				if (String(u).includes('/toggle')) return dt.promise;
				stateCalls += 1;
				return stateCalls === 1
					? jsonRes({ wishlist_ids: [], compare_ids: [], cart: { items: [], count: 0 } })
					: dl.promise;
			},
		});
		await store.load();
		const tog = store.toggleCompare(7);
		const ld = store.load();
		dt.resolve(jsonRes({ ids: [7] }));
		await tog;
		dl.resolve(jsonRes({ wishlist_ids: [], compare_ids: [], cart: { items: [], count: 0 } }));
		await ld;
		expect(store.state.compare.ids).toEqual([7]);
	});
	it('refreshState waits for pending mutation, then reads fresh', async () => {
		const dt = deferred(); let stateCalls = 0;
		const store = createStore({
			restBase: '/r', storage: memStorage(), toast: { show: vi.fn() },
			fetch: async (u) => {
				if (String(u).includes('/toggle')) return dt.promise;
				stateCalls += 1;
				return jsonRes({
					wishlist_ids: stateCalls > 1 ? [9] : [],
					compare_ids: [], cart: { items: [], count: 0 },
				});
			},
		});
		await store.load();
		const tog = store.toggleWishlist(9);
		const rf = store.refreshState();
		await flush();
		expect(stateCalls).toBe(1); // no stale read while pending
		dt.resolve(jsonRes({ ids: [9] }));
		await tog;
		expect((await rf).wishlist.ids).toEqual([9]);
		expect(stateCalls).toBe(2);
	});
	it('offline is heard; guest badge accessible name updates', async () => {
		const toast = { show: vi.fn() };
		const store = createStore({
			restBase: '/r', storage: memStorage(), toast,
			fetch: async () => jsonRes({
				wishlist_ids: [3, 4], compare_ids: [], cart: { items: [], count: 0 },
			}),
		});
		const badge = el('i', { 'data-jaam-badge': 'wishlist', 'aria-hidden': 'true', hidden: true });
		const link = el('a', { 'aria-label': 'علاقه‌مندی‌ها' }, [badge]);
		const doc = makeDoc(el('div', {}, [link]));
		bindStoreDom(store, doc);
		await store.load();
		expect(badge.hidden).toBe(false);
		expect(link.getAttribute('aria-label')).toBe('علاقه‌مندی‌ها، ۲ کالا');
		store.notifyOffline();
		expect(toast.show).toHaveBeenCalledWith(
			expect.stringContaining('اتصال اینترنت قطع است'),
			expect.objectContaining({ type: 'error' }));
		expect(js('store.js')).toContain("addEventListener?.('offline'");
	});
	it('main: one Store instance, held first intent, no second bind', () => {
		const main = js('main.js');
		expect(main).toContain('heldIntents');
		expect(main).toContain("window.addEventListener('online'");
		expect(main.match(/bindStoreDom\(store, document\)/g)).toHaveLength(1);
		expect(main).toContain('ensureLoaded');
	});
});

/* ---------- Item 1/7: picker ---------- */
describe('item 1/7: picker single init + rail', () => {
	it('second init returns same handle; rail refresh rebinds fresh node', async () => {
		const dialog = el('dialog', { 'data-compare-picker': '', 'data-rest-base': '/r' }, [
			el('input', { 'data-picker-search': '' }),
			el('select', { 'data-picker-category': '' }),
			el('div', { 'data-picker-items': '' }),
			el('div', { 'data-picker-state': '', hidden: true }),
			el('span', { 'data-picker-page': '' }),
			el('button', { 'data-picker-prev': '' }),
			el('button', { 'data-picker-next': '' }),
		]);
		const rail = el('div', { 'data-compare-suggestions': '' });
		const rootEl = el('div', {}, [dialog, rail]);
		const doc = makeDoc(rootEl);
		const store = {
			getState: () => ({ compare: { ids: [] } }),
			toggleCompare: vi.fn(async (id) => ({ active: true, ids: [id] })),
		};
		const fetchFn = vi.fn(async () => ({
			ok: true, status: 200,
			json: async () => ({ data: { items: [{ id: 5, title: 'گوشی', in_stock: true, price: { price_toman: 1000 } }], meta: {} } }),
		}));
		const opts = { document: doc, store, fetch: fetchFn };
		const first = initComparePicker(dialog, opts);
		const second = initComparePicker(dialog, opts);
		expect(second).toBe(first);
		expect(doc._listeners.click).toHaveLength(1);
		await flush();
		expect(rail.querySelector('[data-suggestion-item="5"]')).not.toBeNull();
		// Board rebuild back to 0 replaces the rail node.
		const freshRail = el('div', { 'data-compare-suggestions': '' });
		rail.remove();
		rootEl.append(freshRail);
		freshRail.ownerDocument = doc;
		await first.refreshSuggestions();
		const btn = freshRail.querySelector('[data-suggestion-item="5"]');
		expect(btn).not.toBeNull();
		btn.dispatch('click');
		await flush();
		expect(store.toggleCompare).toHaveBeenCalledTimes(1);
		expect(js('compare-picker.js')).not.toContain('initComparePicker(document.querySelector');
		expect(js('compare.js')).toContain('refreshSuggestions');
	});
});

/* ---------- Item 5/7: tray ---------- */
describe('item 5/7: tray label + aria-disabled', () => {
	it('fresh id is not mislabeled deleted; remove keeps focus pattern', async () => {
		const list = el('div', { 'data-tray-products': '' });
		const trayEl = el('section', { 'data-compare-tray': '', 'data-rest-base': '/r' }, [
			el('strong', { 'data-tray-counter': '' }), list,
			el('button', { 'data-tray-clear': '' }),
			el('button', { 'data-tray-toggle': '' }),
		]);
		const doc = makeDoc(el('div', {}, [trayEl]));
		let ids = [1]; const subs = [];
		const store = {
			getState: () => ({ compare: { ids: [...ids] } }),
			subscribe: (fn) => { subs.push(fn); return () => {}; },
			toggleCompare: vi.fn(async () => { ids = []; subs.forEach((f) => f({ compare: { ids } })); }),
			clearCompare: vi.fn(async () => { ids = []; }),
		};
		let fetchCalls = 0; const secondFetch = deferred();
		const fetchFn = vi.fn(() => {
			fetchCalls += 1;
			if (fetchCalls > 1) return secondFetch.promise;
			return Promise.resolve({
				ok: true, json: async () => ({ data: { items: [{ id: 1, title: 'اول' }] } }),
			});
		});
		const tray = initCompareTray(trayEl, {
			document: doc, store, fetch: fetchFn,
			sessionStorage: { getItem: () => null, setItem: () => {} },
		});
		await flush();
		expect(list.textContent).toContain('اول');
		ids = [1, 2];
		const rendering = tray.render([1, 2]);
		// Before the catalog answers for id 2: «محصول ۲», not deleted.
		expect(list.textContent).toContain('محصول ۲');
		expect(list.textContent).not.toContain('محصول حذف‌شده');
		secondFetch.resolve({
			ok: true, json: async () => ({ data: { items: [{ id: 1, title: 'اول' }] } }),
		});
		await rendering;
		const removeBtn2 = list.querySelector('[data-tray-remove="1"]');
		removeBtn2.focus();
		removeBtn2.dispatch('click');
		expect(removeBtn2.disabled).toBe(false);
		expect(removeBtn2.getAttribute('aria-disabled')).toBe('true');
		await flush();
		const nav = read(`${theme}/assets/css/navigation.css`);
		expect(nav).not.toMatch(/\.tray-products span \{\s*display: none/);
	});
});

/* ---------- Item 7: toast queue ---------- */
describe('item 7: toast queue + focus', () => {
	it('success under error shows after close; focused action not hidden', async () => {
		const rootEl = el('div');
		const doc = makeDoc(rootEl);
		const win = { addEventListener: () => {} };
		const toast = createToast({
			document: doc, window: win,
			timings: { successMs: 1000, errorMinMs: 2000, extensionMs: 500 },
			requestAnimationFrame: (cb) => cb(),
		});
		toast.show('خطا', { type: 'error', action: { label: 'تلاش', onClick: () => {} } });
		expect(toast.show('موفق', { type: 'status' })).toBe(false);
		toast.close();
		await flush();
		expect(toast.element.textContent).toContain('موفق');
		// Focused action replaced by a no-action toast.
		toast.show('خطای دوم', { type: 'error', action: { label: 'تلاش', onClick: () => {} } });
		const action = toast.element.querySelector('.toast-action');
		action.focus();
		toast.show('خطای سوم', { type: 'error' });
		expect(action.hidden).toBe(true);
		expect(doc.activeElement).not.toBe(action);
		expect(doc.activeElement.className).toContain('toast-close');
	});
});

/* ---------- Items 2/3/5/6: orders ---------- */
describe('items 2/3/5/6: orders', () => {
	async function bootOrders(rootEl, store) {
		const doc = makeDoc(rootEl);
		vi.stubGlobal('document', doc);
		vi.stubGlobal('window', {
			jaamStore: store, crypto: { randomUUID: () => 'uuid-1' },
			AbortController: globalThis.AbortController,
		});
		vi.stubGlobal('navigator', { onLine: true });
		vi.resetModules();
		await import('../../wp-content/themes/jaamstore/assets/js/orders.js');
		await flush();
		return doc;
	}
	it('quote: clearing city mid-quote restores submit; shipping_method error lands', async () => {
		const fields = {};
		const mk = (name, value = '') => { const i = el('input', { name, value }); fields[name] = i; return i; };
		const shipping = el('fieldset', { id: 'jaam-shipping-methods' }, [
			el('p', { 'data-shipping-state': '' }),
		]);
		const form = el('form', { id: 'jaam-order-form' }, [
			mk('name', 'رضا'), mk('mobile', '0912'), mk('province', 'اصفهان'),
			mk('city', 'اصفهان'), mk('postcode', '123'), mk('address', 'x'),
			mk('note'), mk('email'), mk('coupon'), mk('honeypot'), mk('form_token', 't'),
			el('input', { name: 'terms_accepted', type: 'checkbox', checked: true }),
			shipping,
			el('p', { 'data-error': 'form', role: 'alert' }),
		]);
		fields.terms_accepted = form.querySelector('[name="terms_accepted"]');
		// RadioNodeList stand-in: no setAttribute/focus.
		fields.shipping_method = { value: '' };
		form.elements = { namedItem: (n) => fields[n] || null };
		const submit = el('button', { id: 'jaam-order-submit' });
		const success = el('div', { id: 'jaam-order-success', hidden: true });
		const rootEl = el('div', {}, [form, submit, success]);
		const quoteD = deferred();
		let quoteCalls = 0;
		const store = {
			api: vi.fn((path) => {
				if (path === '/shipping/quote') {
					quoteCalls += 1;
					if (quoteCalls === 1) return quoteD.promise;
					return Promise.resolve({
						methods: [{ id: 'post', label: 'پست', cost_toman: 5000 }],
						selected_method_id: 'post',
					});
				}
				const err = new Error('validation');
				err.messageFa = 'خطای فرم';
				err.fields = { shipping_method: 'روش ارسال را انتخاب کنید' };
				return Promise.reject(err);
			}),
			load: vi.fn(async () => ({ wishlist: { ids: [] } })),
			refreshState: vi.fn(async () => ({ wishlist: { ids: [] } })),
			getState: () => ({ wishlist: { ids: [] } }),
		};
		const doc = await bootOrders(rootEl, store);
		fields.province.dispatch('change');
		expect(submit.getAttribute('aria-disabled')).toBe('true');
		expect(submit.disabled).toBe(false);
		// Clear city mid-quote: submit must come back.
		fields.city.value = '';
		fields.city.dispatch('change');
		expect(submit.getAttribute('aria-disabled')).toBeNull();
		quoteD.resolve({ methods: [{ id: 'old', label: 'قدیمی', cost_toman: 1 }] });
		await flush();
		expect(submit.getAttribute('aria-disabled')).toBeNull();
		expect(shipping.textContent).not.toContain('قدیمی');
		// Fresh quote, then submit with shipping_method field error.
		fields.city.value = 'اصفهان';
		fields.city.dispatch('change');
		await flush();
		expect(shipping.textContent).toContain('پست');
		form.dispatch('submit');
		await flush();
		const shipError = form.querySelector('[data-error="shipping_method"]');
		expect(shipError.textContent).toBe('روش ارسال را انتخاب کنید');
		const radio = form.querySelector('input[name="shipping_method"]');
		expect(radio.getAttribute('aria-invalid')).toBe('true');
		expect(doc.activeElement).toBe(radio);
		expect(submit.getAttribute('aria-disabled')).toBeNull();
	});
	it('wishlist: concurrent delete error re-renders; suggestion rail shows when empty', async () => {
		const grid = el('div', { 'data-wishlist-grid': '' });
		const railGrid = el('div', { 'data-wishlist-suggestion-grid': '' });
		const rail = el('section', { 'data-wishlist-suggestions': '', hidden: true }, [railGrid]);
		const wishlist = el('div', { id: 'jaam-wishlist' }, [
			grid, el('p', { 'data-wishlist-empty': '', hidden: true }),
			el('p', { 'data-wishlist-error': '' }), rail,
		]);
		const counter = el('span', { 'data-wishlist-count': '' });
		const rootEl = el('div', {}, [wishlist, counter]);
		let ids = [5, 6];
		const d5 = deferred(); const d6 = deferred();
		const store = {
			load: vi.fn(async () => ({ wishlist: { ids: [...ids] } })),
			refreshState: vi.fn(async () => ({ wishlist: { ids: [...ids] } })),
			getState: () => ({ wishlist: { ids: [...ids] } }),
			api: vi.fn(async (path) => {
				if (String(path).includes('in_stock=1')) {
					// Server contract: per_page only 24|60 (QueryParams).
					expect(String(path)).toContain('per_page=24');
					return { items: [{ id: 9, title: 'پیشنهادی', url: '/p/9', price: { price_toman: 100 } }] };
				}
				return {
					items: [5, 6].map((id) => ({
						id, title: `محصول ${id}`, url: `/p/${id}`, type: 'simple',
						purchasable: true, price: { is_inquiry: false, price_toman: 100 },
					})),
				};
			}),
			toggleWishlist: vi.fn((id) => (id === 5 ? d5.promise : d6.promise)),
			addToCart: vi.fn(async () => ({})),
		};
		await bootOrders(rootEl, store);
		expect(counter.textContent).toBe('۲');
		grid.querySelector('[data-wish-remove="5"]').dispatch('click');
		grid.querySelector('[data-wish-remove="6"]').dispatch('click');
		// 5 succeeds first and re-renders without 6's pending row state;
		// then 6 fails and must reappear in grid + counter.
		ids = [6];
		d5.resolve({ ids: [6] });
		await flush();
		ids = [6]; // rollback truth
		d6.reject(Object.assign(new Error('x'), { messageFa: 'خطا' }));
		await flush();
		expect(counter.textContent).toBe('۱');
		expect(grid.querySelector('[data-wish-remove="6"]')).not.toBeNull();
		// Empty wishlist -> suggestion rail.
		ids = [];
		store.toggleWishlist.mockImplementation(async () => ({ ids: [] }));
		grid.querySelector('[data-wish-remove="6"]').dispatch('click');
		await flush();
		expect(rail.hidden).toBe(false);
		expect(railGrid.querySelector('[data-wish-suggest="9"]')).not.toBeNull();
	});
	it('fix3: wishlist rail re-addable after add then delete to empty', async () => {
		const grid = el('div', { 'data-wishlist-grid': '' });
		const railGrid = el('div', { 'data-wishlist-suggestion-grid': '' });
		const rail = el('section', { 'data-wishlist-suggestions': '', hidden: true }, [railGrid]);
		const wishlist = el('div', { id: 'jaam-wishlist' }, [
			grid, el('p', { 'data-wishlist-empty': '', hidden: true }),
			el('p', { 'data-wishlist-error': '' }), rail,
		]);
		const counter = el('span', { 'data-wishlist-count': '' });
		const rootEl = el('div', {}, [wishlist, counter]);
		let ids = [];
		const card9 = { id: 9, title: 'پیشنهادی', url: '/p/9', type: 'simple',
			purchasable: true, price: { is_inquiry: false, price_toman: 100 } };
		const store = {
			load: vi.fn(async () => ({ wishlist: { ids: [...ids] } })),
			refreshState: vi.fn(async () => ({ wishlist: { ids: [...ids] } })),
			getState: () => ({ wishlist: { ids: [...ids] } }),
			api: vi.fn(async (path) => (String(path).includes('in_stock=1')
				? { items: [card9] } : { items: [card9] })),
			toggleWishlist: vi.fn(async (id) => {
				ids = ids.includes(id) ? ids.filter((x) => x !== id) : [...ids, id];
				return { ids: [...ids] };
			}),
			addToCart: vi.fn(async () => ({})),
		};
		await bootOrders(rootEl, store);
		const suggest = railGrid.querySelector('[data-wish-suggest="9"]');
		expect(suggest).not.toBeNull();
		suggest.dispatch('click');
		await flush();
		expect(ids).toEqual([9]);
		expect(rail.hidden).toBe(true);
		grid.querySelector('[data-wish-remove="9"]').dispatch('click');
		await flush();
		expect(ids).toEqual([]);
		expect(rail.hidden).toBe(false);
		// Rail button must be live again, not stuck "added".
		expect(suggest.getAttribute('aria-pressed')).toBe('false');
		expect(suggest.getAttribute('aria-disabled')).toBeNull();
		expect(suggest.textContent).toBe('افزودن به علاقه‌مندی‌ها');
		suggest.dispatch('click');
		await flush();
		expect(ids).toEqual([9]);
		expect(store.toggleWishlist).toHaveBeenCalledTimes(3);
	});
	it('cart pending uses aria-disabled; transfer uses refreshState', () => {
		const orders = js('orders.js');
		expect(orders).not.toMatch(/\.disabled\s*=/);
		expect(orders).toContain('store.refreshState()');
		expect(read(`${theme}/page-templates/template-wishlist.php`))
			.toContain('data-wishlist-suggestions');
	});
});

/* ---------- Fix round 3 items 1/3 ---------- */
describe('fix3: tray focus/busy + shared board pre-load remove', () => {
	it('tray: busy disables all removes; removing last moves focus out', async () => {
		const list = el('div', { 'data-tray-products': '' });
		const trayEl = el('section', { 'data-compare-tray': '', 'data-rest-base': '/r' }, [
			el('strong', { 'data-tray-counter': '' }), list,
			el('button', { 'data-tray-clear': '' }),
			el('button', { 'data-tray-toggle': '' }),
		]);
		const trigger = el('button', { 'data-jaam-compare': '' });
		const doc = makeDoc(el('div', {}, [trigger, trayEl]));
		let ids = [1, 2]; const subs = [];
		const pending = [];
		const store = {
			getState: () => ({ compare: { ids: [...ids] } }),
			subscribe: (fn) => { subs.push(fn); return () => {}; },
			toggleCompare: vi.fn((id) => {
				const d = deferred(); pending.push({ id, d }); return d.promise;
			}),
			clearCompare: vi.fn(async () => { ids = []; }),
		};
		initCompareTray(trayEl, {
			document: doc, store,
			fetch: vi.fn(async () => ({ ok: true, json: async () => ({ data: { items: [] } }) })),
			sessionStorage: { getItem: () => null, setItem: () => {} },
		});
		await flush();
		const remove1 = list.querySelector('[data-tray-remove="1"]');
		remove1.focus();
		remove1.dispatch('click');
		// Second remove + clear are visibly aria-disabled while busy.
		expect(list.querySelector('[data-tray-remove="2"]')
			.getAttribute('aria-disabled')).toBe('true');
		expect(trayEl.querySelector('[data-tray-clear]')
			.getAttribute('aria-disabled')).toBe('true');
		list.querySelector('[data-tray-remove="2"]').dispatch('click');
		expect(store.toggleCompare).toHaveBeenCalledTimes(1);
		ids = [2]; subs.forEach((f) => f({ compare: { ids } }));
		pending[0].d.resolve({ ids });
		await flush();
		const remove2 = list.querySelector('[data-tray-remove="2"]');
		expect(remove2.getAttribute('aria-disabled')).toBeNull();
		remove2.focus();
		remove2.dispatch('click');
		ids = []; subs.forEach((f) => f({ compare: { ids } }));
		pending[1].d.resolve({ ids });
		await flush();
		expect(trayEl.hidden).toBe(true);
		expect(doc.activeElement).toBe(trigger);
	});
	it('?ids=: remove before initial Store load keeps rest of board', async () => {
		const mkDynamic = (boardIds) => el('div', { 'data-compare-dynamic': '' }, [
			el('div', { 'data-board-ids': boardIds }),
			...boardIds.split(',').filter(Boolean).map((id) =>
				el('button', { 'data-compare-remove': id })),
		]);
		const page = el('main', { 'data-compare-page': '', 'data-compare-url': 'http://x/compare/?ids=5,9' },
			[mkDynamic('5,9')]);
		const doc = makeDoc(page);
		const subs = [];
		const store = {
			getState: () => ({ compare: { ids: [] }, loaded: false }),
			subscribe: (fn) => { subs.push(fn); return () => {}; },
			toggleCompare: vi.fn(async () => ({ ids: [] })),
			addToCart: vi.fn(async () => ({})),
		};
		const urls = [];
		const fetchFn = vi.fn(async (url) => {
			urls.push(String(url));
			return { ok: true, text: async () => String(url) };
		});
		class P {
			parseFromString(html) {
				const ids = new URL(html).searchParams.get('ids') || '';
				return { querySelector: () => mkDynamic(ids) };
			}
		}
		vi.stubGlobal('window', { addEventListener: vi.fn() });
		vi.stubGlobal('location', { href: 'http://x/compare/?ids=5,9' });
		vi.stubGlobal('history', { replaceState: vi.fn() });
		vi.stubGlobal('navigator', { onLine: true });
		initComparePage(page, { document: doc, store, toast: { show: vi.fn() }, fetch: fetchFn, DOMParser: P });
		await flush();
		// Visitor removes shared 9 before Store initial load lands.
		page.querySelector('[data-compare-remove="9"]').dispatch('click');
		await flush();
		expect(urls).toHaveLength(1);
		expect(urls[0]).toContain('ids=5');
		expect(page.querySelector('[data-board-ids]').dataset.boardIds).toBe('5');
		// Initial load: visitor list empty — rest of shared board stays.
		subs.forEach((f) => f({ compare: { ids: [] }, loaded: true }));
		await flush();
		expect(urls).toHaveLength(1);
		expect(page.querySelector('[data-board-ids]').dataset.boardIds).toBe('5');
		// Later real Store change still syncs normally.
		subs.forEach((f) => f({ compare: { ids: [7] }, loaded: true }));
		await flush();
		expect(urls).toHaveLength(2);
		expect(urls[1]).toContain('ids=7');
	});
});

/* ---------- Item 7 misc guards ---------- */
describe('item 7: compare/template guards', () => {
	it('shared ?ids= deterministic; details has no rowgroup role', () => {
		const compare = js('compare.js');
		expect(compare).toContain('sharedIds');
		expect(compare).toContain('baseline');
		const tpl = read(`${theme}/page-templates/template-compare.php`);
		expect(tpl).not.toContain('role="rowgroup"');
		expect(js('compare-picker.js')).toContain('syncCategorySelect');
		expect(js('compare-picker.js')).toContain('data-picker-retry');
	});
});

/* ---------- Item 8/10: budget ---------- */
describe('item 8/10: JS budget honesty', () => {
	const sizeCache = new Map();
	const size = (rel) => {
		if (!sizeCache.has(rel)) {
			sizeCache.set(rel, gzipSync(Buffer.from(
				minifyJsChecked(read(`${theme}/${rel}`), rel)),
			{ level: 9 }).length);
		}
		return sizeCache.get(rel);
	};
	// Chunk graph, not size(file) (fix round 3 item 5): static
	// imports always; dynamic import() only when walking a
	// lazy/auto chunk itself (its sub-chunks are session cost),
	// never from a first-load entry (that is the lazy boundary).
	// Every quote style (fix4 #6): double/backtick imports
	// must not escape the budget graph or the cycle guard.
	const importRes = (dynamic = false) => {
		const res = [/(?:^|\n)\s*(?:import|export)\s+(?:[^'";]*?\sfrom\s*)?['"`](\.[^'"`]+)['"`]/g];
		if (dynamic) res.push(/\bimport\(\s*['"`](\.[^'"`]+)['"`]/g);
		return res;
	};
	const graph = (entry, dynamic = false) => {
		const seen = new Set(); const queue = [entry];
		while (queue.length) {
			const file = queue.pop();
			if (seen.has(file)) continue;
			seen.add(file);
			const src = read(`${theme}/${file}`).replace(/\/\*[\s\S]*?\*\//g, '');
			for (const re of importRes(dynamic)) {
				for (const m of src.matchAll(re)) {
					queue.push(posix.normalize(posix.join(posix.dirname(file), m[1].split('?')[0])));
				}
			}
		}
		return [...seen];
	};
	const lazyBudgets = {
		'header-search': 4600, megamenu: 1900, 'archive-render': 4100,
		'compare-tray': 1900, 'compare-picker': 3000, 'ui/modal': 2400,
	};
	const sum = (files) => [...new Set(files)].reduce((a, f) => a + size(f), 0);
	// First load = static graph + auto Store (state routes)
	// + auto tray (tray routes). Session = first load + all
	// intent-lazy chunks; ceilings are the fixed ADR-033
	// numbers recorded in README §7 (not a formula).
	const routes = {
		home: { cap: 20480, entries: ['main', 'hero-slider', 'product-card', 'sliders'], state: true, tray: true, lazy: ['header-search', 'megamenu', 'ui/modal'], ceiling: 28980 },
		archive: { cap: 22528, entries: ['main', 'archive-filters', 'product-card'], state: true, tray: true, lazy: ['header-search', 'megamenu', 'ui/modal', 'archive-render'], ceiling: 34816 },
		single: { cap: 22528, entries: ['main', 'variation-picker', 'gallery', 'sticky-buy', 'reviews', 'product-card'], state: true, tray: false, lazy: ['header-search', 'megamenu', 'ui/modal'], ceiling: 30464 },
		daily: { cap: 22528, entries: ['main', 'daily-price'], state: true, tray: true, lazy: ['header-search', 'megamenu', 'ui/modal'], ceiling: 30928 },
		compare: { cap: 20480, entries: ['main', 'compare'], state: true, tray: false, lazy: ['header-search', 'megamenu', 'ui/modal', 'compare-picker'], ceiling: 29680 },
		orders: { cap: 20480, entries: ['main', 'orders'], state: true, tray: false, lazy: ['header-search', 'megamenu', 'ui/modal'], ceiling: 26980 },
		wishlist: { cap: 20480, entries: ['main', 'orders'], state: true, tray: true, lazy: ['header-search', 'megamenu', 'ui/modal'], ceiling: 28880 },
		content: { cap: 17408, entries: ['main'], state: false, tray: false, lazy: ['header-search', 'megamenu', 'ui/modal'], ceiling: 23908 },
	};
	it('desktop archive/single under unchanged cap with safe margin', () => {
		const enqueue = read(`${theme}/inc/Setup/Enqueue.php`);
		expect(enqueue).toContain("'home' => 20480, 'shop' => 22528");
		expect(enqueue).toContain('TRAY_CHUNK');
		expect(read(`${theme}/inc/Setup/ClientConfig.php`)).toContain('isTrayRoute($route, $context)');
		for (const [route, cfg] of Object.entries(routes)) {
			const firstFiles = new Set([
				...cfg.entries.flatMap((e) => graph(`assets/js/${e}.js`)),
				...(cfg.state ? graph('assets/js/store.js', true) : []),
				...(cfg.tray ? graph('assets/js/compare-tray.js', true) : []),
			]);
			const first = sum([...firstFiles]);
			expect(first, `${route} first-load`).toBeLessThanOrEqual(cfg.cap);
			if (['archive', 'single', 'wishlist'].includes(route)) {
				// Safe margin locked (wishlist 457 at audit r3):
				// no silent entry drop on next growth.
				expect(cfg.cap - first, `${route} margin`).toBeGreaterThanOrEqual(448);
			}
			// Session + per-chunk budget on the deduped lazy
			// graph relative to first load: a future import in
			// any lazy chunk is charged, deps already loaded
			// are not double-counted.
			const sessionFiles = new Set(firstFiles);
			for (const name of cfg.lazy) {
				const chunk = graph(`assets/js/${name}.js`, true);
				const incremental = sum(chunk.filter((f) => !firstFiles.has(f)));
				expect(incremental, `${route}/${name} lazy graph`)
					.toBeLessThanOrEqual(lazyBudgets[name]);
				chunk.forEach((f) => sessionFiles.add(f));
			}
			expect(sum([...sessionFiles]), `${route} session`)
				.toBeLessThanOrEqual(cfg.ceiling);
		}
	});
	it('fix4: budget graph sees double-quote/backtick imports', () => {
		const src = 'import a from "./heavy.js";\n'
			+ "import './side.js';\n"
			+ 'const b = import(`./lazy.js`);\n'
			+ 'const c = import("./dyn.js");';
		const specs = importRes(true)
			.flatMap((re) => [...src.matchAll(re)].map((m) => m[1]));
		expect(specs.sort()).toEqual(
			['./dyn.js', './heavy.js', './lazy.js', './side.js']);
	});
	it('megamenu/modal/search are intent-lazy, never auto', () => {
		const main = js('main.js');
		expect(main).not.toMatch(/^import .*megamenu\.js/m);
		expect(main).not.toMatch(/^import .*ui\/modal\.js/m);
		expect(main).not.toContain('desktopQuery.matches) loadDesktopNav');
		expect(main).toContain("import('./megamenu.js?ver=");
		expect(main).toContain("import('./ui/modal.js?ver=");
		const enqueue = read(`${theme}/inc/Setup/Enqueue.php`);
		const preload = enqueue.slice(enqueue.indexOf('MODULE_PRELOAD'),
			enqueue.indexOf('];', enqueue.indexOf('MODULE_PRELOAD')));
		expect(preload).not.toContain("'assets/js/ui/modal.js'");
		expect(preload).not.toContain("'assets/js/megamenu.js'");
		// Store modulepreload on state routes only (item 10).
expect(enqueue).toContain('ClientConfig::storePreloadPath($route)');
	});
	it('every lazy chunk within its hard budget (graph, not file)', () => {
		const enqueue = read(`${theme}/inc/Setup/Enqueue.php`);
		for (const [name, budget] of Object.entries(lazyBudgets)) {
			expect(enqueue).toContain(`'assets/js/${name}.js' => ${budget}`);
		}
		// Tray is auto-charged, not in a route lazy list: its
		// whole chunk graph must fit its hard budget.
		expect(sum(graph('assets/js/compare-tray.js', true)), 'compare-tray graph')
			.toBeLessThanOrEqual(lazyBudgets['compare-tray']);
		// Mechanism proof: picker graph really carries its deps
		// (a new import would be charged), while main's static
		// graph stops at the dynamic lazy boundary.
		const picker = graph('assets/js/compare-picker.js', true);
		expect(picker).toContain('assets/js/compare-store.js');
		expect(picker).toContain('assets/js/catalog-client.js');
		expect(sum(picker)).toBeGreaterThan(size('assets/js/compare-picker.js'));
		expect(graph('assets/js/main.js')).not.toContain('assets/js/ui/modal.js');
		expect(graph('assets/js/main.js', true)).toContain('assets/js/ui/modal.js');
	});
});

/* ---------- Fix round 4 items 2/3/4 ---------- */
describe('fix4: tray rescue, rail catalog failure, pre-load add', () => {
	it('tray: wishlist h1 target, external empty, no post-Tab steal', async () => {
		const list = el('div', { 'data-tray-products': '' });
		const trayEl = el('section', { 'data-compare-tray': '', 'data-rest-base': '/r' }, [
			el('strong', { 'data-tray-counter': '' }), list,
			el('button', { 'data-tray-clear': '' }),
			el('button', { 'data-tray-toggle': '' }),
		]);
		// Wishlist page shape: h1/#main, NO compare trigger.
		const h1 = el('h1', { text: 'علاقه‌مندی‌ها' });
		const other = el('button', { text: 'دیگر' });
		const doc = makeDoc(el('main', { id: 'main' }, [h1, other, trayEl]));
		let ids = [1]; const subs = []; const pending = [];
		const store = {
			getState: () => ({ compare: { ids: [...ids] } }),
			subscribe: (fn) => { subs.push(fn); return () => {}; },
			toggleCompare: vi.fn((id) => {
				const d = deferred(); pending.push(d); return d.promise;
			}),
			clearCompare: vi.fn(async () => { ids = []; }),
		};
		initCompareTray(trayEl, {
			document: doc, store,
			fetch: vi.fn(async () => ({ ok: true, json: async () => ({ data: { items: [] } }) })),
			sessionStorage: { getItem: () => null, setItem: () => {} },
		});
		await flush();
		// External emptying (auth-loss) while focus inside tray.
		list.querySelector('[data-tray-remove="1"]').focus();
		ids = []; subs.forEach((f) => f({ compare: { ids } }));
		expect(trayEl.hidden).toBe(true);
		expect(doc.activeElement).toBe(h1);
		// Optimistic hide rescues at once; user tabs away during
		// the pending request; settle must not steal focus back.
		ids = [1]; subs.forEach((f) => f({ compare: { ids } }));
		await flush();
		const remove = list.querySelector('[data-tray-remove="1"]');
		remove.focus(); remove.dispatch('click');
		ids = []; subs.forEach((f) => f({ compare: { ids } }));
		expect(doc.activeElement).toBe(h1);
		other.focus();
		pending[0].resolve({ ids });
		await flush();
		expect(doc.activeElement).toBe(other);
	});
	it('rail: getCards failure renders truth, revives button, retry works', async () => {
		const grid = el('div', { 'data-wishlist-grid': '' });
		const railGrid = el('div', { 'data-wishlist-suggestion-grid': '' });
		const rail = el('section', { 'data-wishlist-suggestions': '', hidden: true }, [railGrid]);
		const wishlist = el('div', { id: 'jaam-wishlist' }, [
			grid, el('p', { 'data-wishlist-empty': '', hidden: true }),
			el('p', { 'data-wishlist-error': '' }), rail,
		]);
		const counter = el('span', { 'data-wishlist-count': '' });
		const rootEl = el('div', {}, [wishlist, counter]);
		let ids = []; let catalogFails = true;
		const card9 = { id: 9, title: 'پیشنهادی', url: '/p/9', type: 'simple',
			purchasable: true, price: { is_inquiry: false, price_toman: 100 } };
		const store = {
			load: vi.fn(async () => ({ wishlist: { ids: [...ids] } })),
			refreshState: vi.fn(async () => ({ wishlist: { ids: [...ids] } })),
			getState: () => ({ wishlist: { ids: [...ids] } }),
			api: vi.fn(async (path) => {
				if (String(path).includes('in_stock=1')) return { items: [card9] };
				if (catalogFails) throw Object.assign(new Error('x'), { messageFa: 'کاتالوگ نیامد' });
				return { items: [card9] };
			}),
			toggleWishlist: vi.fn(async (id) => { ids = [id]; return { ids: [...ids] }; }),
			addToCart: vi.fn(async () => ({})),
		};
		const doc = makeDoc(rootEl);
		vi.stubGlobal('document', doc);
		vi.stubGlobal('window', { jaamStore: store, crypto: { randomUUID: () => 'u' } });
		vi.stubGlobal('navigator', { onLine: true });
		vi.resetModules();
		await import('../../wp-content/themes/jaamstore/assets/js/orders.js');
		await flush();
		const suggest = railGrid.querySelector('[data-wish-suggest="9"]');
		suggest.focus(); suggest.dispatch('click');
		await flush();
		// Toggle succeeded, catalog failed: counter/grid truth,
		// button not dead, retry offered and focused.
		expect(counter.textContent).toBe('۱');
		expect(grid.querySelector('[data-wish-remove="9"]')).not.toBeNull();
		expect(suggest.getAttribute('aria-disabled')).toBeNull();
		const retry = wishlist.querySelector('[data-wish-retry]');
		expect(retry).not.toBeNull();
		expect(doc.activeElement).toBe(retry);
		catalogFails = false;
		retry.dispatch('click');
		await flush();
		expect(counter.textContent).toBe('۱');
		expect(grid.children[0].innerHTML).toContain('پیشنهادی');
	});
	it('?ids=: add before initial Store load lands on board', async () => {
		const mkDynamic = (boardIds) => el('div', { 'data-compare-dynamic': '' }, [
			el('div', { 'data-board-ids': boardIds }),
			...boardIds.split(',').filter(Boolean).map((id) =>
				el('button', { 'data-compare-remove': id })),
		]);
		const page = el('main', { 'data-compare-page': '', 'data-compare-url': 'http://x/compare/?ids=5,9' },
			[mkDynamic('5,9')]);
		const doc = makeDoc(page);
		const subs = [];
		const store = {
			getState: () => ({ compare: { ids: [] }, loaded: false }),
			subscribe: (fn) => { subs.push(fn); return () => {}; },
			toggleCompare: vi.fn(async () => ({ ids: [7] })),
			addToCart: vi.fn(async () => ({})),
		};
		const urls = [];
		const fetchFn = vi.fn(async (url) => {
			urls.push(String(url));
			return { ok: true, text: async () => String(url) };
		});
		class P {
			parseFromString(html) {
				const ids = new URL(html).searchParams.get('ids') || '';
				return { querySelector: () => mkDynamic(ids) };
			}
		}
		vi.stubGlobal('window', { addEventListener: vi.fn() });
		vi.stubGlobal('location', { href: 'http://x/compare/?ids=5,9' });
		vi.stubGlobal('history', { replaceState: vi.fn() });
		vi.stubGlobal('navigator', { onLine: true });
		initComparePage(page, { document: doc, store, toast: { show: vi.fn() }, fetch: fetchFn, DOMParser: P });
		await flush();
		// Picker add settles before initial load; then load lands.
		subs.forEach((f) => f({ compare: { ids: [7] }, loaded: false }));
		subs.forEach((f) => f({ compare: { ids: [7] }, loaded: true }));
		await flush();
		expect(urls).toHaveLength(1);
		expect(decodeURIComponent(urls[0])).toContain('ids=5,9,7');
		expect(page.querySelector('[data-board-ids]').dataset.boardIds).toBe('5,9,7');
	});
});
