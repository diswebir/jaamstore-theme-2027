// Phase 5 integration E: behavioural coverage for the phase-5
// front-end modules (hero/gallery/reviews/sticky/daily/archive/
// variation init paths) with a minimal fake DOM (no jsdom in the
// lockfile, mirroring phase5-b). Assertions are on visible state,
// not on implementation details.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { initHeroSlider } from '../../wp-content/themes/jaamstore/assets/js/hero-slider.js';
import { initGallery } from '../../wp-content/themes/jaamstore/assets/js/gallery.js';
import { initReviews } from '../../wp-content/themes/jaamstore/assets/js/reviews.js';
import { initStickyBuy } from '../../wp-content/themes/jaamstore/assets/js/sticky-buy.js';
import { initDailyPrice } from '../../wp-content/themes/jaamstore/assets/js/daily-price.js';
import { initArchiveFilters } from '../../wp-content/themes/jaamstore/assets/js/archive-filters.js';
import { initVariationPicker } from '../../wp-content/themes/jaamstore/assets/js/variation-picker.js';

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
	focus() { this._focused = true; }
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
const flush = async () => { for (let i = 0; i < 5; i += 1) await new Promise((r) => setTimeout(r, 0)); for (let i = 0; i < 8; i += 1) await Promise.resolve(); }; // dynamic-import render settles

afterEach(() => { vi.unstubAllGlobals(); });

describe('hero slider', () => {
	it('goTo wraps, dots/keys/swipe/pause drive one path', () => {
		const slides = [0, 1, 2].map((i) => el('a', { 'data-hero-slide': '', text: `اسلاید ${i}` }));
		const dots = [0, 1, 2].map(() => el('button', { 'data-hero-dot': '' }));
		const prev = el('button', { 'data-hero-prev': '' });
		const next = el('button', { 'data-hero-next': '' });
		const slider = el('div', { 'data-hero-slider': '' }, [...slides, ...dots, prev, next]);
		const root = el('div', {}, [slider]);
		vi.stubGlobal('window', {
			matchMedia: () => ({ matches: false, addEventListener: vi.fn() }),
			setTimeout: vi.fn(() => 7), clearTimeout: vi.fn(),
		});
		vi.stubGlobal('document', { hidden: false, addEventListener: vi.fn() });
		const api = initHeroSlider(root);
		expect(api.index).toBe(0);
		next.dispatch('click'); expect(api.index).toBe(1);
		prev.dispatch('click'); expect(api.index).toBe(0);
		dots[2].dispatch('click'); expect(api.index).toBe(2);
		expect(dots[2].getAttribute('aria-current')).toBe('true');
		slider.dispatch('keydown', { key: 'ArrowLeft' }); expect(api.index).toBe(0);
		slider.dispatch('keydown', { key: 'ArrowRight' }); expect(api.index).toBe(2);
		slider.dispatch('mouseenter'); expect(slider.dataset.state).toBe('paused');
		slider.dispatch('mouseleave'); expect(slider.dataset.state).toBe('idle');
		slider.dispatch('focusin'); slider.dispatch('focusout');
		slider.dispatch('pointerdown', { clientX: 100 });
		slider.dispatch('pointerup', { clientX: 10 });
		expect(api.index).toBe(0);
		expect(slides[0].classList.contains('is-active')).toBe(true);
	});
	it('no slider / single slide returns null', () => {
		expect(initHeroSlider(el('div'))).toBeNull();
		const one = el('div', {}, [el('div', { 'data-hero-slider': '' },
			[el('div', { 'data-hero-slide': '' })])]);
		expect(initHeroSlider(one)).toBeNull();
	});
});

