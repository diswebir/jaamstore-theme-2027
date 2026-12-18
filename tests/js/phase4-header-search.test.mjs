// JS-P4-T04..T09 unit tests (builder A): header live search combobox.
// No jsdom in the pinned lockfile; minimal fake DOM (ui-primitives style).
import { describe, expect, it, vi } from 'vitest';
import {
	buildSearchUrl,
	createHeaderSearch,
	faNumber,
	priceLabel,
	shouldFocusSearch,
} from '../../wp-content/themes/jaamstore/assets/js/header-search.js';

class FakeClassList {
	constructor(el) { this.el = el; }
	add(...n) { n.forEach((x) => this.el._classes.add(x)); }
	remove(...n) { n.forEach((x) => this.el._classes.delete(x)); }
	contains(n) { return this.el._classes.has(n); }
	toggle(n, force) {
		const on = force === undefined ? !this.contains(n) : Boolean(force);
		if (on) this.add(n); else this.remove(n);
		return on;
	}
}

class FakeElement {
	constructor(tag, doc) {
		this.tagName = tag.toUpperCase();
		this.ownerDocument = doc;
		this.children = [];
		this.parentNode = null;
		this.dataset = {};
		this._classes = new Set();
		this.classList = new FakeClassList(this);
		this._attrs = {};
		this._listeners = {};
		this.hidden = false;
		this.disabled = false;
		this.value = '';
		this._text = '';
	}
	get className() { return [...this._classes].join(' '); }
	set className(v) { this._classes = new Set(String(v).split(/\s+/).filter(Boolean)); }
	get id() { return this._attrs.id || ''; }
	set id(v) { this._attrs.id = v; }
	get textContent() {
		return this._text + this.children.map((c) => c.textContent).join('');
	}
	set textContent(v) { this._text = String(v); this.children = []; }
	setAttribute(n, v) { this._attrs[n] = String(v); }
	getAttribute(n) { return n in this._attrs ? this._attrs[n] : null; }
	removeAttribute(n) { delete this._attrs[n]; }
	append(...nodes) {
		for (const node of nodes) {
			if (node.parentNode) {
				node.parentNode.children = node.parentNode.children.filter((c) => c !== node);
			}
			node.parentNode = this;
			this.children.push(node);
		}
	}
	appendChild(node) { this.append(node); return node; }
	replaceChildren(...nodes) {
		this.children = [];
		this._text = '';
		this.append(...nodes);
	}
	remove() {
		if (this.parentNode) {
			this.parentNode.children = this.parentNode.children.filter((c) => c !== this);
			this.parentNode = null;
		}
	}
	contains(node) {
		for (let n = node; n; n = n.parentNode) if (n === this) return true;
		return false;
	}
	addEventListener(type, fn) { (this._listeners[type] ||= []).push(fn); }
	removeEventListener(type, fn) {
		this._listeners[type] = (this._listeners[type] || []).filter((f) => f !== fn);
	}
	dispatch(type, event = {}) {
		const ev = {
			type, target: this, defaultPrevented: false,
			preventDefault() { this.defaultPrevented = true; },
			...event,
		};
		for (let node = this; node; node = node.parentNode) {
			for (const fn of [...(node._listeners[type] || [])]) fn(ev);
		}
		return ev;
	}
	focus() { this.ownerDocument.activeElement = this; }
	scrollIntoView() {}
	querySelectorAll(sel) {
		const out = [];
		const match = (el) => {
			if (sel.startsWith('.')) return el._classes.has(sel.slice(1));
			if (sel.startsWith('[data-')) {
				const key = sel.slice(6, -1).replace(/-([a-z])/g, (_, c) => c.toUpperCase());
				return key in el.dataset;
			}
			return el.tagName === sel.toUpperCase();
		};
		const walk = (el) => {
			for (const c of el.children) { if (match(c)) out.push(c); walk(c); }
		};
		walk(this);
		return out;
	}
	querySelector(sel) { return this.querySelectorAll(sel)[0] || null; }
}

