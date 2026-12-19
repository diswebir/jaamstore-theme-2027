/**
 * Variation picker + buy box (JS-P5-T21/T24, plan 05/04 §2.2/§2.3).
 *
 * Client mirror of VariationStateService: price/stock/buy state is
 * computed from the bounded JSON payload, never scraped from DOM.
 * Inquiry payloads carry null prices and purchasable=false, so this
 * module cannot enable buying or print a price for them. The add
 * body is exactly the governing schema (product_id + variation_id
 * + quantity + attribute_*); a displayed price is never sent.
 * Phase-6 REST contract: 403 nonce_expired -> one no-nonce
 * GET /state for a fresh nonce, one retry, same Idempotency-Key.
 * Until that endpoint exists (404 rest_no_route) the classic Woo
 * form submits as the no-JS fallback. Error/offline rolls the
 * shared pending state (buy box + sticky bar) back.
 */

export function formatToman(value) {
	const n = Number(value);
	return n > 0 && n < Infinity
		? `${Math.round(n).toLocaleString('fa-IR')} تومان` : '';
}

function compatible(payload, selection) {
	return (payload.variations || []).filter((v) =>
		Object.entries(selection).every(([key, value]) =>
			!v.attributes?.[key] || v.attributes[key] === value));
}

function priceRange(rows) {
	const priced = rows.filter((v) => v.enabled && v.price_toman > 0);
	const inStock = priced.filter((v) => v.in_stock);
	const pool = inStock.length ? inStock : priced;
	if (!pool.length) return [null, null];
	const prices = pool.map((v) => v.price_toman);
	return [Math.min(...prices), Math.max(...prices)];
}

/** Pure mirror of VariationStateService::state(). */
export function computeState(payload, selection = {}) {
	const groups = payload.groups || [];
	const clean = {};
	for (const group of groups) {
		const value = selection[group.key];
		if (value && group.options.some((o) => o.value === value)) {
			clean[group.key] = value;
		}
	}
	const base = {
		selection: clean, variationId: null, priceToman: null,
		regularPriceToman: null, priceMin: null, priceMax: null,
		inStock: false, canBuy: false, reason: null, sku: null, image: null,
		firstIncomplete: groups.find((g) => !clean[g.key])?.key ?? null,
		qtyMin: 1, qtyMax: null,
	};
	if (payload.inquiry) return { ...base, status: 'inquiry' };
	if (!groups.length) {
		// Simple product: same card state machine (05/04 §2.2).
		const simple = payload.simple || {};
		const canBuy = !!simple.purchasable && !!simple.in_stock
			&& simple.price_toman > 0;
		return {
			...base, status: canBuy ? 'matched' : 'unavailable',
			priceToman: simple.price_toman ?? null,
			regularPriceToman: simple.regular_price_toman ?? null,
			priceMin: simple.price_toman ?? null,
			priceMax: simple.price_toman ?? null,
			inStock: !!simple.in_stock, canBuy,
			qtyMin: Math.max(1, Number(simple.qty_min) || 1),
			qtyMax: Number(simple.qty_max) > 0 ? Number(simple.qty_max) : null,
			reason: canBuy ? null : !(simple.price_toman > 0) ? 'no_price'
				: !simple.in_stock ? 'out_of_stock' : 'not_purchasable',
		};
	}
	const rows = compatible(payload, clean);
	if (!rows.length) return { ...base, status: 'invalid', reason: 'no_variation' };
	if (Object.keys(clean).length < groups.length) {
		const [min, max] = priceRange(rows);
		return {
			...base, status: Object.keys(clean).length ? 'partial' : 'none',
			priceMin: min, priceMax: max,
			inStock: rows.some((v) => v.enabled && v.in_stock),
		};
	}
	const buyable = (v) => v.enabled && v.purchasable && v.in_stock && v.price_toman > 0;
	const chosen = rows.find(buyable) || rows.find((v) => v.enabled) || rows[0];
	const canBuy = buyable(chosen);
	return {
		...base, status: canBuy ? 'matched' : 'unavailable',
		variationId: chosen.id, priceToman: chosen.price_toman ?? null,
		regularPriceToman: chosen.regular_price_toman ?? null,
		priceMin: chosen.price_toman ?? null, priceMax: chosen.price_toman ?? null,
		inStock: !!chosen.in_stock, canBuy,
		reason: canBuy ? null : (!chosen.enabled ? 'disabled'
			: !(chosen.price_toman > 0) ? 'no_price'
			: !chosen.in_stock ? 'out_of_stock' : 'not_purchasable'),
		sku: chosen.sku || null, image: chosen.image || null,
		qtyMin: Math.max(1, Number(chosen.qty_min) || 1),
		qtyMax: Number(chosen.qty_max) > 0 ? Number(chosen.qty_max) : null,
	};
}