describe('gallery', () => {
	it('thumbs, arrows, dialog, keys and swipe share one index', () => {
		const doc = makeDoc();
		const main = el('img', { 'data-jaam-main-image': '', src: 'a.jpg' });
		const zoom = el('button', { 'data-jaam-zoom': '' });
		const thumbs = ['a.jpg', 'b.jpg', 'c.jpg'].map((src) => el('button',
			{ 'data-jaam-thumb': '', 'data-full': src, 'data-alt': src }));
		const dialog = el('dialog', { 'data-jaam-gallery-dialog': '' }, [
			el('img', { 'data-jaam-dialog-image': '' }),
			el('button', { 'data-jaam-dialog-close': '' }),
			el('button', { 'data-jaam-dialog-next': '' }),
			el('button', { 'data-jaam-dialog-prev': '' }),
			el('button', { 'data-jaam-dialog-thumb': '' }),
		]);
		const root = el('div', {}, [main, zoom, ...thumbs,
			el('button', { 'data-jaam-gallery-next': '' }),
			el('button', { 'data-jaam-gallery-prev': '' }), dialog]);
		root.ownerDocument = doc;
		const api = initGallery(root);
		thumbs[1].dispatch('click');
		expect(api.getIndex()).toBe(1);
		expect(main.src).toBe('b.jpg');
		root.querySelector('[data-jaam-gallery-next]').dispatch('click');
		expect(api.getIndex()).toBe(2);
		root.querySelector('[data-jaam-gallery-prev]').dispatch('click');
		expect(api.getIndex()).toBe(1);
		zoom.dispatch('click');
		expect(dialog.open).toBe(true);
		expect(doc.body.classList.contains('jaam-scroll-locked')).toBe(true);
		dialog.dispatch('keydown', { key: 'ArrowLeft' });
		expect(api.getIndex()).toBe(2);
		dialog.dispatch('keydown', { key: 'ArrowRight' });
		expect(api.getIndex()).toBe(1);
		dialog.dispatch('touchstart', { changedTouches: [{ clientX: 200 }] });
		dialog.dispatch('touchend', { changedTouches: [{ clientX: 100 }] });
		expect(api.getIndex()).toBe(2);
		dialog.querySelector('[data-jaam-dialog-close]').dispatch('click');
		expect(dialog.open).toBe(false);
		expect(doc.body.classList.contains('jaam-scroll-locked')).toBe(false);
		expect(initGallery(null)).toBeNull();
	});
});

describe('reviews + sticky', () => {
	it('reviews swaps list, failure falls back to navigation', async () => {
		const list = el('ol', { 'data-jaam-review-list': '' });
		list.innerHTML = 'old';
		const link = el('a', { href: '/p/?cpage=2' });
		const nav = el('nav', { 'data-jaam-review-pagination': '' }, [link]);
		const root = el('div', {}, [list, nav]);
		root.ownerDocument = makeDoc();
		const win = { scrollY: 42, scrollTo: vi.fn(), location: { href: '' } };
		class FakeParser {
			parseFromString() {
				return {
					querySelector: (sel) => (sel.includes('list')
						? { childNodes: [el('li', { text: 'fresh' })] }
						: { childNodes: [el('a', { href: '/p/?cpage=2' })] }),
				};
			}
		}
		const ok = initReviews(root, {
			window: win, DOMParser: FakeParser,
			fetchFn: vi.fn(async () => ({ ok: true, text: async () => '<html/>' })),
		});
		link.dispatch('click');
		await flush();
		expect(list.textContent).toContain('fresh'); // node adoption, no innerHTML
		expect(win.scrollTo).toHaveBeenCalledWith(0, 42);
		const failing = initReviews(root, {
			window: win, DOMParser: FakeParser,
			fetchFn: vi.fn(async () => ({ ok: false, status: 500 })),
		});
		await expect(failing.load('/x/')).rejects.toThrow('500');
		expect(ok).not.toBeNull();
		expect(initReviews(el('div'))).toBeNull();
	});
	it('sticky follows buy-box/footer visibility', () => {
		const bar = el('div', { 'data-jaam-sticky-buy': '' });
		const buyBox = el('div', { 'data-jaam-buy-box': '' });
		const footer = el('footer');
		const root = el('div', {}, [bar, buyBox]);
		root.ownerDocument = makeDoc();
		let callback; const observed = [];
		class FakeObserver {
			constructor(cb) { callback = cb; }
			observe(t) { observed.push(t); }
		}
		const api = initStickyBuy(root, { footer, IntersectionObserver: FakeObserver });
		expect(observed).toEqual([buyBox, footer]);
		expect(bar.hidden).toBe(true);
		callback([{ target: buyBox, isIntersecting: false }]);
		// delay constant may defer; apply() is the same path
		api.apply();
		expect(bar.hidden).toBe(false);
		callback([{ target: footer, isIntersecting: true }]);
		api.apply();
		expect(bar.hidden).toBe(true);
		expect(initStickyBuy(el('div'), { footer })).toBeNull();
	});
});

