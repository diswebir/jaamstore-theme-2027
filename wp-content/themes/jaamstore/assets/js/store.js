/**
 * Client Store (JS-P6-T03/T04/T05; plan 06/01 §2/§3).
 * Exactly three slices — wishlist ids, compare ids (ordered,
 * max 4), cart (mirror of the server CartDTO; WooCommerce is
 * the only cart truth, nothing cart-shaped is persisted here
 * or in localStorage). Wishlist/compare are optimistic with
 * exact rollback; cart is never optimistic. Every operation
 * carries a sequence number; a late response from an older
 * operation never overwrites newer state.
 *
 * Nonce recovery (§3.3): 403 nonce_expired -> one GET /state
 * with NO nonce (fresh nonce returns in body + X-WP-Nonce),
 * then at most one retry with the SAME Idempotency-Key.
 * Toggles never blind-retry: state is re-read and a fresh
 * toggle is sent only if server state contradicts intent.
 * Offline: optimistic rollback + retry toast, no queue; on
 * 'online' state is re-read from the server. Auth loss
 * (401/403): guest state, account data leaves the UI.
 */

const COMPARE_CAP = 4;
const WISHLIST_CAP = 100;
const LEGACY_KEYS = ['jaam_cart', 'cart', 'jaamstore_cart'];
const MIGRATED_FLAG = 'jaam_cart_migrated_v1';
const FA_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];

export function faNumber(value) {
	return String(value).replace(/[0-9]/g, (d) => FA_DIGITS[Number(d)]);
}

function uuid(random = globalThis.crypto) {
	if (random?.randomUUID) return random.randomUUID();
	const bytes = new Uint8Array(16);
	random.getRandomValues(bytes);
	bytes[6] = (bytes[6] & 0x0f) | 0x40;
	bytes[8] = (bytes[8] & 0x3f) | 0x80;
	const hex = [...bytes].map((b) => b.toString(16).padStart(2, '0')).join('');
	return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}`
		+ `-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

const emptyCart = () => ({
	items: [], count: 0, subtotal_toman: 0, discount_toman: 0,
	total_toman: 0, coupon: null,
});

