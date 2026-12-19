/**
 * Phase-6 integration (E): the ONE unified Store contract
 * (window.jaamStore === window.jaamUi.store) over createStore,
 * price_changed derivation, applyState cart-mark removal.
 */
import { describe, expect, it, vi } from 'vitest';
import { createStore, unifyStore } from
	'../../wp-content/themes/jaamstore/assets/js/store.js';
import { initProductCards } from
	'../../wp-content/themes/jaamstore/assets/js/product-card.js';

const jsonResponse = (status, payload) => ({
	ok: status >= 200 && status < 300,
	status,
	headers: { get: () => null },
	json: async () => payload,
});
const memoryStorage = () => {
	const map = new Map();
	return {
		getItem: (k) => map.get(k) ?? null,
		setItem: (k, v) => map.set(k, String(v)),
		removeItem: (k) => map.delete(k),
	};
};
const cartData = (unit) => ({
	data: {
		items: [{
			key: 'k1', product_id: 5, variation_id: null,
			quantity: 1, unit_price_toman: unit,
			line_total_toman: unit,
		}],
		count: 1, subtotal_toman: unit, discount_toman: 0,
		total_toman: unit, coupon: null,
	},
});

describe('unified store contract', () => {
	it('toggleFavorite/toggleCompare return {active, ids}', async () => {
		const fetchImpl = vi.fn(async (url) => jsonResponse(200, {
			data: { ids: url.includes('wishlist') ? [7] : [7, 9] },
		}));
		const store = unifyStore(createStore({
			fetch: fetchImpl, storage: memoryStorage(),
			restBase: '/wp-json/jaamstore/v1',
		}));
		await expect(store.toggleFavorite(7))
			.resolves.toEqual({ active: true, ids: [7] });
		await expect(store.toggleCompare(9))
			.resolves.toEqual({ active: true, ids: [7, 9] });
		// Fix round 1 item 2: state is a frozen snapshot copy,
		// never the live mutable object.
		expect(store.state).toEqual(store.getState());
		expect(store.state).not.toBe(store.getState());
		expect(Object.isFrozen(store.state.wishlist.ids)).toBe(true);
		expect(store.refreshState).not.toBe(store.load); // fix round 2: fresh re-read
	});

	it('price_changed derived from rendered vs fresh price; '
		+ 'expected price never sent', async () => {
		const bodies = [];
		const fetchImpl = vi.fn(async (url, opts) => {
			bodies.push(JSON.parse(opts.body));
			return jsonResponse(200, cartData(1500));
		});
		const store = unifyStore(createStore({
			fetch: fetchImpl, storage: memoryStorage(),
			restBase: '/wp-json/jaamstore/v1',
		}));
		const changed = await store.addToCart({
			productId: 5, expectedPriceToman: 1000,
		});
		expect(changed.price_changed).toBe(true);
		expect(changed.unitPriceToman).toBe(1500);
		expect(changed.priceLabel).toBe('۱٬۵۰۰');
		expect(bodies[0]).toEqual({ product_id: 5, quantity: 1 });
		const same = await store.addToCart({
			productId: 5, expectedPriceToman: 1500,
		});
		expect(same.price_changed).toBe(false);
	});

	it('inquiry-priced item never yields label or flag', async () => {
		const fetchImpl = vi.fn(async () =>
			jsonResponse(200, cartData(null)));
		const store = unifyStore(createStore({
			fetch: fetchImpl, storage: memoryStorage(),
			restBase: '/wp-json/jaamstore/v1',
		}));
		const result = await store.addToCart({
			productId: 5, expectedPriceToman: 777,
		});
		expect(result.price_changed).toBe(false);
		expect(result.priceLabel).toBeUndefined();
	});
});

