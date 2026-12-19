/**
 * Client Store (JS-P6-T03/T04/T05; plan 06/01 §2/§3; fix round 1
 * items 2/3/7). Exactly three slices — wishlist ids, compare ids
 * (ordered, max 4), cart (mirror of the server CartDTO;
 * WooCommerce is the only cart truth, nothing cart-shaped is
 * persisted here or in localStorage). Wishlist/compare are
 * optimistic with DELTA rollback (only the failed operation's
 * own effect reverts; a concurrent success is never wiped);
 * cart is never optimistic. Every slice carries its own
 * sequence number: a stale load/cart/toggle/clear response
 * never overwrites newer state.
 *
 * ONE REST client: api() below is the only fetch path for
 * state/cart/orders/quote/trace/catalog reads from orders.js
 * too (no second client, no page nonce). Nonce recovery
 * (§3.3): 403 nonce_expired -> one GET /state with NO nonce
 * (fresh nonce returns in body + X-WP-Nonce), then at most one
 * retry with the SAME Idempotency-Key. Toggles never
 * blind-retry: state is re-read and a fresh toggle is sent
 * only if server state contradicts intent. Offline: optimistic
 * rollback + retry toast, no queue; on 'online' state is
 * re-read. Auth loss (401/403): guest state, account data
 * leaves the UI.
 *
 * restBase/loginUrl are server-injected (window.jaamConfig via
 * Enqueue); there is no hard-coded fallback — a missing
 * restBase is an explicit construction error, never a guess.
 * State leaves this module only as a frozen snapshot copy.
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

function deepFreeze(value) {
	if (value && typeof value === 'object') {
		for (const child of Object.values(value)) deepFreeze(child);
		Object.freeze(value);
	}
	return value;
}

export function createStore(deps = {}) {
	const fetchImpl = deps.fetch || ((...args) => fetch(...args));
	const toast = deps.toast || null;
	const storage = deps.storage
		|| (typeof localStorage !== 'undefined' ? localStorage : null);
	if (!deps.restBase) {
		throw new TypeError('jaamStore: server-injected restBase required');
	}
	const restBase = String(deps.restBase).replace(/\/$/, '');
	const loginUrl = deps.loginUrl || '';

	const state = {
		wishlist: { ids: [], status: 'idle' },
		compare: { ids: [], status: 'idle' },
		cart: { data: emptyCart(), status: 'idle' },
		loaded: false,
	};
	let nonce = deps.nonce || '';
	// Per-slice sequence: bumped when a mutation on that slice
	// STARTS, so any response captured earlier is stale for it.
	const seqs = { wishlist: 0, compare: 0, cart: 0 };
	const lastClearSeq = { wishlist: 0, compare: 0 };
	const pendingToggles = new Set();
	const pendingOps = new Set();
	const clearInFlight = {};
	const listeners = new Set();
	let loadInFlight = null;
	const track = (promise) => {
		pendingOps.add(promise);
		const done = () => pendingOps.delete(promise);
		promise.then(done, done);
		return promise;
	};

	/** Frozen deep copy — consumers can never mutate the Store. */
	function snapshot() {
		return deepFreeze(JSON.parse(JSON.stringify(state)));
	}
	function emit() {
		const snap = snapshot();
		for (const listener of listeners) listener(snap);
	}
	function subscribe(listener) {
		listeners.add(listener);
		return () => listeners.delete(listener);
	}

	async function request(path, { method = 'GET', body, key, noNonce, signal } = {}) {
		const headers = { Accept: 'application/json' };
		if (body !== undefined) headers['Content-Type'] = 'application/json';
		if (!noNonce && nonce) headers['X-WP-Nonce'] = nonce;
		if (key) headers['Idempotency-Key'] = key;
		let response;
		try {
			response = await fetchImpl(`${restBase}${path}`, {
				method, headers, credentials: 'same-origin', signal,
				body: body !== undefined ? JSON.stringify(body) : undefined,
			});
		} catch (cause) {
			if (cause?.name === 'AbortError') throw cause;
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

	/**
	 * Apply a /state payload slice-by-slice. `guard` maps slice
	 * -> seq captured before the read; a slice whose seq moved
	 * (a mutation started meanwhile) keeps its newer local
	 * state — the stale read never overwrites it.
	 */
	// Guard captures seq AND pending-at-capture: a read that
	// started while a mutation was pending may predate its
	// commit, so that slice is never overwritten by it even
	// when the mutation finishes before the read returns
	// (fix round 2 item 4: load() during toggle).
	function captureGuard() {
		return {
			seq: { ...seqs },
			pending: {
				wishlist: state.wishlist.status === 'pending',
				compare: state.compare.status === 'pending',
				cart: state.cart.status === 'pending',
			},
		};
	}
	function applyState(data, guard = null) {
		const fresh = (slice) => state[slice].status !== 'pending'
			&& (!guard || (guard.seq[slice] === seqs[slice]
				&& !guard.pending[slice]));
		if (fresh('wishlist')) {
			state.wishlist.ids = [...(data.wishlist_ids || [])];
		}
		if (fresh('compare')) {
			state.compare.ids = [...(data.compare_ids || [])];
		}
		if (fresh('cart')) state.cart.data = data.cart || emptyCart();
		state.loaded = true;
		emit();
	}

	/** Initial/recovery read: no nonce sent (§3.2/§3.3). */
	function load() {
		if (loadInFlight) return loadInFlight;
		const guard = captureGuard();
		for (const slice of ['wishlist', 'compare', 'cart']) {
			if (state[slice].status !== 'pending') {
				state[slice].status = 'loading';
			}
		}
		emit();
		loadInFlight = (async () => {
			try {
				const data = await request('/state', { noNonce: true });
				applyState(data, guard);
				for (const slice of ['wishlist', 'compare', 'cart']) {
					if (guard.seq[slice] === seqs[slice]
						&& state[slice].status === 'loading') {
						state[slice].status = 'idle';
					}
				}
				emit();
				await migrateLegacyCart();
			} catch (error) {
				// Site keeps full content; interactive state is
				// honestly unavailable, buttons explain (§3.2).
				for (const slice of ['wishlist', 'compare', 'cart']) {
					if (state[slice].status === 'loading') {
						state[slice].status = 'error';
					}
				}
				emit();
				throw error;
			} finally {
				loadInFlight = null;
			}
			return snapshot();
		})();
		return loadInFlight;
	}

	/**
	 * Explicit fresh re-read (fix round 2 items 4/6): never
	 * joins a read that started before pending mutations
	 * settled — waits for them, then reads. Cart->wishlist
	 * transfer decides on this, so a stale load cannot
	 * invert its toggle.
	 */
	async function refreshState() {
		if (loadInFlight) await loadInFlight.catch(() => {});
		while (pendingOps.size) {
			await Promise.allSettled([...pendingOps]);
		}
		return load();
	}

	/** 'offline' is heard, not only 'online' (item 4). */
	function notifyOffline() {
		toast?.show(
			'اتصال اینترنت قطع است؛ اتصال را بررسی و دوباره تلاش کنید.',
			{ type: 'error' });
		emit();
	}

	/**
	 * The one REST client for every other endpoint (orders,
	 * quote, trace, catalog): same nonce recovery, same error
	 * shape {code, messageFa, fields, details, status}. A
	 * nonce_expired retry reuses the caller's Idempotency-Key.
	 * `recover: false` for endpoints that carry no nonce
	 * (trace): a 403 there is a real answer, not staleness.
	 */
	async function api(path, options = {}) {
		const send = () => request(path, options);
		try {
			return await send();
		} catch (error) {
			if (error.code !== 'nonce_expired' || options.recover === false) {
				throw error;
			}
			applyState(await request('/state', { noNonce: true }),
				captureGuard());
			return send(); // same key, exactly once
		}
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
			action: loginUrl ? { label: 'ورود', onClick: () => {
				if (deps.navigate) deps.navigate(loginUrl);
				else globalThis.location.href = loginUrl;
			} } : undefined,
		});
		load().catch(() => {});
		return true;
	}

	const toggleResult = (slice, productId) => ({
		active: slice.ids.includes(productId), ids: [...slice.ids],
	});

	const toggle = (list, productId) => track(toggleOnce(list, productId));
	async function toggleOnce(list, productId) {
		const slice = state[list];
		const pendingKey = `${list}:${productId}`;
		if (pendingToggles.has(pendingKey)) {
			return toggleResult(slice, productId);
		}
		const before = [...slice.ids];
		const beforeIndex = before.indexOf(productId);
		const cap = list === 'compare' ? COMPARE_CAP : WISHLIST_CAP;
		const intentActive = beforeIndex === -1;
		if (intentActive && before.length >= cap) {
			toastError({ messageFa: list === 'compare'
				? 'حداکثر ۴ کالا را می‌توانید مقایسه کنید.'
				: 'فهرست علاقه‌مندی‌ها پر شده است.' });
			return toggleResult(slice, productId);
		}
		pendingToggles.add(pendingKey);
		const mySeq = ++seqs[list];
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
				// Other slices apply only if untouched meanwhile;
				// this slice's optimistic delta stays until the
				// server answer below decides it.
				const guard = captureGuard();
				guard.seq[list] = -1;
				const fresh = await request('/state', { noNonce: true });
				applyState(fresh, guard);
				const serverIds = fresh[`${list}_ids`] || [];
				if (serverIds.includes(productId) === intentActive) {
					if (mySeq === seqs[list]) {
						slice.ids = [...serverIds];
						slice.status = 'idle';
						emit();
					}
					return toggleResult(slice, productId);
				}
				data = await send();
			}
			if (mySeq === seqs[list]) {
				slice.ids = [...data.ids];
				slice.status = 'idle';
				emit();
			}
			// Stale success: a newer op already shaped the list
			// in click order; its state stands.
			return toggleResult(slice, productId);
		} catch (error) {
			// Delta rollback: revert ONLY this operation's
			// effect. Removing a failed add is always safe;
			// restoring a failed remove is skipped when a
			// clear landed meanwhile (no resurrection).
			if (intentActive) {
				slice.ids = slice.ids.filter((id) => id !== productId);
			} else if (lastClearSeq[list] < mySeq
				&& !slice.ids.includes(productId)) {
				slice.ids = [...slice.ids.slice(0, beforeIndex),
					productId, ...slice.ids.slice(beforeIndex)];
			}
			if (mySeq === seqs[list]) slice.status = 'error';
			emit();
			if (!handleAuthLoss(error)) {
				toastError(error, () => toggle(list, productId));
			}
			throw error;
		} finally {
			pendingToggles.delete(pendingKey);
		}
	}

	function clear(list) {
		// Double-clear joins the in-flight clear (item 4):
		// one request, one rollback — UI and server agree
		// even when it fails.
		if (clearInFlight[list]) return clearInFlight[list];
		const promise = track(clearOnce(list));
		clearInFlight[list] = promise;
		const done = () => {
			if (clearInFlight[list] === promise) {
				delete clearInFlight[list];
			}
		};
		promise.then(done, done);
		return promise;
	}

	async function clearOnce(list) {
		const slice = state[list];
		const before = [...slice.ids];
		const mySeq = ++seqs[list];
		lastClearSeq[list] = mySeq;
		slice.ids = [];
		slice.status = 'pending';
		emit();
		try {
			await api(`/state/${list}/clear`, { method: 'POST', body: {} });
			if (mySeq === seqs[list]) {
				slice.status = 'idle';
				emit();
			}
			return { ids: [...slice.ids] };
		} catch (error) {
			if (mySeq === seqs[list]) {
				// Delta rollback: restore exactly the cleared
				// ids still missing, in original order. A
				// newer op's server answer already superseded
				// this clear — resurrecting would undo it.
				// (Double-clear joins one request above, so
				// both-error can no longer strand UI empty.)
				slice.ids = [...before.filter(
					(id) => !slice.ids.includes(id)), ...slice.ids];
				slice.status = 'error';
				emit();
			}
			if (!handleAuthLoss(error)) {
				toastError(error, () => clear(list));
			}
			throw error;
		}
	}

	/**
	 * Cart add: not optimistic; one nonce recovery, and the
	 * manual retry reuses the SAME Idempotency-Key, so a lost
	 * response can never double-add.
	 */
	const addToCart = (input, key) => track(addToCartOnce(input, key));
	async function addToCartOnce(input, key = uuid(deps.crypto)) {
		const { productId, variationId, attributes, quantity = 1 } = input;
		const body = { product_id: productId, quantity };
		if (variationId) body.variation_id = variationId;
		if (attributes && Object.keys(attributes).length) {
			body.attributes = attributes;
		}
		const mySeq = ++seqs.cart;
		state.cart.status = 'pending';
		emit();
		try {
			const data = await api('/cart/add', {
				method: 'POST', body, key,
			});
			if (mySeq === seqs.cart) {
				state.cart.data = data;
				state.cart.status = 'idle';
				emit();
			}
			return data;
		} catch (error) {
			if (mySeq === seqs.cart) {
				state.cart.status = 'error';
				emit();
			}
			if (!handleAuthLoss(error)) {
				toastError(error, () => addToCart(input, key));
			}
			throw error;
		}
	}

	const updateCartItem = (k, q) => track(updateCartItemOnce(k, q));
	async function updateCartItemOnce(cartItemKey, quantity) {
		const mySeq = ++seqs.cart;
		state.cart.status = 'pending';
		emit();
		try {
			const data = await api('/cart/update', {
				method: 'POST',
				body: { cart_item_key: cartItemKey, quantity },
			});
			if (mySeq === seqs.cart) {
				state.cart.data = data;
				state.cart.status = 'idle';
				emit();
			}
			return data;
		} catch (error) {
			if (mySeq === seqs.cart) {
				state.cart.status = 'error';
				emit();
			}
			if (!handleAuthLoss(error)) {
				toastError(error,
					() => updateCartItem(cartItemKey, quantity));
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
		get state() { return snapshot(); },
		getState: snapshot,
		subscribe, load, refreshState, api, notifyOffline,
		toggleWishlist: (id) => toggle('wishlist', id),
		toggleFavorite: (id) => toggle('wishlist', id),
		toggleCompare: (id) => toggle('compare', id),
		clearWishlist: () => clear('wishlist'),
		clearCompare: () => clear('compare'),
		addToCart,
		updateCartItem,
		migrateLegacyCart,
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
 * The ONE unified Store contract (phase-6 integration; fix
 * round 1 items 2/3): every surface — card, single, daily,
 * compare, wishlist, orders — talks to window.jaamStore /
 * window.jaamUi.store, the same object built here over
 * createStore(). One return shape per operation family:
 *   state/getState() -> frozen snapshot
 *     {wishlist{ids},compare{ids},cart{data:CartDTO},loaded}
 *   subscribe(fn(snapshot)), load()/refreshState()
 *   toggleWishlist/toggleFavorite/toggleCompare(id)
 *     -> {active, ids}; clearWishlist/clearCompare() -> {ids}
 *   addToCart({productId, variationId?, attributes?, quantity?,
 *     expectedPriceToman?}) -> CartDTO + {priceLabel,
 *     price_changed, unitPriceToman}
 *   updateCartItem(key, qty) -> CartDTO
 *   api(path, options) -> data (the one REST client; orders,
 *     quote, trace, catalog — nonce recovery included)
 * Errors throw {code, messageFa, fields, details, status};
 * the Store already toasts state/cart errors (with retry) —
 * consumers must not toast again when messageFa is present.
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
	return {
		get state() { return store.getState(); },
		getState: store.getState,
		subscribe: store.subscribe,
		load: store.load,
		refreshState: store.refreshState || store.load,
		api: store.api,
		toggleWishlist: store.toggleWishlist,
		toggleFavorite: store.toggleFavorite,
		toggleCompare: store.toggleCompare,
		clearWishlist: store.clearWishlist,
		clearCompare: store.clearCompare,
		updateCartItem: store.updateCartItem,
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
			// Accessible name follows the count (item 7): the
			// guest badge fills after GET /state, so the
			// server-rendered aria-label must not stay stale.
			// Base + unit word are read off the rendered
			// label once («علاقه‌مندی‌ها، ۲ کالا» / «…، ۲ مورد»).
			const link = badge.closest?.('a,button');
			if (link && state.loaded) {
				if (!link.dataset.jaamBadgeBase) {
					const label = link.getAttribute?.('aria-label') || '';
					const m = label.match(/^(.*?)،\s*[۰-۹0-9]+\s+(\S+)$/);
					link.dataset.jaamBadgeBase = m ? m[1] : label;
					link.dataset.jaamBadgeUnit = m ? m[2] : 'کالا';
				}
				const base = link.dataset.jaamBadgeBase;
				if (base) {
					link.setAttribute('aria-label', count > 0
						? `${base}، ${faNumber(count)} ${link.dataset.jaamBadgeUnit}`
						: base);
				}
			}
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
			// aria-disabled, never disabled: focus must not
			// drop to body while pending (item 5).
			if (button.getAttribute?.('aria-disabled') === 'true') return;
			button.setAttribute('aria-disabled', 'true');
			store.addToCart({ productId: id })
				.catch(() => {})
				.finally(() => button.removeAttribute?.('aria-disabled'));
		}
	});

	globalThis.addEventListener?.('online', () => {
		// Fresh read after reconnect; refreshState waits out
		// any mutation that was pending when we went offline.
		(store.refreshState || store.load).call(store).catch(() => {});
	});
	globalThis.addEventListener?.('offline', () => {
		store.notifyOffline?.();
	});
}
