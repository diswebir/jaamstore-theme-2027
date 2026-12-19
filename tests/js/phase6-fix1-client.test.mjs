/**
 * Phase 6 fix round 1 — client items 1-7 (audit round 1
 * synthesis). Targeted proofs: honest JS budget (auto Store
 * charged, lazy chunks budgeted, fixed session ceilings),
 * one REST client, Store races (delta rollback + per-slice
 * seq), compare/tray/picker focus contracts, orders UI
 * locks/aria, SEO ?ver=/robots/badge, no hard-coded REST.
 */
import { describe, expect, it, vi } from 'vitest';
import { readFileSync, readdirSync } from 'node:fs';
import { gzipSync } from 'node:zlib';
import { join, posix } from 'node:path';
import { minifyJsChecked } from '../../scripts/js-minify-measure.mjs';
import { createStore, unifyStore } from
	'../../wp-content/themes/jaamstore/assets/js/store.js';
import { subscribeStore } from
	'../../wp-content/themes/jaamstore/assets/js/compare-store.js';
import { checkArchitecture } from
	'../../scripts/check-architecture.mjs';
import { boardCategorySlug, suggestionParams } from
	'../../wp-content/themes/jaamstore/assets/js/compare-picker.js';

const root = process.cwd();
const theme = 'wp-content/themes/jaamstore';
const read = (p) => readFileSync(join(root, p), 'utf8');
const js = (name) => read(`${theme}/assets/js/${name}`);
const enqueue = read(`${theme}/inc/Setup/Enqueue.php`);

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
const deferred = () => {
	let resolve; let reject;
	const promise = new Promise((res, rej) => { resolve = res; reject = rej; });
	return { promise, resolve, reject };
};
const flush = async () => {
	for (let i = 0; i < 8; i += 1) await new Promise((r) => setTimeout(r, 0));
};

