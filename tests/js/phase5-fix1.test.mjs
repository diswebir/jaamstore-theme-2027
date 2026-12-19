// Phase 5 fix round 1 JS: AJAX card B parity, archive focus,
// dead buttons, daily safeUrl/compare, reviews node adoption.
import { describe, expect, it, vi } from 'vitest';
import { initArchiveFilters, buildRestUrl } from '../../wp-content/themes/jaamstore/assets/js/archive-filters.js';
import { initProductCards } from '../../wp-content/themes/jaamstore/assets/js/product-card.js';
import { initDailyPrice, safeUrl } from '../../wp-content/themes/jaamstore/assets/js/daily-price.js';
import { initReviews } from '../../wp-content/themes/jaamstore/assets/js/reviews.js';
import { computeState } from '../../wp-content/themes/jaamstore/assets/js/variation-picker.js';

const flush = () => new Promise((r) => setTimeout(r, 0));
const camel = (s) => s.replace(/-([a-z])/g, (_, c) => c.toUpperCase());
const kebab = (s) => s.replace(/[A-Z]/g, (c) => `-${c.toLowerCase()}`);

class El {
	constructor(tag = 'div') {
		this.tagName = tag.toUpperCase();
		this.children = []; this.parentNode = null;
		this._attrs = {}; this._listeners = {}; this._classes = new Set();
		this._text = ''; this.hidden = false; this.disabled = false;
		this.checked = false; this.value = ''; this.name = ''; this.type = '';
		this.href = ''; this.src = ''; this.alt = ''; this.open = false;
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
	set innerHTML(v) { this._html = String(v); this.children = []; }
	get innerHTML() { return this._html || ''; }
	append(...kids) { kids.forEach((k) => { k.parentNode = this; this.children.push(k); }); return this; }
	replaceChildren(...kids) { this.children = []; this.append(...kids); }
	setAttribute(k, v) { this._attrs[k] = String(v); }
	getAttribute(k) { return k in this._attrs ? this._attrs[k] : null; }
	hasAttribute(k) { return k in this._attrs; }
	removeAttribute(k) { delete this._attrs[k]; }
	toggleAttribute(k, force) {
		const on = force === undefined ? !(k in this._attrs) : !!force;
		if (on) this._attrs[k] = ''; else delete this._attrs[k];
		return on;
	}
	addEventListener(t, fn) { (this._listeners[t] ??= []).push(fn); }
	removeEventListener(t, fn) { this._listeners[t] = (this._listeners[t] || []).filter((f) => f !== fn); }
	dispatch(t, ev = {}) {
		const e = { target: this, preventDefault: vi.fn(), ...ev };
		for (let n = this; n; n = n.parentNode) {
			(n._listeners[t] || []).slice().forEach((fn) => fn(e));
		}
		return e;
	}
	focus() { this._focused = true; if (this.ownerDocument) this.ownerDocument.activeElement = this; }
	contains(el) { for (let n = el; n; n = n.parentNode) if (n === this) return true; return false; }
	get childNodes() { return this.children; }
	get firstElementChild() { return this.children[0] || null; }
	cloneNode(deep) { const c = new El(this.tagName); c._attrs = {...this._attrs}; c._classes = new Set(this._classes); c._text = this._text; c.ownerDocument = this.ownerDocument; c.href = this.href; if (deep) c.append(...this.children.map((k) => k.cloneNode(true))); return c; }
	remove() { if (this.parentNode) this.parentNode.children = this.parentNode.children.filter((c) => c !== this); }
	get attributes() { return Object.entries(this._attrs).map(([name, value]) => ({ name, value })); }
	scrollIntoView() { this._scrolled = true; }
	showModal() { this.open = true; }
	close() { this.open = false; this.dispatch('close'); }
	matches(sel) {
		return sel.split(',').some((raw) => {
			let s = raw.trim();
			if (s.includes(':checked')) {
				if (!this.checked) return false;
				s = s.replace(':checked', '');
			}
			const tag = s.match(/^[a-zA-Z][\w-]*/);
			if (tag && this.tagName !== tag[0].toUpperCase()) return false;
			for (const m of s.matchAll(/\.([\w-]+)/g)) {
				if (!this._classes.has(m[1])) return false;
			}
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
	closest(sel) {
		for (let n = this; n; n = n.parentNode) if (n.matches(sel)) return n;
		return null;
	}
	querySelectorAll(sel) {
		const parts = sel.trim().split(/\s+/);
		let level = [this];
		for (const part of parts) {
			const out = [];
			const walk = (el) => el.children.forEach((c) => {
				if (c.matches(part)) out.push(c);
				walk(c);
			});
			level.forEach(walk);
			level = out;
		}
		return level;
	}
	querySelector(sel) { return this.querySelectorAll(sel)[0] || null; }
}

function makeDoc() {
	const doc = {
		body: new El('body'), activeElement: null, hidden: false,
		createElement: (tag) => {
			const el = new El(tag);
			el.ownerDocument = doc;
			return el;
		},
		addEventListener: vi.fn(),
		querySelector: () => null,
	};
	return doc;
}
function el(tag, attrs = {}, kids = []) {
	const e = new El(tag);
	for (const [k, v] of Object.entries(attrs)) {
		if (k === 'class') e.className = v;
		else if (k === 'text') e.textContent = v;
		else if (['name', 'type', 'value', 'href', 'src', 'alt', 'checked', 'hidden'].includes(k)) e[k] = v;
		else e.setAttribute(k, v);
	}
	e.append(...kids);
	return e;
}
describe('archive AJAX card B parity + focus', () => {

	function cardTemplate() {
		const money = () => el('span', { class: 'money' },
			[el('b'), el('small', { text: 'تومان' })]);
		const article = el('article',
			{ class: 'product-card', 'data-jaam-product-card': '' }, [
			el('div', { class: 'card-visual' }, [
				el('a', { class: 'product-image', tabindex: '-1', 'aria-hidden': 'true' },
					[el('img'), el('span', { class: 'card-placeholder' })]),
				el('span', { class: 'card-badge' }),
				el('div', { class: 'swatches', role: 'img' }),
				el('div', { class: 'card-actions' }, [
					el('button', { class: 'icon-button favorite-action', 'data-jaam-card-action': 'favorite', 'aria-pressed': 'false' }),
					el('button', { class: 'icon-button compare-action', 'data-jaam-card-action': 'compare', 'aria-pressed': 'false' }),
				]),
			]),
			el('div', { class: 'card-data' }, [
				el('h3', {}, [el('a')]),
				el('p', { class: 'card-subtitle' }),
				el('p', { class: 'card-rating', role: 'img' },
					[el('span', { 'data-rating-value': '' }), el('small')]),
			]),
			el('div', { class: 'product-bottom' }, [
				el('span', { class: 'money money--inquiry', 'data-state-label': '' }),
				el('span', { class: 'card-price' }, [
					el('span', { class: 'card-price-from', text: 'از' }),
					money(),
					el('s', { class: 'card-regular' }, [money()]),
				]),
				el('button', { class: 'add-button', 'data-jaam-card-action': 'cart' }),
				el('a', { class: 'go-detail card-choose', text: 'انتخاب گزینه‌ها' }),
				el('a', { class: 'go-detail', 'data-detail-link': '' }),
			]),
		]);
		return el('template', { 'data-jaam-card-template': '' }, [article]);
	}
	function fixture(payload) {
		const doc = makeDoc();
		const facetBox = el('fieldset', { 'data-facet-group': 'brand' }, [
			el('div', { class: 'filter-options' }),
			el('button', { 'data-show-more': '' }),
			el('input', { 'data-group-search': '' }),
		]);
		const form = el('form', { 'data-filter-form': 'desktop' }, [facetBox]);
		const root = el('div', {
			'data-rest-url': '/wp-json/jaamstore/v1/catalog',
			'data-base-path': '/product-brand/apple/', 'data-category': '',
			'data-extra-attrs': '', 'data-forced': '{"brand":"apple"}',
			'data-cart-url': '/cart/',
		}, [
			cardTemplate(),
			el('div', { 'data-archive-grid': '' }),
			el('main', { 'data-archive-main': '' }),
			el('p', { 'data-archive-total': '' }),
			el('div', { 'data-archive-chips': '' }),
			el('nav', { 'data-archive-pages': '' }),
			el('p', { 'data-archive-empty': '' }),
			el('p', { 'data-archive-status': '' }),
			form,
		]);
		root.ownerDocument = doc;
		const win = {
			location: { href: 'https://example.test/product-brand/apple/', pathname: '/product-brand/apple/', search: '' },
			history: { pushState: vi.fn(), replaceState: vi.fn() },
			navigator: { onLine: true }, addEventListener: vi.fn(),
		};
		const fetchImpl = vi.fn(async () => ({ ok: true, json: async () => payload }));
		const api = initArchiveFilters(root, { document: doc, window: win, fetch: fetchImpl, toast: { show: vi.fn() } });
		return { root, form, facetBox, doc, api, fetchImpl };
	}
	const payload = { data: {
		items: [
			{ id: 1, title: 'آیفون', url: '/p/1/', type: 'simple', in_stock: true, purchasable: true,
				image: { src: '/i.jpg', srcset: '/i.jpg 300w', alt: 'a' },
				brand: { label: 'اپل' }, rating: { avg: 4.5, count: 12 },
				colors: [{ hex: '#111111', label: 'مشکی' }],
				price: { price_toman: 800, regular_price_toman: 1000, on_sale: true, is_inquiry: false },
				badges: [] },
			{ id: 2, title: 'متغیر', url: '/p/2/', type: 'variable', in_stock: true, purchasable: true,
				price: { price_toman: 500, regular_price_toman: 500, on_sale: false, is_inquiry: false } },
			{ id: 3, title: 'گروهی', url: '/p/3/', type: 'grouped', in_stock: true, purchasable: false,
				price: { price_toman: null, is_inquiry: true } },
		],
		facets: [{ key: 'brand', options: Array.from({ length: 15 }, (_, i) => ({
			value: `b${i}`, label: `برند ${i}`, count: i + 1, selected: i === 0 })) }],
		chips: [{ facet_key: 'brand', value: 'apple', label: 'اپل' }],
		meta: { total: 3, total_pages: 2, page: 1 },
	} };
	it('renders full B card and forced brand in REST, chip dropped', async () => {
		const f = fixture(payload);
		await f.api.request(f.api.getState());
		const url = f.fetchImpl.mock.calls[0][0];
		expect(url).toContain('brand=apple');
		const cards = f.root.querySelector('[data-archive-grid]').querySelectorAll('[data-jaam-product-card]');
		expect(cards).toHaveLength(3);
		const [sale, variable, grouped] = cards;
		expect(sale.dataset.cardState).toBe('sale');
		expect(sale.dataset.cartUrl).toBe('/cart/');
		expect(sale.querySelector('[data-jaam-card-action="favorite"]')).not.toBeNull();
		expect(sale.querySelector('[data-jaam-card-action="compare"]')).not.toBeNull();
		expect(sale.querySelector('[data-jaam-card-action="cart"]')).not.toBeNull();
		expect(sale.querySelector('.card-rating')).not.toBeNull();
		expect(sale.querySelector('.swatches')).not.toBeNull();
		expect(sale.querySelector('.card-badge--sale').textContent).toContain('٪');
		expect(sale.querySelector('.card-regular')).not.toBeNull();
		expect(sale.querySelector('.product-image').getAttribute('tabindex')).toBe('-1');
		expect(sale.querySelector('img').loading).toBe('eager');
		expect(variable.querySelector('.card-choose').textContent).toContain('انتخاب گزینه‌ها');
		expect(grouped.dataset.cardState).toBe('inquiry');
		expect(grouped.textContent).toContain('استعلام قیمت');
		expect(grouped.querySelector('[data-jaam-card-action="cart"]')).toBeNull();
		// forced chip is the archive itself: not removable
		expect(f.root.querySelectorAll('[data-chip-key]')).toHaveLength(0);
	});
	it('focus survives re-render; show-more state preserved', async () => {
		const f = fixture(payload);
		await f.api.request(f.api.getState());
		const box = f.facetBox;
		const checkbox = box.querySelectorAll('input[type="checkbox"]')
			.find((i) => i.value === 'b1');
		checkbox.focus();
		expect(f.doc.activeElement).toBe(checkbox);
		await f.api.request(f.api.getState());
		const again = box.querySelectorAll('input[type="checkbox"]')
			.find((i) => i.value === 'b1');
		expect(again).not.toBe(checkbox);
		expect(f.doc.activeElement).toBe(again);
		// expand, re-render, still expanded
		box.querySelector('[data-show-more]').dispatch('click');
		await f.api.request(f.api.getState());
		const labels = box.querySelectorAll('label');
		expect(labels[14].hidden).toBe(false);
		expect(box.querySelector('[data-show-more]').hidden).toBe(true);
	});
	it('forced params are exclusive in buildRestUrl (fix round 2)', () => {
		const url = buildRestUrl('/r', { brand: ['samsung'] }, '', [], { brand: 'apple' });
		expect(url).toContain('brand=apple');
		expect(url).not.toContain('samsung');
	});
});

describe('dead buttons', () => {
	it('single compare/favorite wired; no-store message is honest', async () => {
		const doc = makeDoc();
		const fav = el('button', { 'data-jaam-favorite': '9', 'aria-pressed': 'false', 'aria-label': 'افزودن به علاقه‌مندی‌ها' });
		const cmp = el('button', { 'data-jaam-compare': '9', 'aria-pressed': 'false', text: 'افزودن به مقایسه' });
		const root = el('div', {}, [fav, cmp]);
		root.ownerDocument = doc;
		const toast = { show: vi.fn() };
		initProductCards(root, { document: doc, store: {}, toast });
		fav.dispatch('click');
		await flush();
		expect(toast.show).toHaveBeenCalledWith('این قابلیت هنوز فعال نشده است', expect.anything());
		const store = { toggleCompare: vi.fn(async () => ({ active: true })) };
		const root2 = el('div', {}, [cmp]);
		root2.ownerDocument = doc;
		initProductCards(root2, { document: doc, store, toast });
		cmp.dispatch('click');
		await flush();
		expect(store.toggleCompare).toHaveBeenCalledWith(9);
		expect(cmp.getAttribute('aria-pressed')).toBe('true');
		expect(cmp.textContent).toContain('حذف');
	});
});

describe('daily safeUrl + compare', () => {
	it('rejects javascript/data/protocol-relative', () => {
		expect(safeUrl('javascript:alert(1)')).toBe('');
		expect(safeUrl('data:text/html,x')).toBe('');
		expect(safeUrl('//evil.test/x')).toBe('');
		expect(safeUrl('/p/1/')).toBe('/p/1/');
		expect(safeUrl('https://example.test/p/')).toContain('https://');
	});
	it('compare click answers honestly without Store', async () => {
		const doc = makeDoc();
		const rows = [{ id: 1, title: 'x', brand: 'b', price_toman: 10, in_stock: true, url: 'javascript:alert(1)', image: { src: 'javascript:x', alt: '' } }];
		const island = el('script', { 'data-jaam-daily-data': '', text: JSON.stringify({ rows, per_page: 10 }) });
		const tbody = el('tbody', { 'data-jaam-daily-rows': '' });
		const root = el('div', {}, [island, tbody]);
		root.ownerDocument = doc;
		const toast = { show: vi.fn() };
		initDailyPrice(root, { toast, store: {} });
		expect(tbody.querySelector('img')).toBeNull();
		expect(tbody.querySelector('a').href).toBe('#');
		tbody.querySelector('[data-jaam-compare]').dispatch('click');
		await flush();
		expect(toast.show).toHaveBeenCalledWith('این قابلیت هنوز فعال نشده است', expect.anything());
	});
});

describe('reviews adoption without innerHTML', () => {
	it('adopts nodes and scrubs script/on*', async () => {
		const doc = makeDoc();
		const list = el('ol', { 'data-jaam-review-list': '' }, [el('li', { text: 'old' })]);
		const nav = el('nav', { 'data-jaam-review-pagination': '' }, [
			el('a', { href: '/p/?cpage=2' })]);
		const root = el('div', {}, [list, nav]);
		root.ownerDocument = doc;
		const freshLi = el('li', { text: 'fresh', onclick: 'evil()' });
		const script = el('script', { text: 'evil' });
		class FakeParser {
			parseFromString() {
				return { querySelector: (sel) => sel.includes('list')
					? { childNodes: [freshLi, script] }
					: { childNodes: [el('a', { href: '/p/?cpage=1', 'aria-current': 'page' })] } };
			}
		}
		const win = { scrollY: 0, scrollTo: vi.fn(), location: { href: '' } };
		const api = initReviews(root, { window: win, DOMParser: FakeParser,
			fetchFn: vi.fn(async () => ({ ok: true, text: async () => '<html/>' })) });
		await api.load('/p/?cpage=2');
		expect(list.textContent).toContain('fresh');
		expect(list.querySelector('script')).toBeNull();
		expect(freshLi.getAttribute('onclick')).toBeNull();
	});
});

describe('qty limits in variation state', () => {
	it('sold-individually / capped variation qty flows to state', () => {
		const payload = { inquiry: false,
			groups: [{ key: 'pa_color', label: 'رنگ', options: [{ value: 'black', label: 'مشکی' }] }],
			variations: [{ id: 11, attributes: { pa_color: 'black' }, price_toman: 100,
				regular_price_toman: 100, in_stock: true, purchasable: true,
				enabled: true, sku: '', qty_min: 2, qty_max: 3 }] };
		const state = computeState(payload, { pa_color: 'black' });
		expect(state.qtyMin).toBe(2);
		expect(state.qtyMax).toBe(3);
	});
});
