/**
 * Phase 6 builder A (JS-P6-T03/T04/T05/T10): Store optimistic
 * toggle + rollback, nonce recovery (toggle resync, cart same
 * idempotency key), legacy migration once, catalog adapter.
 */
import { describe, expect, it, vi } from 'vitest';
import { createStore, planLegacyMigration } from
	'../../wp-content/themes/jaamstore/assets/js/store.js';
import { buildCatalogUrl } from
	'../../wp-content/themes/jaamstore/assets/js/catalog-client.js';

const jsonResponse = (status, payload, headers = {}) => ({
	ok: status >= 200 && status < 300,
	status,
	headers: { get: (name) => headers[name] ?? null },
	json: async () => payload,
});
const stateData = (over = {}) => ({
	data: {
		wishlist_ids: [], compare_ids: [],
		cart: { items: [], count: 0, subtotal_toman: 0,
			discount_toman: 0, total_toman: 0, coupon: null },
		nonce: 'fresh-nonce', ...over,
	},
});
const errorPayload = (code) => ({
	error: { code, message_fa: 'پیام خطا', request_id: 'r1' },
});
const memoryStorage = (seed = {}) => {
	const map = new Map(Object.entries(seed));
	return {
		getItem: (k) => map.get(k) ?? null,
		setItem: (k, v) => map.set(k, String(v)),
		removeItem: (k) => map.delete(k),
		map,
	};
};

describe('store toggle', () => {
	it('optimistic, rolls back exactly on error, toasts retry', async () => {
		const toast = { show: vi.fn() };
		const fetchImpl = vi.fn(async () => jsonResponse(422,
			errorPayload('limit_exceeded')));
		const store = createStore({
			fetch: fetchImpl, toast, storage: memoryStorage(),
			restBase: '/wp-json/jaamstore/v1',
		});
		const promise = store.toggleCompare(7);
		expect(store.state.compare.ids).toEqual([7]); // optimistic
		await expect(promise).rejects.toThrow();
		expect(store.state.compare.ids).toEqual([]); // rollback
		expect(toast.show).toHaveBeenCalledWith('پیام خطا',
			expect.objectContaining({ type: 'error' }));
	});

	it('nonce_expired toggle resyncs instead of blind retry', async () => {
		const calls = [];
		const fetchImpl = vi.fn(async (url) => {
			calls.push(url);
			if (url.endsWith('/state/compare/toggle')) {
				return jsonResponse(403, errorPayload('nonce_expired'));
			}
			// Server already has the intent applied.
			return jsonResponse(200, stateData({ compare_ids: [7] }));
		});
		const store = createStore({
			fetch: fetchImpl, storage: memoryStorage(),
			restBase: '/wp-json/jaamstore/v1', nonce: 'stale',
		});
		await store.toggleCompare(7);
		expect(calls.filter((u) => u.includes('toggle'))).toHaveLength(1);
		expect(store.state.compare.ids).toEqual([7]);
		expect(store.nonce).toBe('fresh-nonce');
	});

	it('double click while pending is ignored', async () => {
		let release;
		const fetchImpl = vi.fn(() => new Promise((resolve) => {
			release = () => resolve(jsonResponse(200,
				{ data: { product_id: 3, ids: [3], active: true } }));
		}));
		const store = createStore({
			fetch: fetchImpl, storage: memoryStorage(),
			restBase: '/wp-json/jaamstore/v1',
		});
		const first = store.toggleWishlist(3);
		await store.toggleWishlist(3);
		release();
		await first;
		expect(fetchImpl).toHaveBeenCalledTimes(1);
	});
});

describe('store cart', () => {
	it('not optimistic; nonce recovery retries once, same key', async () => {
		const keys = [];
		let adds = 0;
		const fetchImpl = vi.fn(async (url, options) => {
			if (url.endsWith('/cart/add')) {
				keys.push(options.headers['Idempotency-Key']);
				adds += 1;
				if (adds === 1) {
					return jsonResponse(403, errorPayload('nonce_expired'));
				}
				return jsonResponse(200, { data: {
					items: [], count: 1, subtotal_toman: 10,
					discount_toman: 0, total_toman: 10, coupon: null,
				} });
			}
			return jsonResponse(200, stateData());
		});
		const store = createStore({
			fetch: fetchImpl, storage: memoryStorage(),
			restBase: '/wp-json/jaamstore/v1',
		});
		const promise = store.addToCart({ productId: 5 });
		expect(store.state.cart.data.count).toBe(0); // not optimistic
		await promise;
		expect(store.state.cart.data.count).toBe(1);
		expect(keys).toHaveLength(2);
		expect(keys[0]).toBe(keys[1]);
		expect(keys[0]).toMatch(/^[0-9a-f-]{36}$/);
	});
});

describe('legacy migration', () => {
	it('plans merged capped items and migrates once', async () => {
		expect(planLegacyMigration([
			{ id: 5, qty: 30 }, { id: 5, qty: 1 }, { id: 0, qty: 1 },
		])).toEqual([{ product_id: 5, variation_id: null, quantity: 20 }]);
		const storage = memoryStorage({
			jaam_cart: JSON.stringify([{ id: 5, qty: 2 }, { id: 9, qty: 1 }]),
		});
		const adds = [];
		const fetchImpl = vi.fn(async (url, options) => {
			if (url.endsWith('/cart/add')) {
				adds.push(JSON.parse(options.body));
				return jsonResponse(200, { data: {
					items: [], count: adds.length, subtotal_toman: 0,
					discount_toman: 0, total_toman: 0, coupon: null,
				} });
			}
			return jsonResponse(200, stateData());
		});
		const store = createStore({
			fetch: fetchImpl, storage,
			restBase: '/wp-json/jaamstore/v1',
		});
		await store.load();
		expect(adds).toHaveLength(2);
		expect(storage.getItem('jaam_cart')).toBeNull();
		await store.load(); // second run adds nothing
		expect(adds).toHaveLength(2);
	});
});

describe('catalog client', () => {
	it('separates search/catalog modes and guards ids combos', () => {
		expect(buildCatalogUrl('/wp-json/jaamstore/v1',
			{ context: 'search', q: 'iphone', limit: 5 }))
			.toContain('context=search');
		expect(() => buildCatalogUrl('/x',
			{ context: 'search', q: 'a', per_page: 24 })).toThrow();
		expect(() => buildCatalogUrl('/x',
			{ context: 'catalog', limit: 5 })).toThrow();
		expect(buildCatalogUrl('/x', { context: 'catalog' }))
			.toContain('per_page=24');
		expect(buildCatalogUrl('/x',
			{ context: 'catalog', ids: [3, 1] })).toContain('ids=3%2C1');
		expect(() => buildCatalogUrl('/x',
			{ context: 'catalog', ids: [3], q: 'x' })).toThrow();
		expect(() => buildCatalogUrl('/x',
			{ context: 'catalog', per_page: 12 })).toThrow();
	});
});