describe('daily price init', () => {
	it('renders, searches, sorts, pages; inquiry has no number', () => {
		const doc = makeDoc();
		const rows = [
			{ id: 1, title: 'آیفون', brand: 'apple', price_toman: 100, in_stock: true, url: '/p/1/', storage: '128' },
			{ id: 2, title: 'سامسونگ', brand: 'samsung', price_toman: null, is_inquiry: true, price_state: 'inquiry', in_stock: true, url: '/p/2/' },
			{ id: 3, title: 'شیائومی', brand: 'xiaomi', price_toman: 50, in_stock: false, url: '/p/3/', image: { src: 'x.jpg', alt: 'x' } },
		];
		const island = el('script', { 'data-jaam-daily-data': '', text: JSON.stringify({ rows, per_page: 2 }) });
		const tbody = el('tbody', { 'data-jaam-daily-rows': '' });
		const search = el('input', { 'data-jaam-daily-search': '' });
		const brand = el('select', { 'data-jaam-daily-brand': '' });
		const sort = el('select', { 'data-jaam-daily-sort': '', value: 'default' });
		const more = el('button', { 'data-jaam-daily-more': '' });
		const count = el('p', { 'data-jaam-daily-count': '' });
		const empty = el('p', { 'data-jaam-daily-empty': '' });
		const root = el('div', {}, [island, tbody, search, brand, sort, more, count, empty]);
		root.ownerDocument = doc;
		const api = initDailyPrice(root);
		expect(tbody.children).toHaveLength(2);
		expect(more.hidden).toBe(false);
		more.dispatch('click');
		expect(tbody.children).toHaveLength(3);
		expect(tbody.textContent).toContain('استعلام قیمت');
		search.value = 'آیفون';
		search.dispatch('input');
		expect(api.getCurrent()).toHaveLength(1);
		search.value = '';
		sort.value = 'price-asc';
		sort.dispatch('change');
		expect(api.getCurrent()[0].id).toBe(3);
		brand.value = 'samsung';
		brand.dispatch('change');
		expect(api.getCurrent()).toHaveLength(1);
		expect(initDailyPrice(el('div'))).toBeNull();
	});
});

