// Phase 5 builder D: variation state mirror, buy pending/nonce
// recovery, sticky visibility, daily-price filter/sort (05/04).
import { describe, expect, it, vi } from 'vitest';
import {
	computeState, optionStates, initVariationPicker, formatToman,
} from '../../wp-content/themes/jaamstore/assets/js/variation-picker.js';
import { shouldShowSticky } from '../../wp-content/themes/jaamstore/assets/js/sticky-buy.js';
import {
	filterRows, normalizeFa, priceLabel,
} from '../../wp-content/themes/jaamstore/assets/js/daily-price.js';

const payload = {
	inquiry: false,
	groups: [
		{ key: 'pa_color', label: 'رنگ', options: [
			{ value: 'black', label: 'مشکی' }, { value: 'red', label: 'قرمز' }] },
		{ key: 'pa_storage', label: 'حافظه', options: [
			{ value: '128', label: '۱۲۸' }, { value: '256', label: '۲۵۶' }] },
	],
	variations: [
		{ id: 11, attributes: { pa_color: 'black', pa_storage: '128' },
			price_toman: 1000, regular_price_toman: 1200, in_stock: true,
			purchasable: true, enabled: true, sku: 'A-128', image: null },
		{ id: 12, attributes: { pa_color: 'black', pa_storage: '256' },
			price_toman: 2000, regular_price_toman: 2000, in_stock: false,
			purchasable: true, enabled: true, sku: 'A-256', image: null },
	],
};

describe('variation state mirror', () => {
	it('five states, buy only when matched', () => {
		expect(computeState(payload, {}).status).toBe('none');
		expect(computeState(payload, { pa_color: 'black' }).status).toBe('partial');
		const matched = computeState(payload, { pa_color: 'black', pa_storage: '128' });
		expect(matched.status).toBe('matched');
		expect(matched.canBuy).toBe(true);
		expect(matched.variationId).toBe(11);
		const out = computeState(payload, { pa_color: 'black', pa_storage: '256' });
		expect(out.status).toBe('unavailable');
		expect(out.canBuy).toBe(false);
		expect(computeState(payload,
			{ pa_color: 'red', pa_storage: '128' }).status).toBe('invalid');
	});
	it('inquiry never buys or prices', () => {
		const s = computeState({ ...payload, inquiry: true },
			{ pa_color: 'black', pa_storage: '128' });
		expect(s.status).toBe('inquiry');
		expect(s.canBuy).toBe(false);
		expect(s.priceToman).toBeNull();
	});
	it('option states grey incompatible, label unavailable', () => {
		const states = optionStates(payload, { pa_color: 'black' });
		expect(states.pa_color.red).toBe('incompatible');
		expect(states.pa_storage['128']).toBe('available');
		expect(states.pa_storage['256']).toBe('unavailable');
	});
	it('simple product twin', () => {
		const s = computeState({ groups: [], variations: [], inquiry: false,
			simple: { price_toman: 500, in_stock: true, purchasable: true } }, {});
		expect(s.status).toBe('matched');
		expect(s.canBuy).toBe(true);
	});
	it('formatToman fa digits', () => {
		expect(formatToman(1000)).toContain('تومان');
		expect(formatToman(0)).toBe('');
		expect(formatToman(null)).toBe('');
	});
});

describe('sticky visibility', () => {
	it('only when buy box and footer are both out of view', () => {
		expect(shouldShowSticky({ buyBoxVisible: false, footerVisible: false })).toBe(true);
		expect(shouldShowSticky({ buyBoxVisible: true, footerVisible: false })).toBe(false);
		expect(shouldShowSticky({ buyBoxVisible: false, footerVisible: true })).toBe(false);
	});
});