describe('applyState cart mark removal (phase-5 debt)', () => {
class El {
	constructor(tag = 'div') {
		this.tagName = tag.toUpperCase(); this.children = []; this.parentNode = null;
		this.dataset = {}; this._attrs = {}; this._listeners = {}; this._classes = new Set();
		this.hidden = false; this.disabled = false; this.textContent = '';
		this.classList = {
			add: (...n) => n.forEach((x) => this._classes.add(x)),
			remove: (...n) => n.forEach((x) => this._classes.delete(x)),
			contains: (n) => this._classes.has(n),
			toggle: (n, f) => { const on = f === undefined ? !this._classes.has(n) : !!f; on ? this._classes.add(n) : this._classes.delete(n); return on; },
		};
	}
	append(...kids) { kids.forEach((k) => { k.parentNode = this; this.children.push(k); }); return this; }
	setAttribute(k, v) { this._attrs[k] = String(v); }
	getAttribute(k) { return this._attrs[k] ?? null; }
	removeAttribute(k) { delete this._attrs[k]; }
	addEventListener(t, fn) { (this._listeners[t] ??= []).push(fn); }
	removeEventListener(t, fn) { this._listeners[t] = (this._listeners[t] || []).filter((f) => f !== fn); }
	dispatch(t, ev = {}) {
		const e = { target: this, preventDefault: vi.fn(), ...ev };
		// bubble to ancestors (delegated click handler lives on root)
		for (let n = this; n; n = n.parentNode) (n._listeners[t] || []).slice().forEach((fn) => fn(e));
		return e;
	}
	matches(sel) {
		if (sel.includes(',')) {
			return sel.split(',').some((part) => this.matches(part.trim()));
		}
		if (sel.startsWith('.')) return this._classes.has(sel.slice(1));
		const m = sel.match(/^\[([\w-]+)(?:="([^"]*)")?\]$/);
		if (m) {
			const key = m[1].replace('data-', '').replace(/-([a-z])/g, (_, c) => c.toUpperCase());
			return m[2] === undefined ? key in this.dataset : this.dataset[key] === m[2];
		}
		return false;
	}
	querySelectorAll(sel) {
		// support ".money b" descendant form used by markInCart
		const parts = sel.split(' ');
		let level = [this];
		for (const part of parts) {
			const out = [];
			const walk = (el) => el.children.forEach((c) => { if (c.matches(part) || c.tagName === part.toUpperCase()) out.push(c); walk(c); });
			level.forEach(walk); level = out;
		}
		return level;
	}
	querySelector(sel) { return this.querySelectorAll(sel)[0] ?? null; }
	closest(sel) { for (let n = this; n; n = n.parentNode) if (n.matches?.(sel)) return n; return null; }
}


	it('unmarks a product that left the cart, restores label', () => {
		const root = new El();
		root.ownerDocument = { documentElement: { dataset: {} } };
		const cardEl = new El('article');
		cardEl.dataset.jaamProductCard = '';
		cardEl.dataset.productId = '5';
		const btn = new El('button');
		btn.dataset.jaamCardAction = 'cart';
		btn.setAttribute('aria-label', 'افزودن «الف» به سبد خرید');
		cardEl.append(btn);
		root.append(cardEl);
		const cards = initProductCards(root, {
			store: {}, toast: { show: vi.fn() },
			document: root.ownerDocument,
		});
		cards.applyState({
			wishlist: { ids: [] }, compare: { ids: [] },
			cart: { data: { items: [{ product_id: 5 }] } },
		});
		expect(btn.dataset.state).toBe('added');
		expect(btn.getAttribute('aria-label')).toBe('مشاهده سبد خرید');
		cards.applyState({
			wishlist: { ids: [] }, compare: { ids: [] },
			cart: { data: { items: [] } },
		});
		expect(btn.dataset.state).toBe('idle');
		expect(btn.classList.contains('add-button')).toBe(true);
		expect(btn.getAttribute('aria-label'))
			.toBe('افزودن «الف» به سبد خرید');
		cards.destroy();
	});
});