/** Pure mirror of VariationStateService::optionStates(). */
export function optionStates(payload, selection = {}) {
	const out = {};
	for (const group of payload.groups || []) {
		out[group.key] = {};
		for (const option of group.options) {
			if (selection[group.key] === option.value) {
				out[group.key][option.value] = 'selected';
				continue;
			}
			const rows = compatible(payload, { ...selection, [group.key]: option.value });
			if (!rows.length) {
				out[group.key][option.value] = 'incompatible';
				continue;
			}
			const anyBuyable = rows.some((v) => v.enabled && v.purchasable
				&& v.in_stock && v.price_toman > 0);
			out[group.key][option.value] =
				anyBuyable && !payload.inquiry ? 'available' : 'unavailable';
		}
	}
	return out;
}

function priceText(state) {
	if (state.status === 'inquiry') return 'نیاز به استعلام قیمت';
	if (state.priceToman > 0) return formatToman(state.priceToman);
	if (state.priceMin > 0 && state.priceMax > state.priceMin) {
		return `${formatToman(state.priceMin)} تا ${formatToman(state.priceMax)}`;
	}
	if (state.priceMin > 0) return formatToman(state.priceMin);
	return state.status === 'unavailable' ? 'ناموجود' : 'نیاز به استعلام قیمت';
}

const REASON_TEXT = {
	out_of_stock: 'این ترکیب ناموجود است.',
	no_price: 'برای این ترکیب قیمت ثبت نشده است؛ استعلام بگیرید.',
	disabled: 'این ترکیب فعال نیست.',
	not_purchasable: 'این ترکیب قابل خرید نیست.',
	no_variation: 'این ترکیب وجود ندارد.',
};