export function createStore(deps = {}) {
	const fetchImpl = deps.fetch || ((...args) => fetch(...args));
	const toast = deps.toast || null;
	const storage = deps.storage
		|| (typeof localStorage !== 'undefined' ? localStorage : null);
	const restBase = (deps.restBase || '/wp-json/jaamstore/v1')
		.replace(/\/$/, '');
	const loginUrl = deps.loginUrl || '/my-account/';

	const state = {
		wishlist: { ids: [], status: 'idle' },
		compare: { ids: [], status: 'idle' },
		cart: { data: emptyCart(), status: 'idle' },
		loaded: false,
	};
	let nonce = deps.nonce || '';
	let seq = 0;
	const pendingToggles = new Set();
	const listeners = new Set();

	function emit() {
		for (const listener of listeners) listener(state);
	}
	function subscribe(listener) {
		listeners.add(listener);
		return () => listeners.delete(listener);
	}

	async function request(path, { method = 'GET', body, key, noNonce } = {}) {
		const headers = { Accept: 'application/json' };
		if (body !== undefined) headers['Content-Type'] = 'application/json';
		if (!noNonce && nonce) headers['X-WP-Nonce'] = nonce;
		if (key) headers['Idempotency-Key'] = key;
		let response;
		try {
			response = await fetchImpl(`${restBase}${path}`, {
				method, headers, credentials: 'same-origin',
				body: body !== undefined ? JSON.stringify(body) : undefined,
			});
		} catch (cause) {
			const error = new Error('network');
			error.code = 'network_retry';
			error.cause = cause;
			throw error;
		}
		const freshNonce = response.headers?.get?.('X-WP-Nonce');
		if (freshNonce) nonce = freshNonce;
		let payload = null;
		try { payload = await response.json(); } catch { payload = null; }
		if (!response.ok) {
			const error = new Error(payload?.error?.code || 'internal');
			error.code = payload?.error?.code || 'internal';
			error.status = response.status;
			error.messageFa = payload?.error?.message_fa || '';
			error.fields = payload?.error?.fields || null;
			error.details = payload?.error?.details || null;
			throw error;
		}
		if (payload?.data?.nonce) nonce = payload.data.nonce;
		return payload?.data;
	}

	function applyState(data) {
		state.wishlist.ids = [...(data.wishlist_ids || [])];
		state.compare.ids = [...(data.compare_ids || [])];
		state.cart.data = data.cart || emptyCart();
		state.loaded = true;
		emit();
	}

	/** Initial/recovery read: no nonce sent (§3.2/§3.3). */
	async function load() {
		const mySeq = ++seq;
		state.wishlist.status = 'loading';
		state.compare.status = 'loading';
		state.cart.status = 'loading';
		emit();
		try {
			const data = await request('/state', { noNonce: true });
			if (mySeq < seq) return state; // newer op already landed
			applyState(data);
			state.wishlist.status = 'idle';
			state.compare.status = 'idle';
			state.cart.status = 'idle';
			emit();
			await migrateLegacyCart();
		} catch (error) {
			// Site keeps full content; interactive state is
			// honestly unavailable, buttons explain (§3.2).
			state.wishlist.status = 'error';
			state.compare.status = 'error';
			state.cart.status = 'error';
			emit();
			throw error;
		}
		return state;
	}

	function toastError(error, retry) {
		if (!toast) return;
		const offline = error?.code === 'network_retry';
		toast.show(
			offline ? 'اتصال اینترنت قطع است؛ اتصال را بررسی و دوباره تلاش کنید.'
				: (error?.messageFa || 'خطایی رخ داد؛ دوباره تلاش کنید.'),
			{ type: 'error', action: retry
				? { label: 'تلاش دوباره', onClick: retry } : undefined },
		);
	}

	function handleAuthLoss(error) {
		if (error?.status !== 401
			&& !(error?.status === 403 && error.code === 'unauthorized')) {
			return false;
		}
		state.wishlist.ids = [];
		state.compare.ids = [];
		state.cart.data = emptyCart();
		emit();
		toast?.show('وارد حساب شوید تا ادامه دهید.', {
			type: 'error',
			action: { label: 'ورود', onClick: () => {
				if (deps.navigate) deps.navigate(loginUrl);
				else globalThis.location.href = loginUrl;
			} },
		});
		load().catch(() => {});
		return true;
	}

	async function toggle(list, productId) {
		const slice = state[list];
		const pendingKey = `${list}:${productId}`;
		if (pendingToggles.has(pendingKey)) return slice.ids;
		const before = [...slice.ids];
		const cap = list === 'compare' ? COMPARE_CAP : WISHLIST_CAP;
		const intentActive = !before.includes(productId);
		if (intentActive && before.length >= cap) {
			toastError({ messageFa: list === 'compare'
				? 'حداکثر ۴ کالا را می‌توانید مقایسه کنید.'
				: 'فهرست علاقه‌مندی‌ها پر شده است.' });
			return before;
		}
		pendingToggles.add(pendingKey);
		const mySeq = ++seq;
		slice.ids = intentActive
			? [...before, productId]
			: before.filter((id) => id !== productId);
		slice.status = 'pending';
		emit();
		const send = () => request(`/state/${list}/toggle`, {
			method: 'POST', body: { product_id: productId },
		});
		try {
			let data;
			try {
				data = await send();
			} catch (error) {
				if (error.code !== 'nonce_expired') throw error;
				// Recover, re-read, toggle only if intent unmet.
				const fresh = await request('/state', { noNonce: true });
				applyState(fresh);
				const serverActive = state[list].ids.includes(productId);
				if (serverActive === intentActive) {
					slice.status = 'idle';
					emit();
					return slice.ids;
				}
				data = await send();
			}
			if (mySeq === seq) {
				slice.ids = [...data.ids];
			}
			slice.status = 'idle';
			emit();
			return slice.ids;
		} catch (error) {
			slice.ids = before; // exact rollback
			slice.status = 'error';
			emit();
			if (!handleAuthLoss(error)) {
				toastError(error, () => toggle(list, productId));
			}
			throw error;
		} finally {
			pendingToggles.delete(pendingKey);
		}
	}

	async function clear(list) {
		const slice = state[list];
		const before = [...slice.ids];
		slice.ids = [];
		slice.status = 'pending';
		emit();
		try {
			await request(`/state/${list}/clear`, { method: 'POST', body: {} });
			slice.status = 'idle';
			emit();
		} catch (error) {
			slice.ids = before;
			slice.status = 'error';
			emit();
			if (!handleAuthLoss(error)) {
				toastError(error, () => clear(list));
			}
			throw error;
		}
	}

	/** Cart add: not optimistic; one nonce recovery, same key. */
	async function addToCart({ productId, variationId, attributes, quantity = 1 }) {
		const body = { product_id: productId, quantity };
		if (variationId) body.variation_id = variationId;
		if (attributes && Object.keys(attributes).length) {
			body.attributes = attributes;
		}
		const key = uuid(deps.crypto);
		state.cart.status = 'pending';
		emit();
		const send = () => request('/cart/add', {
			method: 'POST', body, key,
		});
		try {
			let data;
			try {
				data = await send();
			} catch (error) {
				if (error.code !== 'nonce_expired') throw error;
				applyState(await request('/state', { noNonce: true }));
				data = await send(); // same Idempotency-Key, once
			}
			state.cart.data = data;
			state.cart.status = 'idle';
			emit();
			return data;
		} catch (error) {
			state.cart.status = 'error';
			emit();
			if (!handleAuthLoss(error)) {
				toastError(error, () => addToCart({
					productId, variationId, attributes, quantity,
				}));
			}
			throw error;
		}
	}

	async function updateCartItem(cartItemKey, quantity) {
		state.cart.status = 'pending';
		emit();
		try {
			const data = await request('/cart/update', {
				method: 'POST',
				body: { cart_item_key: cartItemKey, quantity },
			});
			state.cart.data = data;
			state.cart.status = 'idle';
			emit();
			return data;
		} catch (error) {
			state.cart.status = 'error';
			emit();
			if (!handleAuthLoss(error)) {
				toastError(error, () => updateCartItem(cartItemKey, quantity));
			}
			throw error;
		}
	}

	/**
	 * Legacy cart migration (T03): one-way, one-time. Valid
	 * items go through the same /cart/add validation; the
	 * legacy copy is deleted and the flag recorded either way
	 * so a second run adds nothing.
	 */
	async function migrateLegacyCart() {
		if (!storage || storage.getItem(MIGRATED_FLAG)) return;
		let legacy = null;
		let legacyKey = null;
		for (const keyName of LEGACY_KEYS) {
			const raw = storage.getItem(keyName);
			if (raw) {
				try { legacy = JSON.parse(raw); legacyKey = keyName; } catch { /* drop */ }
				break;
			}
		}
		if (!legacy) {
			storage.setItem(MIGRATED_FLAG, '1');
			return;
		}
		const plan = planLegacyMigration(legacy);
		for (const item of plan) {
			try {
				await addToCart({
					productId: item.product_id,
					variationId: item.variation_id || undefined,
					quantity: item.quantity,
				});
			} catch { /* unavailable/invalid item is skipped (§2) */ }
		}
		if (legacyKey) storage.removeItem(legacyKey);
		storage.setItem(MIGRATED_FLAG, '1');
	}

	return {
		state, subscribe, load,
		toggleWishlist: (id) => toggle('wishlist', id),
		toggleCompare: (id) => toggle('compare', id),
		clearWishlist: () => clear('wishlist'),
		clearCompare: () => clear('compare'),
		addToCart, updateCartItem, migrateLegacyCart,
		get nonce() { return nonce; },
	};
}