describe('daily price filter/sort', () => {
	const rows = [
		{ id: 1, title: 'آیفون ۱۷', brand: 'اپل', storage: '۲۵۶', ram: '۸',
			price_state: 'priced', price_toman: 3000, price_min: 3000 },
		{ id: 2, title: 'گلکسی A57', brand: 'سامسونگ', storage: '۱۲۸', ram: '۸',
			price_state: 'inquiry', price_toman: null, price_min: null, is_inquiry: true },
		{ id: 3, title: 'ردمی نوت', brand: 'شیائومی', storage: '۱۲۸', ram: '۶',
			price_state: 'range', price_toman: null, price_min: 1000, price_max: 1500 },
	];
	it('search normalizes fa digits and brand filters', () => {
		expect(normalizeFa('آیفون ۱۷')).toContain('17');
		expect(filterRows(rows, { q: '17' }).map((r) => r.id)).toEqual([1]);
		expect(filterRows(rows, { brand: 'سامسونگ' }).map((r) => r.id)).toEqual([2]);
	});
	it('price sort puts inquiry last both ways', () => {
		expect(filterRows(rows, { sort: 'price-asc' }).map((r) => r.id))
			.toEqual([3, 1, 2]);
		expect(filterRows(rows, { sort: 'price-desc' }).map((r) => r.id))
			.toEqual([1, 3, 2]);
	});
	it('labels', () => {
		expect(priceLabel(rows[1])).toBe('استعلام قیمت');
		expect(priceLabel(rows[2])).toContain('تا');
	});
});

