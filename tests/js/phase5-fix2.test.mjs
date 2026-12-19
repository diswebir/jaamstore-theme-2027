// Phase 5 fix round 2 JS: focus edges, forced-exclusive,
// applyState labels + AJAX re-apply, reviews scrub schemes,
// daily-price coverage paths, JS budget manifest drift.
import { describe, expect, it, vi } from 'vitest';
import { readFile } from 'node:fs/promises';
import { createHash } from 'node:crypto';
import { applyForced, restParams } from '../../wp-content/themes/jaamstore/assets/js/archive-filters.js';
import { captureFocus, restoreFocus } from '../../wp-content/themes/jaamstore/assets/js/archive-render.js';
import { initProductCards } from '../../wp-content/themes/jaamstore/assets/js/product-card.js';
import { initDailyPrice, filterRows, priceLabel, safeUrl } from '../../wp-content/themes/jaamstore/assets/js/daily-price.js';
import { initReviews } from '../../wp-content/themes/jaamstore/assets/js/reviews.js';
import { deriveJsGraph } from '../../scripts/sync-asset-version.mjs';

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

describe('focus edges (clear-all / single-page / removed checkbox)', () => {
	function fixture() {
		const doc = makeDoc();
		const total = el('p', { 'data-archive-total': '', text: '۳ محصول' });
		const chips = el('div', { 'data-archive-chips': '' }, [
			el('a', { 'data-clear-all': '1', text: 'حذف همه' }),
		]);
		const pages = el('nav', { 'data-archive-pages': '' }, [
			el('a', { 'data-page': '2', text: '۲' }),
		]);
		const box = el('fieldset', { 'data-facet-group': 'brand' }, [
			el('input', { type: 'checkbox', name: 'brand[]', value: 'apple' }),
			el('input', { type: 'checkbox', name: 'brand[]', value: 'samsung' }),
		]);
		const form = el('form', { 'data-filter-form': 'desktop' }, [box]);
		const root = el('div', {}, [total, chips, pages, form]);
		root.ownerDocument = doc;
		const walk = (e) => { e.ownerDocument = doc; e.children.forEach(walk); };
		walk(root);
		return { doc, total, chips, pages, box, form, root };
	}
	it('clear-all focus lands on result count after removal', () => {
		const f = fixture();
		const clear = f.chips.querySelector('[data-clear-all]');
		clear.focus();
		const desc = captureFocus({ doc: f.doc, root: f.root, forms: [f.form] });
		expect(desc).toEqual(['x']);
		f.chips.replaceChildren();
		restoreFocus(desc, { forms: [f.form], chipsEl: f.chips, pagesEl: f.pages, totalEl: f.total });
		expect(f.doc.activeElement).toBe(f.total);
		expect(f.total.getAttribute('tabindex')).toBe('-1');
	});
	it('pagination focus falls back to count on single page', () => {
		const f = fixture();
		f.pages.querySelector('[data-page]').focus();
		const desc = captureFocus({ doc: f.doc, root: f.root, forms: [f.form] });
		f.pages.replaceChildren();
		f.pages.hidden = true;
		restoreFocus(desc, { forms: [f.form], chipsEl: f.chips, pagesEl: f.pages, totalEl: f.total });
		expect(f.doc.activeElement).toBe(f.total);
	});
	it('removed checkbox focus lands on survivor in group', () => {
		const f = fixture();
		const boxes = f.box.querySelectorAll('input[type="checkbox"]');
		boxes[1].focus();
		const desc = captureFocus({ doc: f.doc, root: f.root, forms: [f.form] });
		boxes[1].remove();
		restoreFocus(desc, { forms: [f.form], chipsEl: f.chips, pagesEl: f.pages, totalEl: f.total });
		expect(f.doc.activeElement).toBe(boxes[0]);
	});
});