/** Mirror of Session/LegacyCartMigration::plan (shared spec). */
export function planLegacyMigration(legacy) {
	const merged = new Map();
	const entries = Array.isArray(legacy)
		? legacy.map((item) => [null, item])
		: Object.entries(legacy || {});
	for (const [key, item] of entries) {
		let productId; let variationId = null; let qty;
		if (item && typeof item === 'object') {
			productId = Number(item.product_id ?? item.id ?? 0);
			variationId = item.variation_id ? Number(item.variation_id) : null;
			qty = Number(item.quantity ?? item.qty ?? 1);
		} else if (key !== null && Number.isFinite(Number(item))) {
			productId = Number(key);
			qty = Number(item);
		} else continue;
		if (!(productId > 0) || !(qty > 0)) continue;
		const mergeKey = `${productId}:${variationId || 0}`;
		const prev = merged.get(mergeKey);
		merged.set(mergeKey, {
			product_id: productId,
			variation_id: variationId,
			quantity: Math.min(20, (prev?.quantity || 0) + qty),
		});
	}
	return [...merged.values()];
}

/**
 * The ONE unified Store contract (phase-6 integration): every
 * surface — card, single, daily, compare, wishlist — talks to
 * window.jaamStore / window.jaamUi.store, which are the same
 * object built here over createStore(). Shapes:
 *   state {wishlist{ids},compare{ids},cart{data:CartDTO},loaded}
 *   subscribe(fn(state)), load()/refreshState(), getState()
 *   toggleFavorite(id)/toggleCompare(id) -> {active, ids}
 *   toggleWishlist(id) -> ids; clearWishlist/clearCompare()
 *   addToCart({productId, variationId?, attributes?, quantity?,
 *     expectedPriceToman?}) -> CartDTO + {priceLabel,
 *     price_changed, unitPriceToman}
 * Errors throw {code, messageFa, fields, details, status};
 * the Store already toasts them (with retry) — consumers must
 * not toast again when messageFa is present.
 *
 * price_changed (06/01 §6.1.6): the governing 00/04 body has
 * no expected-price field and CartDTO has an exact shape, so
 * the flag is derived here: the caller passes the price it
 * rendered (never sent to the server — client prices are
 * inert) and it is compared with the fresh unit price in the
 * returned CartDTO. Inquiry items carry null prices and can
 * never produce a label or a flag.
 */
