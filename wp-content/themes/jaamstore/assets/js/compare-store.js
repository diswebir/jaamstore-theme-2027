/**
 * Shared compare adapter over the phase-6 Store (plan 06/02 §2.1;
 * Store itself is doc 01 / builder A). The tray, picker and board
 * read the compare list ONLY from the Store — no local copy is a
 * source of truth, optimistic state and rollback live in the Store.
 *
 * Consumed Store contract (builder A's store.js, doc 01):
 * window.jaamStore = {
 *   state: {compare: {ids: number[], status}, ...},
 *   subscribe(fn(state)) -> unsubscribe,
 *   toggleCompare(id) / clearCompare() -> Promise<ids>,
 *   addToCart({productId}) -> Promise<cart data>,
 *   load() -> Promise<void>
 * }
 * Flat {compare: number[]} states are also accepted on read.
 * Push fallback: a `jaam:store` CustomEvent on window whose
 * detail is the new state. Cap/duplicate are decided here before
 * toggling so the messages are exact («در مقایسه هست» / cap) and
 * the list stays untouched on the fifth product.
 */

import { fetchCatalog as fetchCatalogAdapter } from
	'./catalog-client.js?ver=1.0.0+c5f3b1ae';

export const COMPARE_MAX = 4;

export const COMPARE_MESSAGES = {
	already: 'در مقایسه هست',
	full: 'سقف مقایسه ۴ محصول است',
	offline: 'اتصال اینترنت قطع است',
	error: 'انجام نشد؛ دوباره تلاش کنید',
	notReady: 'این قابلیت هنوز فعال نشده است',
};

export function resolveStore(options = {}) {
	return options.store || globalThis.window?.jaamStore || null;
}

export function toastOf(options = {}) {
	return options.toast || globalThis.window?.jaamUi?.toast || null;
}

export function showToast(options, message, type = 'error') {
	const toast = toastOf(options);
	if (!toast || !message) return;
	if (typeof toast === 'function') toast(message, type);
	else toast.show?.(message, { type: type === 'error' ? 'error' : 'status' });
}

/** Compare ids from a Store state object, order preserved. */
export function compareIdsFrom(state) {
	const raw = state?.compare?.ids ?? state?.compare
		?? state?.compareIds ?? [];
	if (!Array.isArray(raw)) return [];
	const ids = [];
	for (const value of raw) {
		const id = Number(value?.id ?? value);
		if (Number.isInteger(id) && id > 0 && !ids.includes(id)) ids.push(id);
	}
	return ids.slice(0, COMPARE_MAX);
}

export function readCompareIds(store) {
	if (!store) return [];
	try {
		return compareIdsFrom(
			typeof store.getState === 'function' ? store.getState() : store.state,
		);
	} catch {
		return [];
	}
}

/**
 * Subscribe to Store pushes; returns an unsubscribe function.
 * Works with subscribe/onChange, the jaam:store event, or neither
 * (caller then re-reads after its own mutations).
 */
export function subscribeStore(store, onState, win = globalThis.window) {
	const handler = (state) => onState(compareIdsFrom(state), state);
	// Exactly ONE channel (fix round 1 item 3): main.js both
	// notifies subscribers and dispatches jaam:store, so
	// listening to both rendered/rebuilt twice per emit.
	if (store && typeof store.subscribe === 'function') {
		const off = store.subscribe(handler);
		return () => { if (typeof off === 'function') off(); };
	}
	if (store && typeof store.onChange === 'function') {
		const off = store.onChange(handler);
		return () => { if (typeof off === 'function') off(); };
	}
	const onEvent = (event) => handler(event.detail || {});
	win?.addEventListener?.('jaam:store', onEvent);
	return () => win?.removeEventListener?.('jaam:store', onEvent);
}

function isOnline(options) {
	return options.isOnline
		? options.isOnline()
		: globalThis.navigator?.onLine !== false;
}

/**
 * Add one product. Duplicate -> «در مقایسه هست», fifth -> cap
 * error; in both cases the Store is never called and the list is
 * untouched. Returns {ok, ids} with the post-state ids.
 */
export async function addToCompare(store, id, options = {}) {
	const ids = readCompareIds(store);
	if (ids.includes(id)) {
		showToast(options, COMPARE_MESSAGES.already, 'success');
		return { ok: false, reason: 'duplicate', ids };
	}
	if (ids.length >= COMPARE_MAX) {
		showToast(options, COMPARE_MESSAGES.full);
		return { ok: false, reason: 'full', ids };
	}
	return toggleCompare(store, id, options);
}

export async function removeFromCompare(store, id, options = {}) {
	if (!readCompareIds(store).includes(id)) {
		return { ok: true, ids: readCompareIds(store) };
	}
	return toggleCompare(store, id, options);
}

async function toggleCompare(store, id, options) {
	if (!store || typeof store.toggleCompare !== 'function') {
		showToast(options, COMPARE_MESSAGES.notReady);
		return { ok: false, reason: 'not-ready', ids: readCompareIds(store) };
	}
	if (!isOnline(options)) {
		showToast(options, COMPARE_MESSAGES.offline);
		return { ok: false, reason: 'offline', ids: readCompareIds(store) };
	}
	try {
		const result = await store.toggleCompare(id);
		if (result?.message) showToast(options, result.message, 'success');
		return { ok: true, ids: readCompareIds(store), result };
	} catch (err) {
		// Store rolled back and already toasted (messageFa).
		if (!err?.messageFa) showToast(options, err?.code === 'compare_full'
			? COMPARE_MESSAGES.full
			: !isOnline(options) ? COMPARE_MESSAGES.offline
				: COMPARE_MESSAGES.error);
		return { ok: false, reason: err?.code || 'error', ids: readCompareIds(store) };
	}
}

/** Clear the whole list; failure keeps the previous list + Toast. */
export async function clearCompare(store, options = {}) {
	const ids = readCompareIds(store);
	if (!ids.length) return { ok: true, ids };
	if (!isOnline(options)) {
		showToast(options, COMPARE_MESSAGES.offline);
		return { ok: false, reason: 'offline', ids };
	}
	try {
		if (store && typeof store.clearCompare === 'function') {
			await store.clearCompare();
		} else if (store && typeof store.toggleCompare === 'function') {
			for (const id of ids) await store.toggleCompare(id);
		} else {
			showToast(options, COMPARE_MESSAGES.notReady);
			return { ok: false, reason: 'not-ready', ids };
		}
		return { ok: true, ids: readCompareIds(store) };
	} catch (err) {
		if (!err?.messageFa) showToast(options, COMPARE_MESSAGES.error);
		return { ok: false, reason: err?.code || 'error', ids: readCompareIds(store) };
	}
}

/**
 * Catalog read for tray/picker cards (governing GET /catalog,
 * context=catalog; ids mode is order-preserving with missing[]).
 * restBase comes from server-rendered data attributes — never a
 * hard-coded site URL. Inquiry prices arrive nulled by the DTO.
 */
export async function fetchCatalog(restBase, params, options = {}) {
	// Single catalog adapter (catalog-client.js, T10): contract
	// guards (context/ids/per_page) live there only.
	return fetchCatalogAdapter(restBase, params, {
		fetch: options.fetch, signal: options.signal,
	});
}

export function faDigits(value) {
	return String(value).replace(/[0-9]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d]);
}