describe('forced filter exclusive', () => {
	it('restParams replaces same-facet values, never merges', () => {
		const state = { s: '', brand: ['samsung'], attr_storage: [],
			attr_ram: [], attr_color: [], attrs: { material: ['steel'] },
			min_price: null, max_price: null, in_stock: false,
			inquiry: false, orderby: 'popularity', page: 1, per_page: 24 };
		const params = restParams(state, '', ['material'],
			{ brand: 'apple', attr_material: 'glass' });
		expect(params.get('brand')).toBe('apple');
		expect(params.get('attr_material')).toBe('glass');
	});
	it('applyForced strips same-facet state values', () => {
		const next = applyForced(
			{ brand: ['samsung'], attrs: { material: ['steel'] } },
			{ brand: 'apple', attr_material: 'glass' });
		expect(next.brand).toEqual([]);
		expect(next.attrs.material).toEqual([]);
	});
	it('sort/view are real buttons in the template (Space works)', async () => {
		const tpl = await readFile(
			'wp-content/themes/jaamstore/woocommerce/archive-product.php', 'utf8');
		expect(tpl).toMatch(/<button type="button"\s+data-orderby=/);
		expect(tpl).toContain('data-view-value="grid"');
		expect(tpl).not.toContain('role="button"');
	});
});

describe('applyState labels + AJAX re-apply', () => {
	it('swaps add/remove labels and re-applies after re-render', () => {
		const doc = makeDoc();
		const mkCard = () => el('article',
			{ 'data-jaam-product-card': '', 'data-product-id': '7' }, [
				el('button', { 'data-jaam-card-action': 'favorite',
					'aria-pressed': 'false',
					'aria-label': 'افزودن «گوشی» به علاقه‌مندی‌ها' }),
				el('button', { 'data-jaam-card-action': 'compare',
					'aria-pressed': 'false',
					'aria-label': 'افزودن «گوشی» به مقایسه' }),
				el('button', { 'data-jaam-card-action': 'cart',
					class: 'add-button', 'aria-label': 'افزودن به سبد' }),
			]);
		const root = el('div', {}, [mkCard()]);
		root.ownerDocument = doc;
		const api = initProductCards(root, { document: doc, store: {} });
		api.applyState({ favorites: [7], compare: [], cart: [7] });
		let fav = root.querySelector('[data-jaam-card-action="favorite"]');
		expect(fav.getAttribute('aria-label')).toContain('حذف');
		expect(root.querySelector('[data-jaam-card-action="cart"]')
			.getAttribute('aria-label')).toBe('مشاهده سبد خرید');
		// AJAX re-render replaces cards with fresh false state.
		root.replaceChildren(mkCard());
		root.dispatch('jaam:archive-rendered');
		fav = root.querySelector('[data-jaam-card-action="favorite"]');
		expect(fav.getAttribute('aria-pressed')).toBe('true');
		expect(fav.getAttribute('aria-label')).toContain('حذف');
		expect(root.querySelector('[data-jaam-card-action="cart"]')
			.dataset.state).toBe('added');
		api.destroy();
	});
});