export function unifyStore(store) {
	const toggle = (method) => async (id) => {
		const ids = await store[method](id);
		return { active: ids.includes(id), ids };
	};
	return {
		state: store.state,
		getState: () => store.state,
		subscribe: store.subscribe,
		load: store.load,
		refreshState: store.load,
		toggleWishlist: store.toggleWishlist,
		clearWishlist: store.clearWishlist,
		clearCompare: store.clearCompare,
		updateCartItem: store.updateCartItem,
		toggleFavorite: toggle('toggleWishlist'),
		toggleCompare: toggle('toggleCompare'),
		async addToCart(arg) {
			const input = typeof arg === 'number'
				? { productId: arg } : (arg || {});
			const data = await store.addToCart(input);
			const item = (data.items || []).find((i) =>
				i.product_id === input.productId
				&& (input.variationId
					? i.variation_id === input.variationId : true));
			const unit = item?.unit_price_toman ?? null;
			const expected = Number(input.expectedPriceToman) || null;
			return {
				...data,
				unitPriceToman: unit,
				priceLabel: unit > 0 ? faNumber(String(unit)
					.replace(/\B(?=(\d{3})+(?!\d))/g, '٬')) : undefined,
				price_changed: !!(expected && unit > 0
					&& expected !== unit),
			};
		},
	};
}

/**
 * DOM binding: badges (header + mobile bar), compare count,
 * pressed sync. Badges stay hidden until server state lands
 * — never a lying zero (§3.2). Card clicks belong to
 * product-card.js when it is on the page (it owns optimistic
 * UI/labels); the fallback handler below only runs where
 * product-card.js is absent, so a click never toggles twice.
 */
export function bindStoreDom(store, doc = globalThis.document) {
	if (!doc) return;
	const render = (state) => {
		const counts = {
			wishlist: state.wishlist.ids.length,
			compare: state.compare.ids.length,
			cart: state.cart.data.count,
		};
		doc.querySelectorAll('[data-jaam-badge]').forEach((badge) => {
			const count = counts[badge.dataset.jaamBadge];
			if (count === undefined) return;
			badge.textContent = faNumber(count);
			badge.hidden = !state.loaded || count === 0;
		});
		doc.querySelectorAll('[data-jaam-compare-count]').forEach((el) => {
			el.textContent = faNumber(counts.compare);
			el.hidden = !state.loaded || counts.compare === 0;
		});
		doc.querySelectorAll('[data-jaam-card-action]').forEach((button) => {
			const card = button.closest('[data-product-id]');
			const id = Number(card?.dataset.productId || 0);
			if (!id) return;
			if (button.dataset.jaamCardAction === 'favorite') {
				button.setAttribute('aria-pressed',
					String(state.wishlist.ids.includes(id)));
			}
			if (button.dataset.jaamCardAction === 'compare') {
				button.setAttribute('aria-pressed',
					String(state.compare.ids.includes(id)));
			}
		});
		// Standalone single/daily buttons (no card wrapper).
		doc.querySelectorAll('[data-jaam-favorite]').forEach((button) => {
			button.setAttribute('aria-pressed', String(
				state.wishlist.ids.includes(
					Number(button.dataset.jaamFavorite))));
		});
		doc.querySelectorAll('[data-jaam-compare]').forEach((button) => {
			const active = state.compare.ids.includes(
				Number(button.dataset.jaamCompare));
			button.setAttribute('aria-pressed', String(active));
			if (button.children?.length === 0
				&& /افزودن به مقایسه|حذف از مقایسه/.test(
					button.textContent || '')) {
				button.textContent = active
					? 'حذف از مقایسه' : 'افزودن به مقایسه';
			}
		});
	};
	store.subscribe(render);
	render(store.state);

	doc.addEventListener('click', (event) => {
		// product-card.js owns card clicks where present.
		if (doc.documentElement?.dataset.jaamCards) return;
		const button = event.target.closest?.('[data-jaam-card-action]');
		if (!button) return;
		const card = button.closest('[data-product-id]');
		const id = Number(card?.dataset.productId || 0);
		if (!id) return;
		const action = button.dataset.jaamCardAction;
		if (action === 'favorite') {
			store.toggleWishlist(id).catch(() => {});
		} else if (action === 'compare') {
			store.toggleCompare(id).catch(() => {});
		} else if (action === 'cart') {
			if (button.disabled) return;
			button.disabled = true;
			store.addToCart({ productId: id })
				.catch(() => {})
				.finally(() => { button.disabled = false; });
		}
	});

	globalThis.addEventListener?.('online', () => {
		store.load().catch(() => {});
	});
}
