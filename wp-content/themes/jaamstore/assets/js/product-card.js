/**
 * Product-card actions (JS-P5-T10; plan 05/02 §2.3).
 *
 * The card owns no state: the phase-6 Store is the truth and is
 * injected here as an adapter, so this file has no REST URL, nonce
 * or cart copy of its own (phase 6, doc 01 owns those):
 *
 *   store.toggleFavorite(id) -> Promise<{active:boolean, message?:string}>
 *   store.toggleCompare(id)  -> Promise<{active:boolean, message?:string}>
 *   store.addToCart(id)      -> Promise<{inCart:true, message?:string,
 *                                        priceLabel?:string}>
 *   refreshState()           -> Promise<void>   (nonce_expired recovery)
 *   toast.show(message, {type})                 (ui/toast.js shape)
 *
 * Rules enforced here: optimistic UI only for favorite/compare —
 * the cart button ticks ONLY after the server confirms; a second
 * click while pending is ignored; a stale (older-sequence) response
 * never overwrites a newer state; 403/nonce_expired refreshes once
 * and retries the same click at most once; offline leaves no
 * optimistic state behind; the card never sends a price anywhere.
 * The same product in two rails is kept in sync within `root`.
 */

const ACTIONS = {
	favorite: 'toggleFavorite',
	compare: 'toggleCompare',
	cart: 'addToCart',
};
const MESSAGES = {
	offline: 'اتصال اینترنت قطع است',
	error: 'انجام نشد؛ دوباره تلاش کنید',
	notReady: 'این قابلیت هنوز فعال نشده است',
	compareFull: 'سقف مقایسه ۴ محصول است',
	added: 'به سبد خرید اضافه شد',
};

function showToast(toast, message, type = 'error') {
	if (!toast || !message) return;
	if (typeof toast === 'function') toast(message, type);
	else if (typeof toast.show === 'function') {
		toast.show(message, { type: type === 'error' ? 'error' : 'status' });
	}
}

