/**
 * Floating compare tray (JS-P6-T15; plan 06/02 §2.1; fix
 * round 1 items 1/4). Reads the list only from the phase-6
 * Store; visible with >=1 product, shell rendered only on
 * tray routes (home/shop/categories/wishlist/daily — never
 * cart/checkout/account/content/compare). Collapsed/expanded
 * is a per-browser-session preference: adding a product
 * never re-expands a tray the user collapsed. Stacking above
 * mobile nav / sticky buy is the phase-1 bars contract
 * (ui/bars.js + --jaam-*-h); this file only reports
 * preference. No compare-store/catalog-client imports: the
 * tray is a budgeted lazy chunk and talks to the Store +
 * catalog ids endpoint directly (ids capped at 4 here too).
 */

const PREF_KEY = 'jaam-compare-tray-capsule';
const faDigits = (value) => String(value)
	.replace(/[0-9]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d]);

export function initCompareTray(root, options = {}) {
	const doc = options.document || root?.ownerDocument || globalThis.document;
	const el = root || doc?.querySelector('[data-compare-tray]');
	if (!el) return null;
	const store = options.store || globalThis.window?.jaamStore || null;
	const restBase = options.restBase
		|| globalThis.window?.jaamConfig?.restBase
		|| el.dataset.restBase || '';
	const fetchFn = options.fetch || globalThis.fetch;
	const storage = options.sessionStorage || globalThis.sessionStorage;
	const listEl = el.querySelector('[data-tray-products]');
	const counterEl = el.querySelector('[data-tray-counter]');
	const toggleEl = el.querySelector('[data-tray-toggle]');
	let collapsed = false;
	try { collapsed = storage?.getItem(PREF_KEY) === '1'; } catch { /* private mode */ }
	let lastKey = '';
	let cards = new Map();
	let catalogKnownIds = new Set();

	const readIds = () => {
		const ids = store?.getState?.()?.compare?.ids
			?? store?.state?.compare?.ids ?? [];
		return Array.isArray(ids) ? ids.slice(0, 4) : [];
	};

	function applyCollapsed() {
		el.classList.toggle('is-user-capsule', collapsed);
		toggleEl?.setAttribute('aria-expanded', String(!collapsed));
		toggleEl?.setAttribute('aria-label',
			collapsed ? 'باز کردن نوار مقایسه' : 'کوچک کردن نوار مقایسه');
		globalThis.window?.jaamUi?.bars?.setTrayPreferred?.(!collapsed);
	}

	function renderCards(ids) {
		if (!listEl) return;
		// Focus survives re-render: same remove button, else
		// the next one, else the tray toggle (never body).
		const active = doc.activeElement;
		const focusId = active && el.contains?.(active)
			? active.dataset?.trayRemove : null;
		listEl.replaceChildren(...ids.map((id) => {
			const card = cards.get(id);
			const item = doc.createElement('div');
			item.dataset.trayItem = String(id);
			if (card?.image?.src) {
				const img = doc.createElement('img');
				img.src = card.image.src;
				img.alt = '';
				img.width = 37;
				img.height = 37;
				img.loading = 'lazy';
				item.append(img);
			}
			const name = doc.createElement('span');
			// Never an empty label: before the catalog answers
			// (or for a deleted product) the id names it, and
			// it stays removable either way.
			// «حذف‌شده» only for an id the catalog actually
			// answered about (item 7): a freshly added id
			// awaiting its first response is «محصول N».
			name.textContent = card?.short_name || card?.title
				|| (catalogKnownIds.has(id) ? 'محصول حذف‌شده'
					: `محصول ${faDigits(id)}`);
			const remove = doc.createElement('button');
			remove.type = 'button';
			remove.dataset.trayRemove = String(id);
			remove.setAttribute('aria-label',
				`حذف «${name.textContent}» از مقایسه`);
			remove.textContent = '×';
			item.append(name, remove);
			return item;
		}));
		if (focusId) {
			(el.querySelector(`[data-tray-remove="${focusId}"]`)
				|| el.querySelector('[data-tray-remove]')
				|| toggleEl)?.focus?.();
		}
	}

	async function render(ids) {
		el.hidden = ids.length === 0;
		if (counterEl) {
			counterEl.textContent = `${faDigits(ids.length)} از ۴ محصول`;
		}
		applyCollapsed();
		globalThis.window?.jaamUi?.bars?.update?.();
		const key = ids.join(',');
		if (!ids.length || key === lastKey) {
			if (ids.length) renderCards(ids);
			return;
		}
		lastKey = key;
		renderCards(ids); // names fill in when the catalog answers
		if (!restBase || !fetchFn) return;
		try {
			const response = await fetchFn(
				`${restBase.replace(/\/$/, '')}/catalog`
				+ `?context=catalog&ids=${encodeURIComponent(ids.join(','))}`,
				{ headers: { Accept: 'application/json' },
					credentials: 'same-origin' });
			if (!response.ok) throw new Error('catalog failed');
			const payload = await response.json();
			if (key !== lastKey) return; // stale response
			cards = new Map(((payload.data || payload).items || [])
				.map((item) => [item.id, item]));
			catalogKnownIds = new Set(ids);
			renderCards(ids);
		} catch {
			// Tray stays usable (counter + remove by id); the
			// next Store change retries. No fake names.
			if (key === lastKey) lastKey = '';
		}
	}

	let busy = false;
	el.addEventListener('click', async (event) => {
		const removeBtn = event.target.closest?.('[data-tray-remove]');
		if (removeBtn) {
			if (busy) return;
			busy = true;
			// aria-disabled, not disabled: the focused
			// button must not drop focus to body (item 5).
			removeBtn.setAttribute('aria-disabled', 'true');
			try {
				await store?.toggleCompare?.(
					Number(removeBtn.dataset.trayRemove));
			} catch { /* Store toasted + rolled back */ }
			busy = false;
			render(readIds());
			return;
		}
		const clearBtn = event.target.closest?.('[data-tray-clear]');
		if (clearBtn) {
			if (busy) return;
			busy = true;
			clearBtn.setAttribute('aria-disabled', 'true');
			try { await store?.clearCompare?.(); } catch { /* toasted */ }
			busy = false;
			clearBtn.removeAttribute?.('aria-disabled');
			render(readIds());
			// Clear button may now be in a hidden tray: land
			// focus on the toggle if the tray emptied.
			if (el.hidden) {
				doc.querySelector('[data-jaam-compare],'
					+ '[data-jaam-card-action="compare"]')?.focus?.();
			}
			return;
		}
		if (event.target.closest?.('[data-tray-toggle]')) {
			collapsed = !collapsed;
			try { storage?.setItem(PREF_KEY, collapsed ? '1' : '0'); } catch { /* ignore */ }
			applyCollapsed();
			globalThis.window?.jaamUi?.bars?.update?.();
		}
	});

	const unsubscribe = store?.subscribe
		? store.subscribe((snap) => render(
			(snap?.compare?.ids || []).slice(0, 4)))
		: () => {};
	render(readIds());
	return {
		render,
		destroy: unsubscribe,
		get collapsed() { return collapsed; },
	};
}

if (typeof document !== 'undefined'
	&& document.querySelector('[data-compare-tray]')) {
	initCompareTray(document.querySelector('[data-compare-tray]'));
}