function makeDoc() {
	const doc = {
		activeElement: null,
		_listeners: {},
		createElement(tag) { return new FakeElement(tag, doc); },
		addEventListener(type, fn) { (doc._listeners[type] ||= []).push(fn); },
		removeEventListener(type, fn) {
			doc._listeners[type] = (doc._listeners[type] || []).filter((f) => f !== fn);
		},
		dispatch(type, event = {}) {
			const ev = {
				type, target: doc.body, defaultPrevented: false,
				preventDefault() { this.defaultPrevented = true; },
				...event,
			};
			for (const fn of [...(doc._listeners[type] || [])]) fn(ev);
			return ev;
		},
	};
	doc.body = new FakeElement('body', doc);
	return doc;
}

function makeEls(doc, { capsules = ['آیفون ۱۷', 'مک‌بوک ایر'] } = {}) {
	const form = doc.createElement('form');
	form.dataset.restUrl = 'https://shop.example/wp-json/jaamstore/v1/catalog';
	form.dataset.shopUrl = 'https://shop.example/shop/';
	const input = doc.createElement('input');
	input.id = 'jaam-search-input';
	const kbd = doc.createElement('kbd');
	const clear = doc.createElement('button');
	clear.hidden = true;
	const panel = doc.createElement('div');
	panel.id = 'jaam-search-panel';
	panel.hidden = true;
	const suggestions = doc.createElement('div');
	suggestions.dataset.searchSuggestions = '';
	for (const label of capsules) {
		const a = doc.createElement('a');
		a.className = 'search-capsule';
		a.setAttribute('href', `https://shop.example/shop/?s=${encodeURIComponent(label)}`);
		a.textContent = label;
		suggestions.append(a);
	}
	const all = doc.createElement('a');
	all.className = 'search-all';
	all.dataset.searchAllProducts = '';
	all.setAttribute('href', 'https://shop.example/shop/');
	all.textContent = 'همه محصولات فروشگاه';
	suggestions.append(all);
	const listbox = doc.createElement('ul');
	listbox.id = 'jaam-search-listbox';
	const state = doc.createElement('div');
	state.dataset.searchState = '';
	state.hidden = true;
	panel.append(suggestions, state, listbox);
	const status = doc.createElement('p');
	form.append(input, kbd, clear, panel, status);
	doc.body.append(form);
	return { form, input, kbd, clear, panel, suggestions, listbox, state, status };
}

const okResponse = (data) => ({
	ok: true, status: 200,
	headers: { get: () => null },
	json: async () => ({ data }),
});
const product = (over = {}) => ({
	id: 1, slug: 'iphone', url: 'https://shop.example/product/iphone/',
	title: 'آیفون <script>alert(1)</script>', short_name: 'آیفون ۱۷',
	brand: { key: 'apple', label: 'اپل', source: 'manual', count: 3 },
	price: { price_toman: 90000000, regular_price_toman: 90000000, on_sale: false, is_inquiry: false },
	in_stock: true,
	image: { src: 'https://shop.example/i.webp', srcset: '', alt: '', is_fallback: false },
	...over,
});
const searchData = (over = {}) => ({
	items: [product()],
	suggestions: {
		categories: [{ id: 9, slug: 'phones', url: 'https://shop.example/cat/phones/', name: 'گوشی', count: 5, image_key: null, children: [] }],
		brands: [],
	},
	meta: { total: 7, limit: 5, context: 'search' },
	...over,
});

function setup(fetchImpl, opts = {}) {
	const doc = makeDoc();
	const els = makeEls(doc, opts);
	const navigate = vi.fn();
	const timers = [];
	const search = createHeaderSearch(els, {
		document: doc,
		fetch: fetchImpl,
		navigate,
		debounceMs: 10,
		setTimeout: (fn, ms) => { timers.push({ fn, ms }); return timers.length; },
		clearTimeout: (id) => { if (timers[id - 1]) timers[id - 1].fn = null; },
		now: () => 1000,
	});
	const flushTimers = () => {
		for (const t of timers.splice(0)) if (t.fn) t.fn();
	};
	return { doc, els, navigate, search, flushTimers, timers };
}
const type = (els, value) => { els.input.value = value; els.input.dispatch('input'); };
const key = (els, k, extra = {}) => els.input.dispatch('keydown', { key: k, ...extra });
const settle = async () => { await Promise.resolve(); await Promise.resolve(); };