// Minimal fake DOM for the buy flow (mock server, T24).
class El {
	constructor(tag = 'div') {
		this.tagName = tag.toUpperCase(); this.children = [];
		this.dataset = {}; this._attrs = {}; this._listeners = {};
		this._classes = new Set(); this.textContent = ''; this.disabled = false;
		this.value = ''; this.classList = {
			add: (...n) => n.forEach((x) => this._classes.add(x)),
			remove: (...n) => n.forEach((x) => this._classes.delete(x)),
			contains: (n) => this._classes.has(n),
			toggle: (n, f) => { f ? this._classes.add(n) : this._classes.delete(n); },
		};
	}
	append(...kids) { kids.forEach((k) => this.children.push(k)); return this; }
	setAttribute(k, v) { this._attrs[k] = String(v); }
	getAttribute(k) { return this._attrs[k] ?? null; }
	removeAttribute(k) { delete this._attrs[k]; }
	addEventListener(t, fn) { (this._listeners[t] ??= []).push(fn); }
	matches(sel) {
		if (sel.startsWith('.')) return this._classes.has(sel.slice(1));
		const m = sel.match(/^\[([\w-]+)(?:="([^"]*)")?\]$/);
		if (m) {
			const key = m[1].replace(/^data-/, '')
				.replace(/-([a-z])/g, (_, c) => c.toUpperCase());
			if (m[2] === undefined) return key in this.dataset || m[1] in this._attrs;
			return String(this.dataset[key] ?? this._attrs[m[1]]) === m[2];
		}
		const name = sel.match(/^\[name="([^"]*)"\]$/);
		if (name) return this._attrs.name === name[1];
		return this.tagName === sel.toUpperCase();
	}
	querySelectorAll(sel) {
		const out = [];
		const walk = (el) => el.children.forEach((c) => {
			if (c.matches(sel)) out.push(c);
			walk(c);
		});
		walk(this);
		return out;
	}
	querySelector(sel) { return this.querySelectorAll(sel)[0] ?? null; }
	focus() {}
	scrollIntoView() {}
}

function buyFixture(fetchFn) {
	const root = new El('article');
	root.ownerDocument = { querySelector: () => null };
	root.dataset.selection = JSON.stringify({ pa_color: 'black', pa_storage: '128' });
	const island = new El('script');
	island.dataset.jaamVariationData = '';
	island.textContent = JSON.stringify(payload);
	const form = new El('form');
	form.dataset.jaamBuyForm = '';
	form.dataset.endpoint = 'https://shop.test/wp-json/jaamstore/v1/cart/add';
	form.dataset.stateEndpoint = 'https://shop.test/wp-json/jaamstore/v1/state';
	form.dataset.nonce = 'old-nonce';
	form.dataset.productId = '99';
	form.submit = vi.fn();
	const qty = new El('input'); qty._attrs.name = 'quantity'; qty.value = '2';
	const varInput = new El('input'); varInput._attrs.name = 'variation_id';
	form.append(qty, varInput);
	const price = new El('p'); price.dataset.jaamPrice = '';
	const stickyPrice = new El('p'); stickyPrice.dataset.jaamPrice = '';
	const buy = new El('button'); buy.dataset.jaamBuy = '';
	const stickyBuy = new El('button'); stickyBuy.dataset.jaamBuy = '';
	root.append(island, form, price, stickyPrice, buy, stickyBuy);
	const toast = { show: vi.fn() };
	const picker = initVariationPicker(root, { fetchFn, toast });
	return { root, form, buy, stickyBuy, price, stickyPrice, toast, picker };
}

describe('buy flow (mock server)', () => {
	it('sends governing body only, no price', async () => {
		const fetchFn = vi.fn(async () => ({
			ok: true, status: 200, json: async () => ({ ok: true }),
			headers: { get: () => null },
		}));
		const f = buyFixture(fetchFn);
		await f.picker.addToCart();
		const body = JSON.parse(fetchFn.mock.calls[0][1].body);
		expect(body).toEqual({
			product_id: 99, quantity: 2, variation_id: 11,
			attributes: {
				attribute_pa_color: 'black',
				attribute_pa_storage: '128',
			},
		});
		expect(body).not.toHaveProperty('price');
		expect(body).not.toHaveProperty('price_toman');
		expect(f.buy.disabled).toBe(false);
	});
	it('nonce_expired recovers once with same idempotency key', async () => {
		const calls = [];
		const fetchFn = vi.fn(async (url, opts) => {
			calls.push([url, opts]);
			if (calls.length === 1) {
				return { ok: false, status: 403,
					json: async () => ({ code: 'nonce_expired' }),
					headers: { get: () => null } };
			}
			if (url.includes('/state')) {
				return { ok: true, status: 200, json: async () => ({}),
					headers: { get: () => 'fresh-nonce' } };
			}
			return { ok: true, status: 200, json: async () => ({ ok: true }),
				headers: { get: () => null } };
		});
		const f = buyFixture(fetchFn);
		await f.picker.addToCart();
		expect(calls).toHaveLength(3);
		expect(calls[1][1].headers).toBeUndefined();
		expect(calls[2][1].headers['X-WP-Nonce']).toBe('fresh-nonce');
		expect(calls[0][1].headers['Idempotency-Key'])
			.toBe(calls[2][1].headers['Idempotency-Key']);
	});
	it('fresh server price updates buy box and sticky, error rolls back', async () => {
		const fetchFn = vi.fn(async () => ({
			ok: false, status: 409,
			json: async () => ({ code: 'price_changed',
				details: { price_toman: 1500 } }),
			headers: { get: () => null },
		}));
		const f = buyFixture(fetchFn);
		await f.picker.addToCart();
		expect(f.price.textContent).toContain('تومان');
		expect(f.price.textContent).toBe(f.stickyPrice.textContent);
		expect(f.buy.disabled).toBe(false);
		expect(f.stickyBuy.disabled).toBe(false);
		expect(f.toast.show).toHaveBeenCalledWith(
			expect.stringContaining('تغییر'), { type: 'error' });
	});
	it('offline rolls pending back', async () => {
		const fetchFn = vi.fn(async () => { throw new Error('offline'); });
		const f = buyFixture(fetchFn);
		await f.picker.addToCart();
		expect(f.buy.disabled).toBe(false);
		expect(f.toast.show).toHaveBeenCalledWith(
			expect.stringContaining('قطع'), { type: 'error' });
	});
});
