/**
 * Compare product picker (JS-P6-T16; plan 06/02 §2.5). A native
 * <dialog> opened with showModal() through the phase-1 modal
 * manager (top-layer, focus trap + return, scroll lock; Toast
 * popover stays above it and clickable). Data is the governing
 * catalog mode: context=catalog, q, category, per_page=24 —
 * never the header-search limit mode. Debounce is the named
 * timings.js constant; the previous request is aborted.
 * Selecting keeps the modal open unless the 4-product cap filled.
 */

import {
	addToCompare, faDigits, fetchCatalog, readCompareIds,
	resolveStore, showToast,
} from './compare-store.js?ver=1.0.0+c5f3b1ae';
import { COMPARE_PICKER_DEBOUNCE_MS }
	from './timings.js?ver=1.0.0+c5f3b1ae';

export const PICKER_PER_PAGE = 24;
export const SUGGESTIONS_MAX = 8;

export function pickerParams({ q = '', category = '', page = 1 } = {}) {
	const params = { context: 'catalog', per_page: PICKER_PER_PAGE, page };
	// Catalog q under 2 chars is an empty result by contract;
	// omit it so a half-typed query still lists products.
	if (q.trim().length >= 2) params.q = q.trim();
	if (category) params.category = category;
	return params;
}

/** Same-category suggestions (fix round 1 item 18): the
 * board's first product category_slug, server-rendered as
 * data-category-slug by template-compare.php. */
export function boardCategorySlug(doc) {
	return doc?.querySelector?.('[data-category-slug]')
		?.dataset?.categorySlug || '';
}

export function suggestionParams(slug = '') {
	const params = {
		context: 'catalog', per_page: PICKER_PER_PAGE, page: 1,
		in_stock: 1,
	};
	if (slug) params.category = slug;
	return params;
}

export function priceLabel(item) {
	if (item?.price?.is_inquiry || item?.price?.price_toman == null) {
		return 'استعلامی';
	}
	return `${faDigits(Number(item.price.price_toman).toLocaleString('en-US'))} تومان`;
}