describe('pure helpers', () => {
	it('buildSearchUrl: context=search, limit=5, q only (no s/per_page/page)', () => {
		const url = buildSearchUrl('https://x/wp-json/jaamstore/v1/catalog', 'آیفون ۱۷');
		expect(url).toContain('context=search');
		expect(url).toContain('limit=5');
		expect(url).toContain(`q=${encodeURIComponent('آیفون ۱۷')}`);
		expect(url).not.toMatch(/[?&](s|per_page|page)=/);
	});
	it('faNumber renders Persian digits', () => {
		expect(faNumber(7)).toBe('۷');
		expect(faNumber(1234)).toBe('۱٬۲۳۴');
	});
	it('priceLabel: inquiry never leaks a number; out of stock label', () => {
		expect(priceLabel(product({
			price: { price_toman: 123, regular_price_toman: 123, on_sale: false, is_inquiry: true },
		}))).toBe('استعلام قیمت');
		expect(priceLabel(product({ in_stock: false }))).toBe('ناموجود');
		expect(priceLabel(product())).toContain('تومان');
	});
	it('shouldFocusSearch guards fields and modifiers', () => {
		expect(shouldFocusSearch({ key: '/', target: { tagName: 'BODY' } })).toBe(true);
		expect(shouldFocusSearch({ key: '/', target: { tagName: 'INPUT' } })).toBe(false);
		expect(shouldFocusSearch({ key: '/', target: { tagName: 'TEXTAREA' } })).toBe(false);
		expect(shouldFocusSearch({ key: '/', target: { tagName: 'SELECT' } })).toBe(false);
		expect(shouldFocusSearch({ key: '/', target: { tagName: 'DIV', isContentEditable: true } })).toBe(false);
		expect(shouldFocusSearch({ key: '/', ctrlKey: true, target: { tagName: 'BODY' } })).toBe(false);
		expect(shouldFocusSearch({ key: 'a', target: { tagName: 'BODY' } })).toBe(false);
	});
});