export function initProductCards(root, options = {}) {
	const doc = options.document || root?.ownerDocument || globalThis.document;
	const scope = root || doc;
	const store = options.store || globalThis.window?.jaamStore || {};
	// Toast resolved lazily: main.js (jaamUi) may load after us.
	const toastOf = () => options.toast || globalThis.window?.jaamUi?.toast;
	const isOnline = options.isOnline
		|| (() => globalThis.navigator?.onLine !== false);
	const navigate = options.navigate
		|| ((url) => { globalThis.window.location.href = url; });
	const refreshState = options.refreshState || store.refreshState;
	// (id:action) -> {seq, pending}; one in-flight op per product+action.
	const ops = new Map();

	const cardsOf = (id) => [...scope.querySelectorAll('[data-jaam-product-card]')]
		.filter((c) => c.dataset.productId === String(id));
	const buttonsOf = (id, action) => [
		...cardsOf(id).flatMap((c) =>
			[...c.querySelectorAll(`[data-jaam-card-action="${action}"]`)]),
		// Single-product gallery/buy-box standalone buttons (#3).
		...scope.querySelectorAll(`[data-jaam-${action}="${id}"]`),
	];

	function setPressed(id, action, active) {
		buttonsOf(id, action).forEach((b) => {
			b.setAttribute('aria-pressed', active ? 'true' : 'false');
			b.classList.toggle('is-active', active);
			const swap = (text) => active
				? text.replace('افزودن', 'حذف')
				: text.replace('حذف', 'افزودن');
			const label = b.getAttribute?.('aria-label');
			if (label) b.setAttribute('aria-label', swap(label));
			if (b.children?.length === 0 && /افزودن|حذف/.test(b.textContent || '')) {
				b.textContent = swap(b.textContent);
			}
		});
	}
	function setPending(id, action, pending) {
		buttonsOf(id, action).forEach((b) => {
			if (pending) b.dataset.state = 'pending';
			else if (b.dataset.state === 'pending') b.dataset.state = 'idle';
			if (pending) b.setAttribute('aria-disabled', 'true');
			else b.removeAttribute?.('aria-disabled');
			b.classList.toggle('is-pending', pending);
		});
	}
	function markInCart(id, priceLabel) {
		cardsOf(id).forEach((card) => {
			const btn = card.querySelector('[data-jaam-card-action="cart"]');
			if (btn) {
				btn.dataset.state = 'added';
				btn.classList.add('added');
				btn.classList.remove('add-button');
				btn.setAttribute('aria-label', 'مشاهده سبد خرید');
			}
			// Server-fresh price, text only — never markup, never a
			// price the card invented. Inquiry cards have no cart
			// button, so this path cannot surface an inquiry price.
			if (priceLabel) {
				const money = card.querySelector('.money b');
				if (money) money.textContent = String(priceLabel);
			}
		});
	}

	async function run(id, action, button) {
		const key = `${id}:${action}`;
		const op = ops.get(key) || { seq: 0, pending: false };
		ops.set(key, op);
		if (op.pending) return; // second click: ignored, not queued
		if (action === 'cart' && button.dataset.state === 'added') {
			const url = button.closest?.('[data-jaam-product-card]')?.dataset.cartUrl;
			if (url) navigate(url);
			return;
		}
		if (!isOnline()) {
			showToast(toastOf(), MESSAGES.offline);
			return;
		}
		const method = store[ACTIONS[action]];
		if (typeof method !== 'function') {
			// Phase-6 Store not wired yet: honest, no retry promise.
			showToast(toastOf(), MESSAGES.notReady);
			return;
		}
		const wasActive = button.getAttribute('aria-pressed') === 'true';
		const optimistic = action !== 'cart';
		op.pending = true;
		const seq = ++op.seq;
		setPending(id, action, true);
		if (optimistic) setPressed(id, action, !wasActive);
		const stale = () => seq !== op.seq;
		try {
			let result;
			try {
				result = await method.call(store, id);
			} catch (err) {
				const expired = err?.code === 'nonce_expired' || err?.status === 403;
				if (!expired || typeof refreshState !== 'function') throw err;
				await refreshState(); // fresh nonce/state, exactly once
				result = await method.call(store, id); // one retry, no loop
			}
			if (stale()) return;
			if (action === 'cart') {
				markInCart(id, result?.priceLabel);
				showToast(toastOf(), result?.message || MESSAGES.added, 'success');
			} else {
				setPressed(id, action, result?.active ?? !wasActive);
				if (result?.message) showToast(toastOf(), result.message, 'success');
			}
		} catch (err) {
			if (stale()) return;
			if (optimistic) setPressed(id, action, wasActive); // revert
			const message = err?.code === 'compare_full'
				? MESSAGES.compareFull
				: (err?.code === 'offline' || !isOnline()
					? MESSAGES.offline
					: (typeof err?.message === 'string' && err.message
						? err.message : MESSAGES.error));
			showToast(toastOf(), message);
		} finally {
			op.pending = false;
			if (!stale()) setPending(id, action, false);
		}
	}

	function onClick(event) {
		const button = event.target?.closest?.('[data-jaam-card-action]');
		if (button) {
			const action = button.dataset.jaamCardAction;
			const card = button.closest?.('[data-jaam-product-card]');
			const id = Number(card?.dataset.productId);
			if (!ACTIONS[action] || !Number.isInteger(id) || id <= 0) return;
			event.preventDefault?.();
			run(id, action, button);
			return;
		}
		// Standalone single-product compare/favorite (#3).
		const standalone = event.target?.closest?.(
			'[data-jaam-favorite], [data-jaam-compare]');
		if (!standalone) return;
		const action = standalone.dataset.jaamFavorite !== undefined
			&& standalone.hasAttribute?.('data-jaam-favorite')
			? 'favorite' : 'compare';
		const id = Number(action === 'favorite'
			? standalone.dataset.jaamFavorite
			: standalone.dataset.jaamCompare);
		if (!Number.isInteger(id) || id <= 0) return;
		event.preventDefault?.();
		run(id, action, standalone);
	}

	scope.addEventListener?.('click', onClick);
	return {
		/** Phase-6 Store push: reflect server truth on every copy. */
		applyState(state = {}) {
			for (const [action, ids] of [['favorite', state.favorites], ['compare', state.compare]]) {
				if (!Array.isArray(ids)) continue;
				const set = new Set(ids.map(String));
				scope.querySelectorAll(
					`[data-jaam-card-action="${action}"], [data-jaam-${action}]`
				).forEach((b) => {
					const id = b.closest?.('[data-jaam-product-card]')?.dataset.productId
						?? b.dataset[action === 'favorite' ? 'jaamFavorite' : 'jaamCompare'];
					b.setAttribute('aria-pressed', set.has(String(id)) ? 'true' : 'false');
					b.classList.toggle('is-active', set.has(String(id)));
				});
			}
			if (Array.isArray(state.cart)) state.cart.forEach((id) => markInCart(id));
		},
		destroy() { scope.removeEventListener?.('click', onClick); },
	};
}

// Auto-init (phase 5 E): Enqueue loads this module only on
// home/archive/single; the phase-6 Store arrives as
// window.jaamStore (no URL/nonce in this file). Without it a
// click answers with the error toast, never a dead button.
if (typeof document !== 'undefined'
	&& document.querySelector(
		'[data-jaam-product-card], [data-jaam-favorite], [data-jaam-compare]')) {
	initProductCards(document);
}