export function initComparePicker(root, options = {}) {
	const doc = options.document || root?.ownerDocument || globalThis.document;
	const dialog = root || doc?.querySelector('[data-compare-picker]');
	if (!dialog) return null;
	let store = resolveStore(options);
	globalThis.window?.addEventListener?.('jaam:store-ready', () => {
		store = resolveStore(options);
	});
	const restBase = dialog.dataset.restBase || '';
	const searchEl = dialog.querySelector('[data-picker-search]');
	const categoryEl = dialog.querySelector('[data-picker-category]');
	const itemsEl = dialog.querySelector('[data-picker-items]');
	const stateEl = dialog.querySelector('[data-picker-state]');
	const pageEl = dialog.querySelector('[data-picker-page]');
	let page = 1;
	let totalPages = 1;
	let categoryTouched = false;
	let controller = null;
	let timer = null;
	let lastItems = [];

	function setState(html, retry = false) {
		if (!stateEl) return;
		stateEl.replaceChildren();
		if (!html) { stateEl.hidden = true; return; }
		stateEl.hidden = false;
		const p = doc.createElement('p');
		p.textContent = html;
		stateEl.append(p);
		if (retry) {
			const btn = doc.createElement('button');
			btn.type = 'button';
			btn.className = 'button';
			btn.dataset.pickerRetry = '';
			btn.textContent = 'تلاش دوباره';
			stateEl.append(btn);
		}
	}

	function renderItems(items) {
		lastItems = items;
		// Focus preservation (fix round 1 item 4): re-render
		// replaces the focused item/pager button; remember
		// where focus was and land it deterministically.
		const active = doc.activeElement;
		const focusItem = active && dialog.contains?.(active)
			? active.dataset?.pickerItem : null;
		const focusPager = active && dialog.contains?.(active)
			? (active.hasAttribute?.('data-picker-next') ? 'next'
				: active.hasAttribute?.('data-picker-prev') ? 'prev'
					: active.hasAttribute?.('data-picker-retry')
						? 'retry' : null)
			: null;
		const selected = new Set(readCompareIds(store));
		itemsEl.replaceChildren(...items.map((item) => {
			const btn = doc.createElement('button');
			btn.type = 'button';
			btn.className = 'picker-item';
			btn.dataset.pickerItem = String(item.id);
			const isSelected = selected.has(item.id);
			btn.disabled = isSelected;
			if (item.image?.src) {
				const img = doc.createElement('img');
				img.src = item.image.src;
				img.alt = '';
				img.width = 48;
				img.height = 48;
				img.loading = 'lazy';
				btn.append(img);
			}
			const name = doc.createElement('span');
			name.textContent = item.short_name || item.title || '';
			const meta = doc.createElement('small');
			meta.textContent = isSelected ? 'انتخاب‌شده'
				: !item.in_stock ? 'ناموجود' : priceLabel(item);
			btn.append(name, meta);
			return btn;
		}));
		if (pageEl) {
			pageEl.textContent = `صفحه ${faDigits(page)} از ${faDigits(totalPages)}`;
		}
		dialog.querySelector('[data-picker-prev]').disabled = page <= 1;
		dialog.querySelector('[data-picker-next]').disabled = page >= totalPages;
		if (focusItem) {
			const same = itemsEl.querySelector(
				`[data-picker-item="${focusItem}"]`);
			(same && !same.disabled ? same
				: itemsEl.querySelector(
					'[data-picker-item]:not([disabled])')
					|| searchEl)?.focus?.();
		} else if (focusPager) {
			const pager = dialog.querySelector(
				`[data-picker-${focusPager}]`);
			(pager && !pager.disabled ? pager
				: itemsEl.querySelector(
					'[data-picker-item]:not([disabled])')
					|| searchEl)?.focus?.();
		}
	}

	async function load() {
		controller?.abort();
		const mine = new AbortController();
		controller = mine;
		setState('');
		itemsEl.setAttribute('aria-busy', 'true');
		if (!lastItems.length) {
			itemsEl.replaceChildren(...Array.from({ length: 6 }, () => {
				const row = doc.createElement('div');
				row.className = 'picker-skeleton';
				row.setAttribute('aria-hidden', 'true');
				return row;
			}));
		}
		try {
			const data = await fetchCatalog(restBase, pickerParams({
				q: searchEl?.value || '',
				// Default to the board product's category
				// until the visitor picks a category manually.
				category: categoryTouched
					? (categoryEl?.value || '')
					: (categoryEl?.value || boardCategorySlug(doc)),
				page,
			}), { ...options, signal: controller.signal });
			totalPages = Math.max(1, Number(data.meta?.total_pages) || 1);
			renderItems(data.items || []);
			if (!(data.items || []).length) {
				setState(searchEl?.value
					? 'محصولی با این جستجو پیدا نشد.' : 'محصولی برای انتخاب نیست.');
			}
		} catch (err) {
			if (err?.name === 'AbortError') return;
			// Previous list and compare list stay untouched.
			renderItems(lastItems);
			setState(globalThis.navigator?.onLine === false
				? 'اتصال اینترنت قطع است.' : 'بارگذاری محصولات انجام نشد.', true);
		} finally {
			// An aborted request must not clear the fresh
			// request's aria-busy.
			if (controller === mine) itemsEl.removeAttribute('aria-busy');
		}
	}

	function schedule() {
		clearTimeout(timer);
		timer = setTimeout(() => { page = 1; load(); },
			options.debounceMs ?? COMPARE_PICKER_DEBOUNCE_MS);
	}

	function open(opener) {
		const modals = options.modals || globalThis.window?.jaamUi?.modals;
		if (modals?.open) modals.open(dialog, { opener });
		else if (!dialog.open) dialog.showModal?.();
		load();
	}
	function close() {
		const modals = options.modals || globalThis.window?.jaamUi?.modals;
		if (modals?.close) modals.close(dialog);
		else dialog.close?.();
	}

	doc.addEventListener('click', async (event) => {
		const opener = event.target.closest?.('[data-compare-add]');
		if (opener && !dialog.contains(opener)) { open(opener); return; }
		if (!dialog.contains(event.target)) return;
		if (event.target.closest?.('[data-picker-retry]')) { load(); return; }
		if (event.target.closest?.('[data-picker-clear-search]')) {
			if (searchEl) searchEl.value = '';
			page = 1;
			load();
			searchEl?.focus?.();
			return;
		}
		if (event.target.closest?.('[data-picker-prev]') && page > 1) {
			page--; load(); return;
		}
		if (event.target.closest?.('[data-picker-next]') && page < totalPages) {
			page++; load(); return;
		}
		const item = event.target.closest?.('[data-picker-item]');
		if (item && !item.disabled) {
			const result = await addToCompare(
				store, Number(item.dataset.pickerItem), options);
			renderItems(lastItems);
			if (result.ok && readCompareIds(store).length >= 4) close();
		}
	});
	searchEl?.addEventListener('input', schedule);
	categoryEl?.addEventListener('change', () => {
		categoryTouched = true; page = 1; load();
	});

	// Start-state suggestions rail (max 8, available products).
	const rail = doc.querySelector('[data-compare-suggestions]');
	if (rail && !rail.children.length) {
		const slug = boardCategorySlug(doc);
		fetchCatalog(restBase, suggestionParams(slug), options)
			.then(async (data) => {
				// Same-category first; never an empty rail
				// when the category has no other product.
				if (slug && !(data.items || []).length) {
					return fetchCatalog(
						restBase, suggestionParams(), options);
				}
				return data;
			}).then((data) => {
			const selected = new Set(readCompareIds(store));
			rail.replaceChildren(...(data.items || [])
				.filter((item) => !selected.has(item.id))
				.slice(0, SUGGESTIONS_MAX)
				.map((item) => {
					const btn = doc.createElement('button');
					btn.type = 'button';
					btn.className = 'picker-item';
					btn.dataset.suggestionItem = String(item.id);
					const name = doc.createElement('span');
					name.textContent = item.short_name || item.title || '';
					const meta = doc.createElement('small');
					meta.textContent = priceLabel(item);
					btn.append(name, meta);
					return btn;
				}));
		}).catch(() => { rail.hidden = true; });
		rail.addEventListener('click', async (event) => {
			const btn = event.target.closest?.('[data-suggestion-item]');
			if (btn && !btn.disabled) {
				btn.disabled = true;
				const result = await addToCompare(
					store, Number(btn.dataset.suggestionItem), options);
				if (result.ok) {
					// Marked selected in place; a second click
					// can no longer re-add or just toast.
					const meta = btn.querySelector('small');
					if (meta) meta.textContent = 'انتخاب‌شده';
					btn.setAttribute('aria-pressed', 'true');
					(rail.querySelector(
						'[data-suggestion-item]:not([disabled])')
						|| doc.querySelector('[data-compare-add]'))
						?.focus?.();
				} else {
					btn.disabled = false;
				}
			}
		});
	}

	return { open, close, load, renderItems };
}

if (typeof document !== 'undefined'
	&& document.querySelector('[data-compare-picker]')) {
	initComparePicker(document.querySelector('[data-compare-picker]'));
}