/* ---------- Item 1: honest budget ---------- */
describe('item 1: JS budget honesty', () => {
	const sizeCache = new Map();
	const size = (rel) => {
		if (!sizeCache.has(rel)) {
			sizeCache.set(rel, gzipSync(Buffer.from(
				minifyJsChecked(read(`${theme}/${rel}`), rel)),
			{ level: 9 }).length);
		}
		return sizeCache.get(rel);
	};
	const graph = (entry, dynamic = false) => {
		const seen = new Set(); const queue = [entry];
		while (queue.length) {
			const file = queue.pop();
			if (seen.has(file)) continue;
			seen.add(file);
			const src = read(`${theme}/${file}`)
				.replace(/\/\*[\s\S]*?\*\//g, '');
			const re = dynamic
				? /(?:from\s*|import\s*\(\s*)'(\.[^']+)'/g
				: /(?:^|\n)\s*(?:import|export)\s+(?:[^'";]*?\sfrom\s*)?'(\.[^']+)'/g;
			for (const m of src.matchAll(re)) {
				const spec = m[1].split('?')[0];
				queue.push(posix.normalize(
					posix.join(posix.dirname(file), spec)));
			}
		}
		return [...seen];
	};
	const sum = (files) => [...new Set(files)]
		.reduce((acc, f) => acc + size(f), 0);
	// Route entries mirror Enqueue::routeScripts (asserted).
	// Fix round 2 item 8: tray auto-loads on tray routes so
	// it charges the route cap; modal/megamenu/search are
	// intent-lazy. Session ceilings are the fixed ADR-033
	// numbers in README §7.
	const routes = {
		home: { cap: 20480, entries: ['main', 'hero-slider',
			'product-card', 'sliders'], state: true, tray: true,
			lazy: ['header-search', 'megamenu', 'ui/modal'],
			ceiling: 28980 },
		archive: { cap: 22528, entries: ['main',
			'archive-filters', 'product-card'], state: true, tray: true,
			lazy: ['header-search', 'megamenu', 'ui/modal',
				'archive-render'], ceiling: 34816 },
		single: { cap: 22528, entries: ['main',
			'variation-picker', 'gallery', 'sticky-buy',
			'reviews', 'product-card'], state: true, tray: false,
			lazy: ['header-search', 'megamenu', 'ui/modal'],
			ceiling: 30464 },
		daily: { cap: 22528, entries: ['main', 'daily-price'],
			state: true, tray: true,
			lazy: ['header-search', 'megamenu', 'ui/modal'],
			ceiling: 30928 },
		compare: { cap: 20480, entries: ['main', 'compare'],
			state: true, tray: false,
			lazy: ['header-search', 'megamenu', 'ui/modal', 'compare-picker'],
			ceiling: 29680 },
		orders: { cap: 20480, entries: ['main', 'orders'],
			state: true, tray: false,
			lazy: ['header-search', 'megamenu', 'ui/modal'],
			ceiling: 26980 },
		content: { cap: 17408, entries: ['main'], state: false, tray: false,
			lazy: ['header-search', 'megamenu', 'ui/modal'],
			ceiling: 23908 },
	};
	const lazyBudgets = {
		'header-search': 4600, megamenu: 1900,
		'archive-render': 4100, 'compare-tray': 1900,
		'compare-picker': 3000, 'ui/modal': 2400,
	};

	it('route first-load incl. auto Store fits unchanged caps', () => {
		// Caps in Enqueue are the README §7 caps, never raised.
		expect(enqueue).toContain("'home' => 20480, 'shop' => 22528");
		expect(enqueue).toContain("public const AUTO_CHUNKS = ['assets/js/store.js']");
		for (const [route, cfg] of Object.entries(routes)) {
			const files = cfg.entries.flatMap(
				(e) => graph(`assets/js/${e}.js`));
			const firstLoad = sum(files)
				+ (cfg.state ? size('assets/js/store.js') : 0)
				+ (cfg.tray ? size('assets/js/compare-tray.js') : 0);
			expect(firstLoad, `${route} first-load`).toBeLessThanOrEqual(cfg.cap);
			const session = firstLoad + cfg.lazy.reduce(
				(acc, name) => acc + size(`assets/js/${name}.js`), 0);
			expect(session, `${route} session`).toBeLessThanOrEqual(cfg.ceiling);
		}
	});

	it('every lazy chunk has a hard budget in Enqueue + test', () => {
		for (const [name, budget] of Object.entries(lazyBudgets)) {
			expect(enqueue).toContain(
				`'assets/js/${name}.js' => ${budget}`);
			expect(size(`assets/js/${name}.js`), name)
				.toBeLessThanOrEqual(budget);
		}
		// No unbudgeted dynamic chunk in the front graph.
		const dynamic = new Set();
		for (const name of readdirSync(join(root, theme, 'assets/js'))) {
			if (!name.endsWith('.js') || name.startsWith('admin-')) continue;
			const src = js(name).replace(/\/\*[\s\S]*?\*\//g, '');
			for (const m of src.matchAll(/import\s*\(\s*'(\.[^']+)'/g)) {
				dynamic.add(m[1].split('?')[0].split('/').pop()
					.replace('.js', ''));
			}
		}
		for (const chunk of dynamic) {
			expect(chunk === 'store' || chunk === 'modal'
				|| chunk in lazyBudgets, `dynamic ${chunk}`).toBe(true);
		}
	});

	it('stateless routes: no idle auto-load, tray shell gated', () => {
		const main = js('main.js');
		expect(main).not.toContain('requestIdleCallback');
		expect(main).toContain('if (jaamConfig.stateRoute) ensureLoaded()');
		expect(read(`${theme}/footer.php`)).toContain('ClientConfig::isTrayRoute()');
		// 80px footer space only while the tray is visible.
		expect(read(`${theme}/assets/css/navigation.css`))
			.toContain('body:has(.compare-tray:not([hidden])) .footer');
		// Picker is not a compare first-load entry anymore.
		expect(enqueue).toContain("'compare' => ['compare']");
	});
});

/* ---------- Items 2/3: one client + races ---------- */
describe('items 2/3: one REST client, Store races', () => {
	it('orders.js has no own fetch/nonce/REST path', () => {
		const orders = js('orders.js');
		expect(orders).not.toContain('fetch(');
		expect(orders).not.toContain('wp-json');
		expect(orders).not.toContain('data-nonce');
		expect(orders).toContain('window.jaamStore');
		expect(orders).toContain('store.api(');
		expect(orders).toContain('store.updateCartItem(');
		expect(orders).toContain('store.toggleWishlist(');
	});

	it('api() recovers nonce once with the same idempotency key', async () => {
		const calls = [];
		let ordersCalls = 0;
		const fetchImpl = vi.fn(async (url, opts) => {
			calls.push([url, opts]);
			if (url.endsWith('/orders')) {
				ordersCalls += 1;
				if (ordersCalls === 1) {
					return jsonResponse(403, { error: {
						code: 'nonce_expired', message_fa: 'x' } });
				}
				return jsonResponse(200, { data: { code: 'JM1' } });
			}
			return jsonResponse(200, { data: {
				wishlist_ids: [], compare_ids: [],
				cart: { items: [], count: 0 }, nonce: 'fresh' } });
		});
		const store = unifyStore(createStore({
			fetch: fetchImpl, storage: memoryStorage(),
			restBase: '/r', nonce: 'stale',
		}));
		await expect(store.api('/orders', {
			method: 'POST', body: {}, key: 'key-1',
		})).resolves.toEqual({ code: 'JM1' });
		const keys = calls.filter(([u]) => u.endsWith('/orders'))
			.map(([, o]) => o.headers['Idempotency-Key']);
		expect(keys).toEqual(['key-1', 'key-1']);
	});

	it('state is a frozen snapshot; toggle shapes are uniform', async () => {
		const fetchImpl = vi.fn(async () => jsonResponse(200,
			{ data: { ids: [7] } }));
		const store = unifyStore(createStore({
			fetch: fetchImpl, storage: memoryStorage(), restBase: '/r',
		}));
		await expect(store.toggleWishlist(7))
			.resolves.toEqual({ active: true, ids: [7] });
		await expect(store.toggleFavorite(7))
			.resolves.toEqual({ active: true, ids: [7] });
		const snap = store.getState();
		expect(Object.isFrozen(snap)).toBe(true);
		expect(() => { snap.wishlist.ids.push(999); }).toThrow();
		expect(store.getState().wishlist.ids).toEqual([7]);
		expect(() => createStore({ storage: memoryStorage() }))
			.toThrow(/restBase/);
	});

	it('delta rollback: concurrent success survives a failure', async () => {
		const pending = new Map();
		const fetchImpl = vi.fn((url, opts) => {
			const id = JSON.parse(opts.body).product_id;
			const d = deferred();
			pending.set(id, d);
			return d.promise;
		});
		const store = createStore({
			fetch: fetchImpl, storage: memoryStorage(), restBase: '/r',
			toast: { show: vi.fn() },
		});
		const a = store.toggleCompare(1);
		const b = store.toggleCompare(2);
		pending.get(2).resolve(jsonResponse(200, { data: { ids: [1, 2] } }));
		await b;
		pending.get(1).resolve(jsonResponse(500, { error: {
			code: 'internal', message_fa: 'x' } }));
		await expect(a).rejects.toBeTruthy();
		expect(store.getState().compare.ids).toEqual([2]);
	});

	it('clear failure after a toggle does not resurrect', async () => {
		const calls = [];
		const fetchImpl = vi.fn((url) => {
			const d = deferred();
			calls.push([url, d]);
			return d.promise;
		});
		const store = createStore({
			fetch: fetchImpl, storage: memoryStorage(), restBase: '/r',
			toast: { show: vi.fn() },
		});
		// Seed [1] through a toggle.
		const seed = store.toggleCompare(1);
		calls[0][1].resolve(jsonResponse(200, { data: { ids: [1] } }));
		await seed;
		const clearing = store.clearCompare();
		const toggling = store.toggleCompare(2);
		calls[2][1].resolve(jsonResponse(200, { data: { ids: [2] } }));
		await toggling;
		calls[1][1].resolve(jsonResponse(500, { error: {
			code: 'internal', message_fa: 'x' } }));
		await expect(clearing).rejects.toBeTruthy();
		expect(store.getState().compare.ids).toEqual([2]);
	});

	it('stale load and stale cart responses never win', async () => {
		const calls = [];
		const fetchImpl = vi.fn((url) => {
			const d = deferred();
			calls.push([url, d]);
			return d.promise;
		});
		const store = createStore({
			fetch: fetchImpl, storage: memoryStorage(), restBase: '/r',
			toast: { show: vi.fn() },
		});
		const loading = store.load();
		const toggling = store.toggleWishlist(5);
		calls[1][1].resolve(jsonResponse(200, { data: { ids: [5] } }));
		await toggling;
		calls[0][1].resolve(jsonResponse(200, { data: {
			wishlist_ids: [], compare_ids: [],
			cart: { items: [], count: 0 } } }));
		await loading;
		expect(store.getState().wishlist.ids).toEqual([5]);
		expect(store.getState().loaded).toBe(true);
		expect(store.getState().wishlist.status).toBe('idle');
		// Cart: older response landing last is ignored.
		const cart1 = store.addToCart({ productId: 1 });
		const cart2 = store.addToCart({ productId: 2 });
		const cartData = (count) => ({ data: {
			items: [], count, subtotal_toman: 0, discount_toman: 0,
			total_toman: 0, coupon: null } });
		calls[3][1].resolve(jsonResponse(200, cartData(2)));
		await cart2;
		calls[2][1].resolve(jsonResponse(200, cartData(1)));
		await cart1;
		expect(store.getState().cart.data.count).toBe(2);
	});

	it('cart manual retry reuses the same idempotency key', async () => {
		const keys = [];
		let toastAction = null;
		const fetchImpl = vi.fn(async (url, opts) => {
			keys.push(opts.headers['Idempotency-Key']);
			if (keys.length === 1) throw new Error('offline');
			return jsonResponse(200, { data: {
				items: [], count: 1, subtotal_toman: 0,
				discount_toman: 0, total_toman: 0, coupon: null } });
		});
		const store = createStore({
			fetch: fetchImpl, storage: memoryStorage(), restBase: '/r',
			toast: { show: (msg, opts) => { toastAction = opts.action; } },
		});
		await expect(store.addToCart({ productId: 3 })).rejects.toBeTruthy();
		await toastAction.onClick();
		expect(keys).toHaveLength(2);
		expect(keys[0]).toBe(keys[1]);
	});

	it('subscribeStore notifies exactly once per emit', () => {
		const subs = [];
		const store = {
			subscribe: (fn) => { subs.push(fn); return () => {}; },
		};
		const win = { addEventListener: vi.fn(),
			removeEventListener: vi.fn() };
		const onState = vi.fn();
		subscribeStore(store, onState, win);
		expect(win.addEventListener).not.toHaveBeenCalled();
		subs.forEach((fn) => fn({ compare: { ids: [1] } }));
		expect(onState).toHaveBeenCalledTimes(1);
	});

	it('first intent queues on the proxy; card has no 2nd retry', () => {
		const main = js('main.js');
		expect(main).toContain('const queued = (method)');
		expect(main).toContain("'pointerdown', 'focusin', 'keydown', 'click'");
		expect(js('product-card.js')).not.toContain('refreshState()');
	});
});

/* ---------- Items 4/5: compare + orders UI contracts ---------- */
describe('items 4/5: compare and orders UI', () => {
	it('rebuild preserves UI state and queues latest ids', () => {
		const compare = js('compare.js');
		expect(compare).toContain('captureUi');
		expect(compare).toContain('restoreUi(ui)');
		expect(compare).toContain('queuedIds = ids');
		expect(compare).not.toContain('if (rebuilding) return false');
	});

	it('tray: mobile single remove, named fallback, focus kept', () => {
		const tray = js('compare-tray.js');
		expect(tray).not.toContain("from './compare-store");
		expect(tray).toContain('محصول حذف‌شده');
		expect(tray).toContain('focusId');
		const nav = read(`${theme}/assets/css/navigation.css`);
		expect(nav).toContain('body:has(.compare-tray:not([hidden]))');
		expect(nav).not.toMatch(/\.tray-products \{\s*display: none;/);
	});

	it('picker focus + aria-busy ownership', () => {
		const picker = js('compare-picker.js');
		expect(picker).toContain('focusItem');
		expect(picker).toContain('if (controller === mine)');
		expect(picker).toContain('searchEl?.focus?.()');
		expect(picker).toContain('انتخاب‌شده');
	});

	it('compare table semantics in template', () => {
		const tpl = read(`${theme}/page-templates/template-compare.php`);
		for (const role of ['role="table"', 'role="row"',
			'role="columnheader"', 'role="rowheader"', 'role="cell"']) {
			expect(tpl).toContain(role);
		}
	});

	it('orders UI: locks, quote seq, aria/focus, trace, wishlist', () => {
		const orders = js('orders.js');
		expect(orders).toContain('busy.has(removeId)'); // no dbl toggle
		expect(orders).toContain('data-wish-remove'); // deleted removable
		expect(orders).toContain('quoteSeq');
		expect(orders).toContain('quoteController.abort()');
		expect(orders).toContain("setAttribute('aria-invalid', 'true')");
		expect(orders).toContain('firstInvalid.focus()');
		expect(orders).toContain("box.setAttribute('aria-live', 'polite')");
		expect(orders).toContain('box.focus()');
		expect(orders).toContain('tracePending');
		expect(orders).toContain('esc(data.status_label)');
		expect(orders).toContain('Promise.all(chunks.map');
		const css = read(`${theme}/assets/css/orders.css`);
		expect(css).toContain('.wishlist-grid');
		expect(css).toContain('.wishlist-card');
	});
});

/* ---------- Items 6/7: SEO + architecture ---------- */
describe('items 6/7: SEO and client architecture', () => {
	it('every ?ver= in the JS graph equals the asset version', () => {
		const version = read(`${theme}/style.css`)
			.match(/^Version:\s*(\S+)/m)[1];
		const walk = (dir) => readdirSync(join(root, dir),
			{ withFileTypes: true }).flatMap((e) => (e.isDirectory()
			? walk(`${dir}/${e.name}`)
			: e.name.endsWith('.js') ? [`${dir}/${e.name}`] : []));
		for (const file of walk(`${theme}/assets/js`)) {
			for (const m of read(file).matchAll(/\?ver=([^'")\s]+)/g)) {
				expect(m[1], file).toBe(version);
			}
		}
		expect(read('scripts/sync-asset-version.mjs'))
			.toContain('graphTexts');
	});

	it('state pages noindex; compare canonical bare; badge renders', () => {
		const clientConfig = read(`${theme}/inc/Setup/ClientConfig.php`);
		expect(clientConfig).toContain('function robots');
		expect(enqueue).toContain("add_filter('wp_robots'");
		expect(clientConfig).toContain('template-compare.php');
		expect(clientConfig).toContain('template-wishlist.php');
		expect(clientConfig).toContain('template-tracing.php');
		expect(read(`${theme}/page-templates/template-compare.php`))
			.toContain('get_canonical_url');
		const header = read(
			`${theme}/template-parts/navigation/header-actions.php`);
		expect(header).toContain('data-jaam-badge="wishlist"');
		expect(header).not.toContain('if ($jaam_wishlist_count > 0)');
	});

	it('no hard-coded /wp-json in JS; config is server-injected', () => {
		const walk = (dir) => readdirSync(join(root, dir),
			{ withFileTypes: true }).flatMap((e) => (e.isDirectory()
			? walk(`${dir}/${e.name}`)
			: e.name.endsWith('.js') ? [`${dir}/${e.name}`] : []));
		for (const file of walk(`${theme}/assets/js`)) {
			expect(read(file), file).not.toContain('/wp-json/');
		}
		expect(enqueue).toContain('window.jaamConfig');
		expect(read(`${theme}/inc/Setup/ClientConfig.php`)).toContain('function clientConfig');
		expect(js('main.js')).toContain('window.jaamConfig');
		expect(js('store.js')).toContain('restBase required');
	});

	it('client import graph is acyclic (architecture guard)', () => {
		const failures = checkArchitecture()
			.filter((f) => f.includes('JS import cycle'));
		expect(failures).toEqual([]);
	});
});

/* ---------- Integration: picker same-category (item 18) ---------- */
describe('integration: picker consumes server category_slug', () => {
	it('suggestion params carry category only with a slug', () => {
		expect(suggestionParams('mobile')).toMatchObject(
			{ context: 'catalog', category: 'mobile', in_stock: 1 });
		expect(suggestionParams()).not.toHaveProperty('category');
		expect(suggestionParams('')).not.toHaveProperty('category');
	});

	it('board slug is read from the server-rendered attribute', () => {
		const doc = { querySelector: (sel) => (sel === '[data-category-slug]'
			? { dataset: { categorySlug: 'mobile' } } : null) };
		expect(boardCategorySlug(doc)).toBe('mobile');
		expect(boardCategorySlug({ querySelector: () => null })).toBe('');
		expect(boardCategorySlug(null)).toBe('');
	});

	it('template emits category_slug; picker defaults to it, manual wins', () => {
		const tpl = read(`${theme}/page-templates/template-compare.php`);
		expect(tpl).toContain("['category_slug']");
		expect(tpl).toContain('data-category-slug=');
		const picker = js('compare-picker.js');
		expect(picker).toContain('boardCategorySlug(doc)');
		expect(picker).toContain('categoryTouched');
		expect(picker).toContain('suggestionParams(slug)');
	});
});
