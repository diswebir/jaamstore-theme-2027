/**
 * Floating compare tray (JS-P6-T15; plan 06/02 §2.1; fix
 * round 1 items 1/4). Reads the list only from the phase-6
 * Store; visible with >=1 product, shell rendered only on
 * tray routes (home/shop/categories/wishlist/daily — never
 * cart/checkout/account/content/compare). Collapsed/expanded
 * is a per-browser-session preference: adding a product
 * never re-expands a tray the user shrank. Stacking above
 * mobile nav / sticky buy is the phase-1 bars contract
 * (ui/bars.js + --jaam-*-h); this file only reports
 * preference. No compare-store/catalog-client imports: the
 * tray is a budgeted lazy chunk and talks to the Store +
 * catalog ids endpoint directly (ids capped at 4 here too).
 */

const PREF_KEY = 'jaam-compare-tray-capsule';
const faNum = (value) => String(value)
	.replace(/[0-9]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d]);

export function initCompareTray(root, options = {}) {
	const doc = options.document || root?.ownerDocument || globalThis.document;
	const el = root || doc?.querySelector('[data-compare-tray]');
	if (!el) return null;
	const store = options.store || globalThis.window?.jaamStore || null;
	const base = options.restBase
		|| globalThis.window?.jaamConfig?.restBase
		|| el.dataset.restBase || '';
	const fetch = options.fetch || globalThis.fetch;
	const storage = options.sessionStorage || globalThis.sessionStorage;
	const list = el.querySelector('[data-tray-products]');
	const counter = el.querySelector('[data-tray-counter]');
	const toggle = el.querySelector('[data-tray-toggle]');
	let capsule = false;
	try { capsule = storage?.getItem(PREF_KEY) === '1'; } catch { /* private mode */ }
	let lastKey = '';
	let busy = false;
	const bars = () => globalThis.window?.jaamUi?.bars;
	let cards = new Map();
	let known = new Set();

	const readIds = () => {
		const ids = store?.getState?.()?.compare?.ids
			?? store?.state?.compare?.ids ?? [];
		return Array.isArray(ids) ? ids.slice(0, 4) : [];
	};

	function applyCap() {
		el.classList.toggle('is-user-capsule', capsule);
		toggle?.setAttribute('aria-expanded', String(!capsule));
		toggle?.setAttribute('aria-label',
			capsule ? 'باز کردن نوار مقایسه' : 'کوچک کردن نوار مقایسه');
		bars()?.setTrayPreferred?.(!capsule);
	}

	function draw(ids) {
		if (!list) return;
		// Focus survives re-render: same remove button, else
		// the next one, else the tray toggle (never body).
		const active = doc.activeElement;
		const focusId = active && el.contains?.(active)
			? active.dataset?.trayRemove : null;
		list.replaceChildren(...ids.map((id) => {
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
				|| (known.has(id) ? 'محصول حذف‌شده'
					: `محصول ${faNum(id)}`);
			const remove = doc.createElement('button');
			remove.type = 'button';
			remove.dataset.trayRemove = String(id);
			remove.setAttribute('aria-label',
				`حذف «${name.textContent}» از مقایسه`);
			// Re-render mid-pending must not resurrect an
			// enabled-looking remove (fix round 3 item 1).
			if (busy) remove.setAttribute('aria-disabled', 'true');
			remove.textContent = '×';
			item.append(name, remove);
			return item;
		}));
		if (focusId) {
			(el.querySelector(`[data-tray-remove="${focusId}"]`)
				|| el.querySelector('[data-tray-remove]')
				|| toggle)?.focus?.();
		}
	}

	async function render(ids) {
		el.hidden = ids.length === 0;
		if (counter) {
			counter.textContent = `${faNum(ids.length)} از ۴ محصول`;
		}
		applyCap();
		bars()?.update?.();
		const key = ids.join(',');
		if (!ids.length || key === lastKey) {
			if (ids.length) draw(ids);
			return;
		}
		lastKey = key;
		draw(ids); // names fill in when the catalog answers
		if (!base || !fetch) return;
		try {
			const res = await fetch(
				`${base.replace(/\/$/, '')}/catalog`
				+ `?context=catalog&ids=${encodeURIComponent(ids.join(','))}`,
				{ headers: { Accept: 'application/json' },
					credentials: 'same-origin' });
			if (!res.ok) throw new Error('catalog failed');
			const payload = await res.json();
			if (key !== lastKey) return; // stale response
			cards = new Map(((payload.data || payload).items || [])
				.map((item) => [item.id, item]));
			known = new Set(ids);
			draw(ids);
		} catch {
			// Tray stays usable (counter + remove by id); the
			// next Store change retries. No fake names.
			if (key === lastKey) lastKey = '';
		}
	}

	// aria-disabled, not disabled: a focused button must not
	// drop focus to body. While one remove/clear is pending
	// EVERY tray action shows aria-disabled (item 1: the
	// global busy guard must not silently swallow a click on
	// an enabled-looking second remove).
	const mark = (on) => el
		.querySelectorAll('button')
		.forEach((b) => b.setAttribute('aria-disabled', on));
	el.addEventListener('click', async (event) => {
		const remove = event.target.closest?.('[data-tray-remove]');
		const clear = event.target.closest?.('[data-tray-clear]');
		if (remove || clear) {
			if (busy) return;
			busy = true;
			mark(true);
			try {
				await (remove
					? store?.toggleCompare?.(
						Number(remove.dataset.trayRemove))
					: store?.clearCompare?.());
			} catch { /* Store toasted + rolled back */ }
			busy = false;
			render(readIds());
			mark(false);
			// Tray emptied (clear OR last remove): the clicked
			// button is now hidden — land focus on a compare
			// trigger, never body (item 1).
			if (el.hidden) {
				doc.querySelector('[data-jaam-compare],'
					+ '[data-jaam-card-action="compare"]')?.focus?.();
			}
			return;
		}
		if (!busy && event.target.closest?.('[data-tray-toggle]')) {
			capsule = !capsule;
			try { storage?.setItem(PREF_KEY, capsule ? '1' : '0'); } catch { /* ignore */ }
			applyCap();
			bars()?.update?.();
		}
	});

	const off = store?.subscribe
		? store.subscribe((snap) => render(
			(snap?.compare?.ids || []).slice(0, 4)))
		: () => {};
	render(readIds());
	return {
		render,
		destroy: off,
		get collapsed() { return capsule; },
	};
}

if (typeof document !== 'undefined'
	&& document.querySelector('[data-compare-tray]')) {
	initCompareTray(document.querySelector('[data-compare-tray]'));
}
