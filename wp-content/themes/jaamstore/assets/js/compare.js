/**
 * Compare page (JS-P6-T13/T14; plan 06/02 §2.3–§2.4). Filters
 * (only-differences + normalized Persian spec search) run on the
 * rendered board with no network and compose as an intersection.
 * Add/remove rebuilds the board from the same page fragment (the
 * governing REST has no board endpoint; ids ride the page URL),
 * preserving filter state and horizontal scroll; a failed
 * rebuild keeps the previous board and toasts. Add-to-cart goes
 * through the Store/server validation (doc 01 §6.1) and a price
 * change is announced with the fresh price in the header.
 */

import {
	readCompareIds, removeFromCompare, resolveStore, showToast,
	subscribeStore,
} from './compare-store.js?ver=1.0.0+8c5a9042';

/** Persian search normalization (ی/ي، ک/ك، ZWNJ, digits, case). */
export function normalizeFa(text) {
	return String(text ?? '')
		.replace(/[۰-۹]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d))
		.replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d))
		.replace(/ي/g, 'ی').replace(/ك/g, 'ک').replace(/ة/g, 'ه')
		.replace(/‌/g, ' ')
		.toLowerCase()
		.replace(/\s+/g, ' ')
		.trim();
}

/**
 * Pure filter decision for one row (unit-tested without DOM):
 * visible iff (not diff-only or row differs) and search matches
 * the normalized label+values haystack.
 */
export function rowVisible(row, { diffOnly = false, query = '' } = {}) {
	if (diffOnly && !row.diff) return false;
	const q = normalizeFa(query);
	return q === '' || normalizeFa(row.search).includes(q);
}