describe('reviews scrub dangerous schemes', () => {
	it('strips tab-scheme, srcset and xlink:href payloads', async () => {
		const doc = makeDoc();
		const list = el('div', { 'data-jaam-review-list': '' });
		const root = el('div', {}, [list]);
		root.ownerDocument = doc;
		const bad = el('div', {}, [
			el('a', { text: 'x' }),
			el('a', { text: 'y' }),
			el('img', { srcset: 'javascript:alert(1) 1x, /ok.jpg 2x' }),
			el('a', { 'xlink:href': 'data:text/html;base64,x', text: 'z' }),
			el('a', { text: 'ok' }),
			el('img', { srcset: '/ok.jpg 1x, /big.jpg 2x' }),
		]);
		bad.children[0].setAttribute('href', 'java\tscript:alert(1)');
		bad.children[1].setAttribute('href', 'jav\nascript:alert(1)');
		bad.children[2].setAttribute('src', '/ok.jpg');
		bad.children[4].setAttribute('href', '/product/1/');
		bad.children[5].setAttribute('src', '/ok.jpg');
		const fresh = el('div', { 'data-jaam-review-list': '' }, [bad]);
		class FakeParser {
			parseFromString() {
				return { querySelector: (sel) =>
					sel.includes('pagination') ? null : fresh };
			}
		}
		const api = initReviews(root, {
			window: { scrollY: 0, scrollTo: vi.fn() },
			DOMParser: FakeParser,
			fetchFn: async () => ({ ok: true, text: async () => '<html/>' }),
		});
		await api.load('/reviews/?page=2');
		const anchors = list.querySelectorAll('a');
		expect(anchors[0].getAttribute('href')).toBeNull();
		expect(anchors[1].getAttribute('href')).toBeNull();
		expect(anchors[2].getAttribute('xlink:href')).toBeNull();
		expect(anchors[3].getAttribute('href')).toBe('/product/1/');
		const imgs = list.querySelectorAll('img');
		expect(imgs[0].getAttribute('srcset')).toBeNull();
		expect(imgs[1].getAttribute('srcset')).toContain('/big.jpg');
	});
});