describe('archive filters init', () => {
	function fixture(fetchImpl) {
		const doc = makeDoc();
		const facetBox = el('fieldset', { 'data-facet-group': 'brand' }, [
			el('div', { class: 'filter-options' }),
			el('button', { 'data-show-more': '' }),
			el('input', { 'data-group-search': '' }),
		]);
		const form = el('form', { 'data-filter-form': 'desktop' }, [
			el('input', { type: 'checkbox', name: 'brand[]', value: 'apple', checked: true }),
			el('input', { type: 'checkbox', name: 'in_stock', value: '1', checked: true }),
			el('input', { type: 'checkbox', name: 'attr_pa_color[]', value: 'black', checked: true }),
			el('input', { name: 'min_price', 'data-price-input': '', value: '1000' }),
			el('input', { name: 'max_price', 'data-price-input': '', value: '' }),
			facetBox,
		]);
		const sheetForm = el('form', { 'data-filter-form': 'sheet' }, [
			el('input', { type: 'checkbox', name: 'brand[]', value: 'apple', checked: true }),
		]);
		const sheet = el('dialog', { 'data-filter-sheet': '' }, [
			sheetForm,
			el('span', { 'data-apply-count': '' }),
			el('button', { 'data-close-sheet': '' }),
			el('button', { 'data-apply-filters': '' }),
		]);
		const root = el('div', {
			'data-rest-url': '/wp-json/jaamstore/v1/catalog',
			'data-base-path': '/shop/', 'data-category': '',
			'data-extra-attrs': 'pa_color',
		}, [
			el('div', { 'data-archive-grid': '' }),
			el('main', { 'data-archive-main': '' }),
			el('p', { 'data-archive-total': '' }),
			el('div', { 'data-archive-chips': '' }),
			el('nav', { 'data-archive-pages': '' }),
			el('p', { 'data-archive-empty': '' }),
			el('p', { 'data-archive-status': '' }),
			form, sheet,
			el('button', { 'data-open-filters': '' }),
			el('button', { 'data-orderby': 'price' }),
			el('button', { 'data-view-value': 'list' }),
			el('select', { 'data-per-page': '', value: '24' }),
			el('select', { 'data-mobile-sort': '', value: 'date' }),
		]);
		root.ownerDocument = doc;
		const win = {
			location: { href: 'https://example.test/shop/', pathname: '/shop/', search: '' },
			history: { pushState: vi.fn(), replaceState: vi.fn() },
			navigator: { onLine: true },
			addEventListener: vi.fn(),
		};
		const toast = { show: vi.fn() };
		const api = initArchiveFilters(root,
			{ document: doc, window: win, fetch: fetchImpl, toast });
		return { root, form, sheet, sheetForm, win, toast, api, facetBox };
	}
	const payload = {
		data: {
			items: [
				{ id: 1, title: 'آیفون', url: '/p/1/', image: { src: '/i.jpg', alt: 'a' }, brand: { label: 'اپل' }, in_stock: true, price: { price_toman: 100 } },
				{ id: 2, title: 'استعلامی', url: '/p/2/', in_stock: true, price: { is_inquiry: true, price_toman: null } },
				{ id: 3, title: 'ناموجود', url: '/p/3/', in_stock: false, price: { price_toman: 50 } },
			],
			facets: [{ key: 'brand', options: Array.from({ length: 10 }, (_, i) => ({
				value: `b${i}`, label: `برند ${i}`, count: i + 1, selected: i === 0,
			})) }],
			chips: Array.from({ length: 7 }, (_, i) => ({
				facet_key: 'brand', value: `b${i}`, label: `برند ${i}`,
			})),
			meta: { total: 3, total_pages: 9, page: 5 },
		},
	};
	it('renders cards/facets/chips/pages and drives every control', async () => {
		const fetchImpl = vi.fn(async () => ({ ok: true, json: async () => payload }));
		const f = fixture(fetchImpl);
		f.form.dispatch('change', { target: f.form.children[0] });
		// Dynamic-import render settles async; wait on the
		// condition, not a fixed flush count (flake under load).
		const grid = f.root.querySelector('[data-archive-grid]');
		for (let i = 0; i < 200 && grid.children.length !== 3; i += 1) {
			await new Promise((r) => setTimeout(r, 5));
		}
		expect(grid.children).toHaveLength(3);
		expect(grid.textContent).toContain('استعلام قیمت');
		expect(grid.textContent).toContain('ناموجود');
		expect(f.root.querySelector('[data-archive-total]').textContent).toContain('۳');
		expect(f.root.querySelector('[data-archive-chips]').children.length).toBeGreaterThan(3);
		expect(f.root.querySelector('[data-archive-pages]').children.length).toBeGreaterThan(3);
		expect(f.win.history.pushState).toHaveBeenCalled();
		// sort / view / chip / page / clear via delegated root click
		f.root.querySelector('[data-orderby]').dispatch('click');
		await flush();
		f.root.querySelector('[data-view-value]').dispatch('click');
		expect(grid.classList.contains('as-list')).toBe(true);
		f.root.querySelector('[data-chip-key]').dispatch('click');
		await flush();
		f.root.querySelector('[data-page]').dispatch('click');
		await flush();
		f.root.querySelector('[data-clear-all]').dispatch('click');
		await flush();
		// per-page + mobile sort
		const perPage = f.root.querySelector('[data-per-page]');
		perPage.value = '12';
		perPage.dispatch('change');
		await flush();
		const mobileSort = f.root.querySelector('[data-mobile-sort]');
		mobileSort.value = 'price';
		mobileSort.dispatch('change');
		await flush();
		// price input formatting + group search + show more
		const price = f.form.querySelector('[data-price-input]');
		price.value = '۱۲۳۴۵';
		price.dispatch('input');
		expect(price.value).not.toBe('');
		const search = f.facetBox.querySelector('[data-group-search]');
		search.value = 'برند ۱';
		f.form.dispatch('input', { target: search });
		f.facetBox.querySelector('[data-show-more]').dispatch('click');
		// sheet: open (preview), apply, close
		f.root.querySelector('[data-open-filters]').dispatch('click');
		await flush();
		expect(f.sheet.open).toBe(true);
		f.sheet.querySelector('[data-apply-filters]').dispatch('click');
		await flush();
		expect(f.sheet.open).toBe(false);
		// popstate
		const pop = f.win.addEventListener.mock.calls.find(([t]) => t === 'popstate')[1];
		pop();
		await flush();
		expect(fetchImpl.mock.calls.length).toBeGreaterThan(6);
	});
	it('failure keeps previous grid and toasts with retry', async () => {
		const fetchImpl = vi.fn(async () => ({
			ok: false, status: 500,
			json: async () => ({ error: { message_fa: 'خطای سرور' } }),
		}));
		const f = fixture(fetchImpl);
		const ok = await f.api.request(f.api.getState());
		expect(ok).toBe(false);
		expect(f.toast.show).toHaveBeenCalled();
		expect(f.root.querySelector('[data-archive-status]').textContent).toContain('خطای سرور');
	});
});