export function initComparePage(root, options = {}) {
	const doc = options.document || root?.ownerDocument || globalThis.document;
	const page = root || doc?.querySelector('[data-compare-page]');
	if (!page) return null;
	let store = resolveStore(options);
	const fetchFn = options.fetch || globalThis.fetch;
	let rebuilding = false;
	let sharedTouched = false; // visitor acted on ?ids= board
	let queuedIds = null;
	let rebuildPromise = null;

	const diffEl = () => page.querySelector('[data-compare-diff]');
	const searchEl = () => page.querySelector('[data-compare-search]');
	const boardEl = () => page.querySelector('.comparison-board');

	function applyFilters() {
		const state = {
			diffOnly: Boolean(diffEl()?.checked),
			query: searchEl()?.value || '',
		};
		let visible = 0;
		for (const group of page.querySelectorAll('.compare-group')) {
			let groupVisible = 0;
			for (const row of group.querySelectorAll('.compare-spec')) {
				const show = rowVisible(
					{ diff: row.dataset.diff === '1', search: row.dataset.search || '' },
					state);
				row.hidden = !show;
				if (show) groupVisible++;
			}
			group.hidden = groupVisible === 0;
			visible += groupVisible;
		}
		const empty = page.querySelector('[data-compare-filter-empty]');
		if (empty) {
			empty.hidden = visible > 0
				|| !page.querySelector('.compare-spec');
		}
		return visible;
	}

	function renderedIds() {
		const raw = page.querySelector('[data-board-ids]')?.dataset.boardIds || '';
		return raw.split(',').map(Number).filter((id) => id > 0);
	}

	// Rebuild preserves filter/search values, group open
	// state, board scroll and focus (fix round 1 item 4):
	// the controls live inside the replaced fragment, so
	// their state is captured before and restored after.
	// A change arriving mid-rebuild is queued (latest ids
	// win), never dropped.
	function captureUi() {
		const active = doc.activeElement;
		let focus = null;
		if (active && page.contains?.(active)) {
			for (const attr of ['data-compare-search', 'data-compare-diff',
				'data-compare-remove', 'data-compare-cart',
				'data-compare-add', 'data-compare-filter-clear']) {
				if (active.hasAttribute?.(attr)) {
					focus = { attr, value: active.getAttribute(attr),
						start: active.selectionStart ?? null };
					break;
				}
			}
		}
		return {
			diffOnly: Boolean(diffEl()?.checked),
			query: searchEl()?.value || '',
			groups: [...page.querySelectorAll('.compare-group')].map(
				(g) => [g.querySelector('summary')?.textContent?.trim(), g.open]),
			scrollLeft: boardEl()?.scrollLeft || 0,
			focus,
		};
	}
	function restoreUi(ui) {
		if (diffEl()) diffEl().checked = ui.diffOnly;
		if (searchEl()) searchEl().value = ui.query;
		const openByTitle = new Map(ui.groups);
		for (const group of page.querySelectorAll('.compare-group')) {
			const title = group.querySelector('summary')
				?.textContent?.trim();
			if (openByTitle.has(title)) group.open = openByTitle.get(title);
		}
		applyFilters();
		const board = boardEl();
		if (board) board.scrollLeft = ui.scrollLeft;
		if (ui.focus) {
			const { attr, value, start } = ui.focus;
			const target = page.querySelector(value
				? `[${attr}="${value}"]` : `[${attr}]`)
				|| page.querySelector('[data-compare-remove]')
				|| page.querySelector('[data-compare-add]')
				|| board;
			target?.focus?.();
			if (start !== null && target?.setSelectionRange) {
				try { target.setSelectionRange(start, start); } catch { /* noop */ }
			}
		}
	}

	async function rebuildOnce(ids) {
		const ui = captureUi();
		try {
			const url = new URL(page.dataset.compareUrl || globalThis.location.href,
				globalThis.location?.href || 'http://localhost/');
			if (ids.length) url.searchParams.set('ids', ids.join(','));
			else url.searchParams.delete('ids');
			const response = await fetchFn(url.toString(),
				{ headers: { Accept: 'text/html' } });
			if (!response.ok) throw new Error('rebuild failed');
			const html = await response.text();
			const parsed = new (options.DOMParser || globalThis.DOMParser)()
				.parseFromString(html, 'text/html');
			const fresh = parsed.querySelector('[data-compare-dynamic]');
			const current = page.querySelector('[data-compare-dynamic]');
			if (!fresh || !current) throw new Error('rebuild failed');
			current.replaceChildren(...[...fresh.childNodes]
				.map((node) => doc.importNode(node, true)));
			restoreUi(ui);
			// Back-to-0 rebuild replaced the suggestions
			// rail node: repopulate + rebind it (item 1),
			// and keep the picker category select honest.
			if (page.querySelector('[data-compare-suggestions]')) {
				loadPicker().then((picker) => {
					picker?.refreshSuggestions?.();
					picker?.syncCategorySelect?.();
				});
			}
			globalThis.history?.replaceState?.(null, '', url.toString());
			return true;
		} catch {
			// Previous board stays; never a silent empty table.
			showToast(options, globalThis.navigator?.onLine === false
				? 'اتصال اینترنت قطع است'
				: 'به‌روزرسانی جدول انجام نشد؛ دوباره تلاش کنید');
			return false;
		}
	}

	function rebuild(ids) {
		if (rebuilding) {
			queuedIds = ids; // latest intent wins, never lost
			return rebuildPromise;
		}
		rebuilding = true;
		rebuildPromise = (async () => {
			let result = await rebuildOnce(ids);
			while (queuedIds) {
				const next = queuedIds;
				queuedIds = null;
				if (next.join(',') !== renderedIds().join(',')) {
					result = await rebuildOnce(next);
				}
			}
			rebuilding = false;
			return result;
		})();
		return rebuildPromise;
	}

	async function syncFromStore(ids) {
		const current = renderedIds();
		if (ids.join(',') !== current.join(',')) await rebuild(ids);
	}

	page.addEventListener('input', (event) => {
		if (event.target.matches?.('[data-compare-search],[data-compare-diff]')) {
			applyFilters();
		}
	});
	page.addEventListener('change', (event) => {
		if (event.target.matches?.('[data-compare-diff]')) applyFilters();
	});
	// Picker is a budgeted lazy chunk (fix round 1 item 1):
	// it loads on first add intent or when the suggestions
	// rail approaches the viewport, not in first load.
	let pickerPromise = null;
	const loadPicker = () => {
		pickerPromise ??= import('./compare-picker.js?ver=1.0.0+8c5a9042')
			.then(({ initComparePicker }) => initComparePicker(
				doc.querySelector('[data-compare-picker]'),
				{ ...options, store }))
			.catch(() => { pickerPromise = null; return null; });
		return pickerPromise;
	};
	const rail = page.querySelector('[data-compare-suggestions]');
	if (rail && globalThis.IntersectionObserver) {
		const observer = new IntersectionObserver((entries) => {
			if (entries.some((e) => e.isIntersecting)) {
				observer.disconnect();
				loadPicker();
			}
		}, { rootMargin: '200px' });
		observer.observe(rail);
	}
	page.addEventListener('click', async (event) => {
		const add = event.target.closest?.('[data-compare-add]');
		if (add) {
			const picker = await loadPicker();
			picker?.open?.(add);
			return;
		}
		const clear = event.target.closest?.('[data-compare-filter-clear]');
		if (clear) {
			if (diffEl()) diffEl().checked = false;
			if (searchEl()) searchEl().value = '';
			applyFilters();
			searchEl()?.focus();
			return;
		}
		const remove = event.target.closest?.('[data-compare-remove]');
		if (remove) {
			const removeId = Number(remove.dataset.compareRemove);
			if (!readCompareIds(store).includes(removeId)) {
				// Shared-board product not in the visitor's
				// list: drop it from this board only. Record
				// the act before the rebuild so a Store load
				// landing mid/after it cannot wipe the rest
				// of the shared board (fix round 3 item 3).
				sharedTouched = true;
				await rebuild(renderedIds().filter((id) => id !== removeId));
				return;
			}
			const result = await removeFromCompare(store, removeId, options);
			if (result.ok) await syncFromStore(readCompareIds(store));
			return;
		}
		const cart = event.target.closest?.('[data-compare-cart]');
		if (cart) {
			const id = Number(cart.dataset.compareCart);
			if (!store || typeof store.addToCart !== 'function') {
				showToast(options, 'این قابلیت هنوز فعال نشده است');
				return;
			}
			if (cart.getAttribute?.('aria-disabled') === 'true') return;
			cart.setAttribute('aria-disabled', 'true');
			try {
				const labelText = page.querySelector(
					`[data-price-label="${id}"]`)?.textContent || '';
				const digits = labelText.replace(/[۰-۹]/g,
					(d) => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d)).replace(/[^0-9]/g, '');
				const result = await store.addToCart({
					productId: id,
					expectedPriceToman: digits ? Number(digits) : undefined,
				});
				if (result?.priceLabel) {
					const label = page.querySelector(`[data-price-label="${id}"]`);
					if (label) label.textContent = result.priceLabel;
				}
				showToast(options, (result?.priceChanged ?? result?.price_changed)
					? `قیمت تغییر کرده است؛ قیمت تازه: ${result.priceLabel || ''}`
					: result?.message || 'به سبد خرید اضافه شد', 'success');
			} catch (err) {
				if (err?.priceLabel) {
					const label = page.querySelector(`[data-price-label="${id}"]`);
					if (label) label.textContent = err.priceLabel;
				}
				if (!err?.messageFa) showToast(options,
					'افزودن به سبد انجام نشد؛ دوباره تلاش کنید');
			} finally {
				cart.removeAttribute?.('aria-disabled');
			}
		}
	});

	applyFilters();
	// Shared ?ids= link is deterministic (item 7): the
	// server-rendered shared board stays until the visitor
	// acts — initial Store load (whenever it lands) never
	// rebuilds it away to the visitor's own/empty list.
	// Without ?ids=, the Store list is the truth, but only
	// once loaded: a not-yet-loaded empty snapshot must not
	// clear a rendered board either.
	const sharedIds = (() => {
		try {
			const raw = new URL(globalThis.location?.href || '',
				'http://localhost/').searchParams.get('ids') || '';
			return raw.split(',').map(Number).filter((id) => id > 0);
		} catch { return []; }
	})();
	let baseline = null; // visitor ids at first loaded snapshot
	let preLoadAdded = []; // picker adds settled before load
	const onStoreIds = (ids, state) => {
		const loaded = state?.loaded
			?? store?.getState?.()?.loaded ?? ids.length > 0;
		if (!loaded) {
			// Add-before-load (fix4 #4): remember ids the visitor
			// added to a shared board; first snapshot equality
			// must not swallow them (remove had sharedTouched).
			if (sharedIds.length && baseline === null) {
				preLoadAdded = ids.filter((id) => !sharedIds.includes(id));
			}
			return;
		}
		if (baseline === null) {
			baseline = ids.join(',');
			if (sharedIds.length) {
				const added = preLoadAdded.filter((id) => ids.includes(id)
					&& !renderedIds().includes(id));
				preLoadAdded = [];
				if (added.length) {
					rebuild([...renderedIds(), ...added].slice(0, 4));
					return;
				}
				if (sharedTouched
					|| renderedIds().join(',') === sharedIds.join(',')) {
					return; // shared board (as left by visitor) stands
				}
			}
		}
		syncFromStore(ids);
	};
	const initial = readCompareIds(store);
	if (store && initial.length) onStoreIds(initial, store.getState?.());
	const unsubscribe = subscribeStore(store, onStoreIds);
	// Store may land after this entry (dynamic import in main).
	globalThis.window?.addEventListener?.('jaam:store-ready', () => {
		store = resolveStore(options);
		const ids = readCompareIds(store);
		if (ids.length) onStoreIds(ids, store.getState?.());
	});
	return { applyFilters, rebuild, syncFromStore, destroy: unsubscribe };
}

if (typeof document !== 'undefined'
	&& document.querySelector('[data-compare-page]')) {
	initComparePage(document.querySelector('[data-compare-page]'));
}
