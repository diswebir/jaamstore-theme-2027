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
	const q = (s) => el.querySelector(s);
	const list = q('[data-tray-products]');
	const counter = q('[data-tray-counter]');
	const toggle = q('[data-tray-toggle]');
	let capsule = false;
	try { capsule = storage?.getItem(PREF_KEY) === '1'; } catch { /* private mode */ }
	let lastKey = '';
	let busy = false;
	const bars = () => globalThis.window?.jaamUi?.bars;
	let cards = new Map();
	let known = new Set();

	const readIds = () => {
		const ids = store?.getState?.()?.compare?.ids
			?? store?.state?.compare?.ids;
		return Array.isArray(ids) ? ids.slice(0, 4) : [];
	};

	function applyCap() {
		el.classList.toggle('is-user-capsule', capsule);
		toggle?.setAttribute('aria-expanded', !capsule);
		toggle?.setAttribute('aria-label',
			`${capsule ? 'باز' : 'کوچک'} کردن نوار مقایسه`);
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
				item.append(Object.assign(doc.createElement('img'), {
					src: card.image.src, alt: '', width: 37,
					height: 37, loading: 'lazy',
				}));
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
			(q(`[data-tray-remove="${focusId}"]`)
				|| q('[data-tray-remove]') || toggle)?.focus?.();
		}
	}

	async function render(ids) {
		// Rescue BEFORE hiding (fix4 #2): optimistic emit and
		// external emptying (auth-loss) land here too; only when
		// focus is still inside the tray, so a user who already
		// tabbed away during the pending request keeps focus.
		// Wishlist has no compare trigger: h1/#main is target.
		const hadFocus = !ids.length && el.contains?.(doc.activeElement);
		el.hidden = !ids.length;
		if (hadFocus) {
			const t = doc.querySelector('[data-jaam-compare],'
				+ '[data-jaam-card-action="compare"],h1,[id="main"]');
			t?.setAttribute?.('tabindex', '-1');
			t?.focus?.();
		}
		if (counter) counter.textContent = `${faNum(ids.length)} از ۴ محصول`;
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
			// Same-origin credentials are the fetch default.
			const res = await fetch(`${base.replace(/\/$/, '')}/catalog`
				+ `?context=catalog&ids=${encodeURIComponent(ids.join(','))}`);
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
	const mark = (on) => el.querySelectorAll('button')
		.forEach((b) => b.setAttribute('aria-disabled', on));
	el.addEventListener('click', async (event) => {
		const btn = event.target.closest?.(
			'[data-tray-remove],[data-tray-clear]');
		const remove = btn?.dataset.trayRemove ? btn : null;
		if (btn) {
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
			// Focus rescue already ran in render() at hide time
			// (fix4 #2); no unconditional post-settle focus steal.
			render(readIds());
			mark(false);
			return;
		}
		if (!busy && event.target.closest?.('[data-tray-toggle]')) {
			capsule = !capsule;
			try { storage?.setItem(PREF_KEY, capsule ? '1' : '0'); } catch { /* ignore */ }
			applyCap();
			bars()?.update?.();
		}
	});

	const off = store?.subscribe?.((snap) => render(
		(snap?.compare?.ids || []).slice(0, 4))) || (() => {});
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