describe('variation picker init', () => {
	it('selecting options updates price/buy; incompatible is refused', () => {
		const doc = makeDoc();
		const payload = {
			inquiry: false,
			groups: [
				{ key: 'pa_color', label: 'رنگ', options: [{ value: 'black', label: 'مشکی' }, { value: 'red', label: 'قرمز' }] },
				{ key: 'pa_storage', label: 'حافظه', options: [{ value: '128', label: '۱۲۸' }] },
			],
			variations: [{
				id: 11, attributes: { pa_color: 'black', pa_storage: '128' },
				price_toman: 1000, regular_price_toman: 1000, in_stock: true,
				purchasable: true, enabled: true, sku: 'A-128', image: null,
			}],
		};
		const opt = (group, value) => el('a', {
			'data-jaam-option': '', 'data-group': group, 'data-value': value, href: '#',
		});
		const black = opt('pa_color', 'black');
		const red = opt('pa_color', 'red');
		const storage = opt('pa_storage', '128');
		const price = el('span', { 'data-jaam-price': '' });
		const buy = el('button', { 'data-jaam-buy': '' });
		const form = el('form', { 'data-jaam-buy-form': '' }, [
			el('input', { name: 'variation_id' }),
			el('input', { name: 'attribute_pa_color' }),
			el('input', { name: 'attribute_pa_storage' }),
		]);
		const root = el('div', {}, [
			el('script', { 'data-jaam-variation-data': '', text: JSON.stringify(payload) }),
			black, red, storage, price,
			el('span', { 'data-jaam-stock': '' }),
			el('span', { 'data-jaam-sku': '' }),
			el('p', { 'data-jaam-variation-message': '' }),
			buy, form,
		]);
		root.ownerDocument = doc;
		vi.stubGlobal('location', { href: 'https://example.test/product/x/' });
		vi.stubGlobal('history', { replaceState: vi.fn() });
		initVariationPicker(root, { toast: { show: vi.fn() } });
		black.dispatch('click');
		expect(red.dataset.state).toBe('incompatible');
		red.dispatch('click');
		expect(root.querySelector('[data-jaam-variation-message]').textContent).not.toBe('');
		storage.dispatch('click');
		expect(root.dataset.variationState).toBe('matched');
		expect(buy.disabled).toBe(false);
		expect(price.textContent).toContain('تومان');
		expect(form.querySelector('[name="variation_id"]').value).toBe(11);
	});
});