export function initVariationPicker(root, options = {}) {
	if (!root) return null;
	const doc = root.ownerDocument || globalThis.document;
	const island = root.querySelector('[data-jaam-variation-data]');
	let payload = { groups: [], variations: [], inquiry: false };
	try { payload = JSON.parse(island?.textContent || '{}'); } catch { /* server state stands */ }
	const form = root.querySelector('[data-jaam-buy-form]');
	const fetchFn = options.fetchFn || globalThis.fetch?.bind(globalThis);
	const toast = { show: (...args) => (options.toast
		|| globalThis.window?.jaamUi?.toast)?.show?.(...args) };
	let selection = {};
	try { selection = JSON.parse(root.dataset.selection || '{}'); } catch { selection = {}; }
	let pending = false;
	let classicFallback = false;

	const all = (sel) => [...root.querySelectorAll(sel)];
	const message = (text) => {
		for (const el of all('[data-jaam-variation-message]')) el.textContent = text || '';
	};

	function render(state) {
		const states = optionStates(payload, state.selection);
		for (const el of all('[data-jaam-option]')) {
			const s = states[el.dataset.group]?.[el.dataset.value] || 'available';
			el.dataset.state = s;
			el.classList.toggle('is-selected', s === 'selected');
			el.classList.toggle('is-unavailable', s === 'unavailable');
			el.classList.toggle('is-incompatible', s === 'incompatible');
			if (s === 'incompatible') {
				el.setAttribute('aria-disabled', 'true');
				el.removeAttribute('href');
			} else {
				el.removeAttribute('aria-disabled');
				if (el.dataset.href) el.setAttribute('href', el.dataset.href);
			}
			if (s === 'selected') el.setAttribute('aria-current', 'true');
			else el.removeAttribute('aria-current');
		}
		for (const el of all('[data-jaam-price]')) el.textContent = priceText(state);
		for (const el of all('[data-jaam-stock]')) {
			el.textContent = state.status === 'inquiry' ? 'استعلامی'
				: state.inStock ? 'موجود' : 'ناموجود';
		}
		if (state.sku) {
			for (const el of all('[data-jaam-sku]')) el.textContent = state.sku;
		}
		if (state.image?.src) {
			const img = root.querySelector('[data-jaam-main-image]');
			if (img) { img.src = state.image.src; img.alt = state.image.alt || img.alt; }
		}
		if (form) {
			const variationInput = form.querySelector('[name="variation_id"]');
			if (variationInput) variationInput.value = state.variationId || '';
			for (const group of payload.groups || []) {
				const input = form.querySelector(`[name="attribute_${group.key}"]`);
				if (input) input.value = state.selection[group.key] || '';
			}
		}
		for (const btn of all('[data-jaam-buy]')) {
			btn.disabled = pending || state.status === 'unavailable'
				|| state.status === 'invalid';
			btn.setAttribute('aria-busy', pending ? 'true' : 'false');
			btn.textContent = pending ? 'در حال افزودن…'
				: state.canBuy ? 'افزودن به سبد خرید'
				: state.status === 'unavailable' ? 'ناموجود'
				: 'انتخاب گزینه‌ها';
			btn.dataset.state = state.status;
		}
		message(state.status === 'unavailable' || state.status === 'invalid'
			? REASON_TEXT[state.reason] || '' : '');
		const qtyEl = form?.querySelector?.('[name="quantity"]');
		if (qtyEl) {
			qtyEl.min = String(Math.max(1, Number(state.qtyMin) || 1));
			if (Number(state.qtyMax) > 0) qtyEl.max = String(state.qtyMax);
			else qtyEl.removeAttribute?.('max');
			const current = Number(qtyEl.value) || Number(qtyEl.min);
			qtyEl.value = String(Math.min(
				Number(state.qtyMax) > 0 ? Number(state.qtyMax) : current,
				Math.max(Number(qtyEl.min), current)));
		}
		root.dataset.variationState = state.status;
		return state;
	}

	let state = render(computeState(payload, selection));

	if (!payload.truncated) {
		for (const el of all('[data-jaam-option]')) {
			el.dataset.href = el.getAttribute('href') || '';
			el.addEventListener('click', (event) => {
				event.preventDefault();
				if (pending) return;
				const { group, value } = el.dataset;
				if (el.dataset.state === 'incompatible') {
					message('این گزینه با انتخاب‌های دیگر سازگار نیست.');
					return;
				}
				selection = { ...selection };
				if (selection[group] === value) delete selection[group];
				else selection[group] = value;
				state = render(computeState(payload, selection));
				const url = new URL(globalThis.location.href);
				for (const g of payload.groups || []) {
					if (selection[g.key]) url.searchParams.set(`attribute_${g.key}`, selection[g.key]);
					else url.searchParams.delete(`attribute_${g.key}`);
				}
				globalThis.history?.replaceState(null, '', url);
			});
		}
	}

	function setPending(on) {
		pending = on;
		render(state);
	}

	async function postAdd(body, nonce, idempotencyKey) {
		return fetchFn(form.dataset.endpoint, {
			method: 'POST', credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': nonce, 'Idempotency-Key': idempotencyKey,
			},
			body: JSON.stringify(body),
		});
	}

	async function addToCart() {
		if (!state.canBuy || pending) {
			if (!state.canBuy && state.firstIncomplete) {
				const groupEl = root.querySelector(
					`[data-jaam-group="${state.firstIncomplete}"]`);
				groupEl?.scrollIntoView?.({ behavior: 'smooth', block: 'center' });
				groupEl?.classList.add('is-highlighted');
				groupEl?.querySelector('[data-jaam-option]')?.focus?.();
			}
			return;
		}
		if (!form?.dataset.endpoint || !fetchFn || classicFallback) {
			form?.submit?.();
			return;
		}
		const qtyInput = form.querySelector('[name="quantity"]');
		const qtyMin = Math.max(1, Number(state.qtyMin) || Number(qtyInput?.min) || 1);
		const qtyMax = Number(state.qtyMax) > 0 ? Number(state.qtyMax)
			: (Number(qtyInput?.max) > 0 ? Number(qtyInput.max) : null);
		let quantity = Math.max(qtyMin,
			Number(qtyInput?.value) || qtyMin);
		if (qtyMax !== null) quantity = Math.min(qtyMax, quantity);
		// Governing body only: never a price (05/04 §2.2).
		const attributes = {};
		for (const [key, value] of Object.entries(state.selection)) {
			attributes[`attribute_${key}`] = value;
		}
		// Unified Store first (phase-6 integration): nonce,
		// idempotency, cart mirror and price_changed live there.
		const store = options.store || globalThis.window?.jaamStore;
		if (typeof store?.addToCart === 'function') {
			setPending(true);
			try {
				const result = await store.addToCart({
					productId: Number(form.dataset.productId),
					variationId: state.variationId || undefined,
					attributes, quantity,
					expectedPriceToman: state.priceToman || undefined,
				});
				if (result?.price_changed && result.unitPriceToman > 0) {
					for (const el of all('[data-jaam-price]')) {
						el.textContent = formatToman(result.unitPriceToman);
					}
					toast.show(`قیمت به‌روز شد: ${formatToman(result.unitPriceToman)}`);
				} else {
					toast.show('به سبد خرید اضافه شد.');
				}
			} catch (err) {
				// Store already toasted when messageFa is present.
				if (!err?.messageFa) {
					toast.show('افزودن به سبد انجام نشد؛ دوباره تلاش کنید.',
						{ type: 'error' });
				}
			} finally {
				setPending(false);
			}
			return;
		}
		const body = {
			product_id: Number(form.dataset.productId),
			quantity,
		};
		if (state.variationId) body.variation_id = state.variationId;
		if (Object.keys(attributes).length) body.attributes = attributes;
		const idempotencyKey = globalThis.crypto?.randomUUID?.()
			|| `jaam-${Date.now()}-${Math.random().toString(16).slice(2)}`;
		setPending(true);
		try {
			let response = await postAdd(body, form.dataset.nonce || '', idempotencyKey);
			let data = await response.json().catch(() => ({}));
			if (response.status === 403 && (data?.error?.code || data?.code) === 'nonce_expired'
				&& form.dataset.stateEndpoint) {
				const stateResponse = await fetchFn(form.dataset.stateEndpoint, {
					method: 'GET', credentials: 'same-origin',
				});
				const freshNonce = stateResponse.headers?.get?.('X-WP-Nonce')
					|| (await stateResponse.json().catch(() => ({})))?.nonce || '';
				response = await postAdd(body, freshNonce, idempotencyKey);
				data = await response.json().catch(() => ({}));
			}
			if (response.status === 404 && (data?.error?.code || data?.code) === 'rest_no_route') {
				classicFallback = true;
				setPending(false);
				form.submit?.();
				return;
			}
			if (!response.ok) {
				const fresh = data?.error?.details?.price_toman
					?? data?.details?.price_toman ?? data?.price_toman;
				if (fresh > 0) {
					for (const el of all('[data-jaam-price]')) {
						el.textContent = formatToman(fresh);
					}
					toast.show('قیمت یا موجودی تغییر کرده است؛ مقدار تازه نشان داده شد.',
						{ type: 'error' });
				} else {
					toast.show(data?.error?.message_fa || data?.message || 'افزودن به سبد انجام نشد؛ دوباره تلاش کنید.',
						{ type: 'error' });
				}
				return;
			}
			if (data?.price_changed && data?.price_toman > 0) {
				for (const el of all('[data-jaam-price]')) {
					el.textContent = formatToman(data.price_toman);
				}
				toast.show(`قیمت به‌روز شد: ${formatToman(data.price_toman)}`);
			} else {
				toast.show('به سبد خرید اضافه شد.');
			}
		} catch {
			toast.show('ارتباط قطع شد؛ افزودن به سبد انجام نشد.', { type: 'error' });
		} finally {
			setPending(false);
		}
	}

	for (const btn of all('[data-jaam-buy]')) {
		btn.addEventListener('click', (event) => {
			event.preventDefault();
			addToCart();
		});
	}
	form?.addEventListener('submit', (event) => {
		if (classicFallback) return;
		event.preventDefault();
		addToCart();
	});

	return {
		getState: () => state,
		select(next) {
			selection = { ...next };
			state = render(computeState(payload, selection));
			return state;
		},
		addToCart,
	};
}

if (typeof document !== 'undefined') {
	const rootEl = document.querySelector('[data-jaam-product]');
	if (rootEl) initVariationPicker(rootEl);
}
