/**
 * Floating compare tray (JS-P6-T15; plan 06/02 §2.1). Reads the
 * list only from the phase-6 Store; visible with >=1 product and
 * never on the compare page (server does not render it there).
 * Collapsed/expanded is a per-browser-session preference: adding
 * a product never re-expands a tray the user collapsed. Stacking
 * above mobile nav / sticky buy is the phase-1 bars contract
 * (ui/bars.js + --jaam-*-h); this file only reports preference.
 */

import {
	clearCompare, faDigits, fetchCatalog, readCompareIds,
	removeFromCompare, resolveStore, subscribeStore,
} from './compare-store.js?ver=1.0.0+d9f0f38d';

const PREF_KEY = 'jaam-compare-tray-capsule';

export function initCompareTray(root, options = {}) {
	const doc = options.document || root?.ownerDocument || globalThis.document;
	const el = root || doc?.querySelector('[data-compare-tray]');
	if (!el) return null;
	let store = resolveStore(options);
	const storage = options.sessionStorage || globalThis.sessionStorage;
	const listEl = el.querySelector('[data-tray-products]');
	const counterEl = el.querySelector('[data-tray-counter]');
	const toggleEl = el.querySelector('[data-tray-toggle]');
	let collapsed = false;
	try { collapsed = storage?.getItem(PREF_KEY) === '1'; } catch { /* private mode */ }
	let lastKey = '';
	let cards = new Map();

	function applyCollapsed() {
		el.classList.toggle('is-user-capsule', collapsed);
		toggleEl?.setAttribute('aria-expanded', String(!collapsed));
		toggleEl?.setAttribute('aria-label',
			collapsed ? 'باز کردن نوار مقایسه' : 'کوچک کردن نوار مقایسه');
		globalThis.window?.jaamUi?.bars?.setTrayPreferred?.(!collapsed);
	}

	function renderCards(ids) {
		if (!listEl) return;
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
			name.textContent = card?.short_name || card?.title || '';
			const remove = doc.createElement('button');
			remove.type = 'button';
			remove.dataset.trayRemove = String(id);
			remove.setAttribute('aria-label',
				`حذف «${name.textContent}» از مقایسه`);
			remove.textContent = '×';
			item.append(name, remove);
			return item;
		}));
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
		try {
			const data = await fetchCatalog(
				el.dataset.restBase || '', { context: 'catalog', ids },
				options);
			if (key !== lastKey) return; // stale response
			cards = new Map((data.items || []).map((item) => [item.id, item]));
			renderCards(ids);
		} catch {
			// Tray stays usable (counter + remove by id); the next
			// Store change retries. No fake names are invented.
			if (key === lastKey) lastKey = '';
		}
	}

	el.addEventListener('click', async (event) => {
		const removeBtn = event.target.closest?.('[data-tray-remove]');
		if (removeBtn) {
			await removeFromCompare(store, Number(removeBtn.dataset.trayRemove), options);
			render(readCompareIds(store));
			return;
		}
		if (event.target.closest?.('[data-tray-clear]')) {
			await clearCompare(store, options);
			render(readCompareIds(store));
			return;
		}
		if (event.target.closest?.('[data-tray-toggle]')) {
			collapsed = !collapsed;
			try { storage?.setItem(PREF_KEY, collapsed ? '1' : '0'); } catch { /* ignore */ }
			applyCollapsed();
			globalThis.window?.jaamUi?.bars?.update?.();
		}
	});

	const unsubscribe = subscribeStore(store, (ids) => render(ids));
	globalThis.window?.addEventListener?.('jaam:store-ready', () => {
		store = resolveStore(options);
		render(readCompareIds(store));
	});
	render(readCompareIds(store));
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