describe('combobox behaviour', () => {
	it('focus with empty query opens suggestions; capsules are plain links, not options', () => {
		const { els } = setup(vi.fn());
		els.input.dispatch('focus');
		expect(els.panel.hidden).toBe(false);
		expect(els.input.getAttribute('aria-expanded')).toBe('true');
		expect(els.suggestions.hidden).toBe(false);
		expect(els.listbox.children).toHaveLength(0);
		expect(els.suggestions.querySelectorAll('.search-capsule')
			.every((a) => a.getAttribute('role') === null)).toBe(true);
	});

	it('one character sends no request; two chars debounce then fetch', async () => {
		const fetchImpl = vi.fn(async () => okResponse(searchData()));
		const { els, flushTimers } = setup(fetchImpl);
		els.input.dispatch('focus');
		type(els, 'آ');
		flushTimers();
		expect(fetchImpl).not.toHaveBeenCalled();
		type(els, 'آی');
		expect(fetchImpl).not.toHaveBeenCalled();
		flushTimers();
		await settle();
		expect(fetchImpl).toHaveBeenCalledTimes(1);
		expect(fetchImpl.mock.calls[0][0]).toContain('context=search');
	});

	it('renders category + product + all-results options, textContent-safe', async () => {
		const fetchImpl = vi.fn(async () => okResponse(searchData()));
		const { els, flushTimers } = setup(fetchImpl);
		type(els, 'آیفون');
		flushTimers();
		await settle();
		const options = els.listbox.children;
		expect(options).toHaveLength(3); // category, product, all-results
		expect(options.every((o) => o.getAttribute('role') === 'option')).toBe(true);
		expect(els.panel.textContent).toContain('آیفون ۱۷');
		expect(els.panel.textContent).not.toContain('<script>');
		expect(els.panel.textContent).toContain('مشاهده همه نتایج (۷)');
		expect(els.status.textContent).toContain('۷');
	});

	it('keyboard: arrows wrap, Home/End, Enter navigates, Escape layers', async () => {
		const fetchImpl = vi.fn(async () => okResponse(searchData()));
		const { els, flushTimers, navigate } = setup(fetchImpl);
		type(els, 'آیفون');
		flushTimers();
		await settle();
		key(els, 'ArrowDown');
		expect(els.input.getAttribute('aria-activedescendant')).toBe('jaam-search-opt-0');
		key(els, 'ArrowDown');
		key(els, 'ArrowDown');
		key(els, 'ArrowDown'); // wraps to first
		expect(els.input.getAttribute('aria-activedescendant')).toBe('jaam-search-opt-0');
		key(els, 'ArrowUp'); // wraps to last
		expect(els.input.getAttribute('aria-activedescendant')).toBe('jaam-search-opt-2');
		key(els, 'Home');
		expect(els.input.getAttribute('aria-activedescendant')).toBe('jaam-search-opt-0');
		key(els, 'End');
		expect(els.input.getAttribute('aria-activedescendant')).toBe('jaam-search-opt-2');
		expect(els.listbox.children[2].getAttribute('aria-selected')).toBe('true');
		expect(els.listbox.children[0].getAttribute('aria-selected')).toBe('false');
		key(els, 'Enter');
		expect(navigate).toHaveBeenCalledWith(expect.stringContaining('/shop/?s='));
		key(els, 'Escape');
		expect(els.panel.hidden).toBe(true);
		expect(els.input.value).toBe('آیفون');
		expect(els.input.getAttribute('aria-activedescendant')).toBe('');
		key(els, 'Escape');
		expect(els.input.value).toBe('');
	});

	it('stale response never overwrites newer query (abort + sequence)', async () => {
		let resolveFirst;
		const fetchImpl = vi.fn()
			.mockImplementationOnce(() => new Promise((r) => { resolveFirst = r; }))
			.mockImplementationOnce(async () => okResponse(searchData({
				items: [product({ id: 2, short_name: 'گلکسی', title: 'گلکسی' })],
				suggestions: { categories: [], brands: [] },
				meta: { total: 1, limit: 5, context: 'search' },
			})));
		const { els, flushTimers } = setup(fetchImpl);
		type(els, 'آیفون');
		flushTimers();
		type(els, 'گلکسی');
		flushTimers();
		await settle();
		expect(els.panel.textContent).toContain('گلکسی');
		resolveFirst(okResponse(searchData()));
		await settle();
		expect(els.panel.textContent).toContain('گلکسی');
		expect(els.listbox.textContent).not.toContain('آیفون ۱۷');
		// First request was aborted.
		expect(fetchImpl.mock.calls[0][1].signal.aborted).toBe(true);
	});

	it('network error: retry reachable by Tab/ArrowDown, Enter retries, focus returns', async () => {
		const fetchImpl = vi.fn()
			.mockRejectedValueOnce(new Error('offline'))
			.mockImplementationOnce(async () => okResponse(searchData()));
		const { doc, els, flushTimers } = setup(fetchImpl);
		type(els, 'آیفون');
		flushTimers();
		await settle();
		expect(els.panel.textContent).toContain('اتصال برقرار نشد');
		const retry = els.state.querySelector('button');
		expect(retry.disabled).toBe(false);
		key(els, 'ArrowDown');
		expect(doc.activeElement).toBe(retry);
		expect(els.input.getAttribute('aria-activedescendant')).toBe('');
		retry.dispatch('keydown', { key: 'Enter' });
		await settle();
		expect(fetchImpl).toHaveBeenCalledTimes(2);
		expect(doc.activeElement).toBe(els.input);
		expect(els.listbox.children.length).toBeGreaterThan(0);
	});

	it('429: retry disabled until Retry-After, Tab closes and moves naturally', async () => {
		const fetchImpl = vi.fn(async () => ({
			ok: false, status: 429,
			headers: { get: (h) => (h === 'Retry-After' ? '30' : null) },
			json: async () => ({ error: { retry_after: 30 } }),
		}));
		const { doc, els, flushTimers, timers } = setup(fetchImpl);
		type(els, 'آیفون');
		flushTimers();
		await settle();
		expect(els.panel.textContent).toContain('درخواست‌ها زیاد شد');
		const retry = els.state.querySelector('button');
		expect(retry.disabled).toBe(true);
		key(els, 'ArrowDown');
		expect(doc.activeElement).not.toBe(retry);
		const ev = key(els, 'Tab');
		expect(ev.defaultPrevented).toBe(false);
		expect(els.panel.hidden).toBe(true);
		// Retry-After timer re-enables without stealing focus.
		flushTimers();
		expect(retry.disabled).toBe(false);
		expect(timers.length).toBe(0);
	});

	it('empty result: capsules + all-products reachable, Space does not navigate', async () => {
		const fetchImpl = vi.fn(async () => okResponse(searchData({
			items: [], suggestions: { categories: [], brands: [] },
			meta: { total: 0, limit: 5, context: 'search' },
		})));
		const { doc, els, flushTimers, navigate } = setup(fetchImpl);
		type(els, 'ناموجودxyz');
		flushTimers();
		await settle();
		expect(els.panel.textContent).toContain('نتیجه‌ای برای');
		expect(els.status.textContent).toContain('نتیجه‌ای پیدا نشد');
		key(els, 'ArrowDown');
		const capsule = els.suggestions.querySelector('.search-capsule');
		expect(doc.activeElement).toBe(capsule);
		const ev = capsule.dispatch('keydown', { key: ' ' });
		expect(ev.defaultPrevented).toBe(true);
		expect(navigate).not.toHaveBeenCalled();
		capsule.dispatch('keydown', { key: 'Escape' });
		expect(els.panel.hidden).toBe(true);
		expect(doc.activeElement).toBe(els.input);
		expect(els.input.value).toBe('ناموجودxyz');
	});

	it('empty result without capsules: Tab lands on all-products link', async () => {
		const fetchImpl = vi.fn(async () => okResponse(searchData({
			items: [], suggestions: { categories: [], brands: [] },
			meta: { total: 0, limit: 5, context: 'search' },
		})));
		const { doc, els, flushTimers } = setup(fetchImpl, { capsules: [] });
		type(els, 'xyzabc');
		flushTimers();
		await settle();
		const ev = key(els, 'Tab');
		expect(ev.defaultPrevented).toBe(true);
		expect(doc.activeElement).toBe(els.suggestions.querySelector('.search-all'));
	});

	it('clear button + kbd visibility follow query/focus', () => {
		const { els } = setup(vi.fn());
		expect(els.kbd.hidden).toBe(false);
		els.input.focus();
		els.input.dispatch('focus');
		expect(els.kbd.hidden).toBe(true);
		type(els, 'آی');
		expect(els.clear.hidden).toBe(false);
		els.clear.dispatch('click');
		expect(els.input.value).toBe('');
		expect(els.clear.hidden).toBe(true);
		expect(els.suggestions.hidden).toBe(false);
	});

	it('slash shortcut focuses input only outside fields', () => {
		const { doc, els } = setup(vi.fn());
		doc.dispatch('keydown', { key: '/', target: doc.body });
		expect(doc.activeElement).toBe(els.input);
		doc.activeElement = null;
		doc.dispatch('keydown', { key: '/', target: els.input });
		expect(doc.activeElement).toBe(null);
		doc.dispatch('keydown', { key: '/', ctrlKey: true, target: doc.body });
		expect(doc.activeElement).toBe(null);
	});

	it('caps: max 3 categories, max 5 products', async () => {
		const cats = Array.from({ length: 6 }, (_, i) => ({
			id: i, slug: `c${i}`, url: `https://shop.example/cat/${i}/`,
			name: `دسته ${i}`, count: 1, image_key: null, children: [],
		}));
		const items = Array.from({ length: 8 }, (_, i) => product({ id: i + 1 }));
		const fetchImpl = vi.fn(async () => okResponse(searchData({
			items, suggestions: { categories: cats, brands: [] },
		})));
		const { els, flushTimers } = setup(fetchImpl);
		type(els, 'آیفون');
		flushTimers();
		await settle();
		expect(els.listbox.children).toHaveLength(3 + 5 + 1);
	});
});

describe('megamenu coexistence (integration E, 04/02 §3.5)', () => {
	it('opening search dispatches jaam:search-open once; megamenu-open closes it', () => {
		const { doc, els } = setup(async () => okResponse(searchData()));
		const events = [];
		doc.dispatchEvent = (ev) => { events.push(ev.type); return true; };
		els.input.dispatch('focus');
		expect(els.panel.hidden).toBe(false);
		expect(events).toEqual(['jaam:search-open']);
		doc.dispatch('jaam:megamenu-open');
		expect(els.panel.hidden).toBe(true);
		// Reopening announces again (transition, not every sync).
		els.input.dispatch('focus');
		expect(events).toEqual(['jaam:search-open', 'jaam:search-open']);
	});
});