describe('daily-price paths (coverage gate)', () => {
	const rows = [
		{ id: 1, title: 'آیفون ۱۵', brand: 'اپل', storage: '256', ram: '8',
			url: '/p/1/', image: { src: '/i.jpg', alt: 'آیفون' },
			price_state: 'priced', price_toman: 500, in_stock: true },
		{ id: 2, title: 'گلکسی', brand: 'سامسونگ', storage: '128', ram: '6',
			url: 'javascript:alert(1)', image: { src: 'data:x', alt: '' },
			price_state: 'range', price_min: 300, price_max: 400,
			price_toman: null, in_stock: false },
		{ id: 3, title: 'شیائومی', brand: 'شیائومی', storage: '', ram: '',
			url: 'https://example.test/p/3/', image: null,
			price_state: 'inquiry', is_inquiry: true,
			price_toman: null, in_stock: true },
		{ id: 4, title: 'پیکسل', brand: 'گوگل', storage: '128', ram: '8',
			url: '/p/4/', image: null,
			price_state: 'default_variation', price_toman: 700,
			in_stock: true },
	];
	function fixture(store, toast) {
		const doc = makeDoc();
		const island = el('script', { 'data-jaam-daily-data': '' });
		island.textContent = JSON.stringify({ rows, per_page: 2 });
		const root = el('div', {}, [
			island,
			el('input', { 'data-jaam-daily-search': '' }),
			el('select', { 'data-jaam-daily-brand': '' }),
			el('select', { 'data-jaam-daily-sort': '' }),
			el('tbody', { 'data-jaam-daily-rows': '' }),
			el('button', { 'data-jaam-daily-more': '' }),
			el('p', { 'data-jaam-daily-count': '' }),
			el('p', { 'data-jaam-daily-empty': '' }),
		]);
		root.ownerDocument = doc;
		const walk = (e) => { e.ownerDocument = doc; e.children.forEach(walk); };
		walk(root);
		const api = initDailyPrice(root, { store, toast });
		return { root, doc, api };
	}
	it('renders, searches, sorts, shows more, compares via Store', async () => {
		const toast = { show: vi.fn() };
		const store = { toggleCompare: vi.fn(async () => ({ active: true, message: 'ok' })) };
		const f = fixture(store, toast);
		const tbody = f.root.querySelector('[data-jaam-daily-rows]');
		expect(tbody.children).toHaveLength(2);
		expect(f.root.querySelector('[data-jaam-daily-count]').textContent)
			.toContain('از');
		f.root.querySelector('[data-jaam-daily-more]').dispatch('click');
		expect(tbody.children).toHaveLength(4);
		expect(f.root.querySelector('[data-jaam-daily-more]').hidden).toBe(true);
		const search = f.root.querySelector('[data-jaam-daily-search]');
		search.value = 'گلکسی';
		search.dispatch('input');
		expect(tbody.children).toHaveLength(1);
		expect(tbody.textContent).toContain('ناموجود');
		search.value = 'ناموجود-در-فهرست';
		search.dispatch('input');
		expect(tbody.children).toHaveLength(0);
		expect(f.root.querySelector('[data-jaam-daily-empty]').hidden).toBe(false);
		search.value = '';
		search.dispatch('input');
		const sort = f.root.querySelector('[data-jaam-daily-sort]');
		sort.value = 'price-desc';
		sort.dispatch('change');
		expect(tbody.children[0].dataset.productId).toBe('4');
		const brand = f.root.querySelector('[data-jaam-daily-brand]');
		brand.value = 'اپل';
		brand.dispatch('change');
		expect(tbody.children).toHaveLength(1);
		brand.value = '';
		brand.dispatch('change');
		const btn = tbody.querySelector('[data-jaam-compare]');
		btn.dispatch('click');
		await flush();
		expect(store.toggleCompare).toHaveBeenCalled();
		expect(btn.getAttribute('aria-pressed')).toBe('true');
		expect(btn.textContent).toContain('حذف');
		expect(toast.show).toHaveBeenCalledWith('ok');
	});
	it('honest message without Store; error toast on failure', async () => {
		const toast = { show: vi.fn() };
		const f = fixture({}, toast);
		f.root.querySelector('[data-jaam-compare]').dispatch('click');
		await flush();
		expect(toast.show).toHaveBeenCalledWith(
			'این قابلیت هنوز فعال نشده است', { type: 'error' });
		const toast2 = { show: vi.fn() };
		const store = { toggleCompare: vi.fn(async () => { throw new Error('x'); }) };
		const f2 = fixture(store, toast2);
		f2.root.querySelector('[data-jaam-compare]').dispatch('click');
		await flush();
		expect(toast2.show).toHaveBeenCalledWith(
			'انجام نشد؛ دوباره تلاش کنید', { type: 'error' });
	});
	it('pure helpers: filter/sort/labels/safeUrl branches', () => {
		expect(filterRows(rows, { sort: 'price-asc' }).map((r) => r.id))
			.toEqual([2, 1, 4, 3]);
		expect(filterRows(rows, { sort: 'name' })).toHaveLength(4);
		expect(filterRows(rows, { brand: 'اپل' }).map((r) => r.id)).toEqual([1]);
		expect(filterRows(null)).toEqual([]);
		expect(priceLabel(rows[2])).toBe('استعلام قیمت');
		expect(priceLabel(rows[1])).toContain('تا');
		expect(priceLabel(rows[3])).toContain('واریانت پیش‌فرض');
		expect(priceLabel(rows[0])).not.toBe('');
		expect(safeUrl('/p/1/')).toBe('/p/1/');
		expect(safeUrl('//evil.test/x')).toBe('');
		expect(safeUrl('https://example.test/x')).toBe('https://example.test/x');
		expect(safeUrl('javascript:alert(1)')).toBe('');
		expect(safeUrl('/a\\b')).toBe('');
		expect(safeUrl('')).toBe('');
		expect(initDailyPrice(null)).toBeNull();
	});
});

describe('JS budget manifest drift', () => {
	it('manifest matches every graph file byte-for-byte', async () => {
		const themeRoot = 'wp-content/themes/jaamstore';
		const graph = await deriveJsGraph(themeRoot);
		const manifest = JSON.parse(await readFile(
			`${themeRoot}/assets/js/js-manifest.json`, 'utf8'));
		expect(Object.keys(manifest.files).sort()).toEqual([...graph].sort());
		for (const rel of graph) {
			const source = await readFile(`${themeRoot}/${rel}`, 'utf8');
			const entry = manifest.files[rel];
			expect(entry.bytes, rel).toBe(Buffer.byteLength(source));
			expect(entry.sha256, rel).toBe(
				createHash('sha256').update(source).digest('hex'));
			expect(entry.gzip, rel).toBeGreaterThan(0);
		}
	});
});
