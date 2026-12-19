/**
 * Front entry (JS-P1-T36/T37/T42; phase-6 fix rounds 1-2).
 * Served as type="module" (Enqueue MODULE_ENTRIES); imports
 * carry ?ver=1.0.0+1d7844d3 and Enqueue::modulePreload
 * prints the identical versioned URLs for the static graph.
 * Budget honesty (fix round 2 item 8): only toast/bars/
 * timings/navigation are static. Everything else is either
 * auto-loaded AND charged to the route cap (Store on state
 * routes, compare tray on tray routes — Enqueue AUTO_CHUNKS
 * + tray charge) or truly intent-lazy with a hard lazy cap
 * (modal, megamenu, header search): no byte loads before
 * user intent, and the first intent is replayed, never lost.
 */

import { createToast } from './ui/toast.js?ver=1.0.0+1d7844d3';
import { createBarsCoordinator } from './ui/bars.js?ver=1.0.0+1d7844d3';
import { HEADER_SEARCH_DEBOUNCE_MS, TOAST_TIMINGS } from './timings.js?ver=1.0.0+1d7844d3';
import { initNavigation } from './navigation.js?ver=1.0.0+1d7844d3';

const toast = createToast({ timings: TOAST_TIMINGS });
const bars = createBarsCoordinator({
	bars: {
		nav: document.querySelector('[data-jaam-bar="nav"]'),
		stickyBuy: document.querySelector('[data-jaam-bar="sticky-buy"]'),
		tray: document.querySelector('[data-jaam-bar="tray"]'),
	},
});
bars.observe();
const navigation = initNavigation();

// Modal manager is intent-lazy (item 8): the drawer/picker
// chunk loads on hover/focus/click intent toward an opener,
// and a click that lands before it arrives is replayed as
// an open() — the first tap is never swallowed. jaamUi.modals
// is a queueing proxy until the real manager lands.
let realModals = null;
let modalsPromise = null;
const loadModals = () => (modalsPromise ??=
	import('./ui/modal.js?ver=1.0.0+1d7844d3')
		.then(({ initModals }) => (realModals = initModals()))
		.catch(() => { modalsPromise = null; return null; }));
const modals = {
	open(dialog, opts) {
		if (realModals) return realModals.open(dialog, opts);
		loadModals().then((m) => { if (m && !dialog.open) m.open(dialog, opts); });
	},
	close(dialog) {
		if (realModals) return realModals.close(dialog);
		loadModals().then((m) => m?.close(dialog));
	},
};
for (const type of ['pointerover', 'focusin', 'click']) {
	document.addEventListener(type, (event) => {
		const opener = event.target.closest?.('[data-modal-open]');
		if (opener || event.target.closest?.('[data-compare-add]')) {
			loadModals();
			if (type === 'click' && opener && !realModals) {
				const dialog = document.getElementById(opener.dataset.modalOpen);
				if (dialog) modals.open(dialog, { opener });
			}
		}
	}, { capture: true });
}

window.jaamUi = { modals, toast, bars, navigation, desktopNav: null, headerSearch: null, store: null };

// Phase 6 client Store. Server-injected config only
// (window.jaamConfig: restBase, loginUrl, stateRoute). The
// Store chunk auto-loads ONLY on state routes, charged to
// the route budget; stateless routes pay no chunk and no
// GET /state. ONE Store instance + ONE bindStoreDom ever
// (item 4): a failed initial load keeps the instance, and
// a first intent queued behind that failure is retried
// once, then held for the next 'online' — never dropped,
// never executed blind against unknown server state.
const jaamConfig = window.jaamConfig || {};
const emptySnapshot = () => ({
	wishlist: { ids: [], status: 'idle' },
	compare: { ids: [], status: 'idle' },
	cart: { data: { items: [], count: 0 }, status: 'idle' },
	loaded: false,
});
let realStore = null;
let storePromise = null;
let storeLoaded = false;
let lastSnapshot = emptySnapshot();
const proxyListeners = new Set();
const heldIntents = [];

const startStore = () => {
	if (storePromise) return storePromise;
	if (!jaamConfig.restBase) {
		storePromise = Promise.reject(new Error(
			'jaamStore: server config (restBase) missing'));
		storePromise.catch(() => {});
		return storePromise;
	}
	storePromise = import('./store.js?ver=1.0.0+1d7844d3')
		.then(({ createStore, bindStoreDom, unifyStore }) => {
			const store = createStore({
				toast,
				restBase: jaamConfig.restBase,
				loginUrl: jaamConfig.loginUrl || '',
			});
			realStore = unifyStore(store);
			bindStoreDom(store, document);
			store.subscribe((snap) => {
				lastSnapshot = snap;
				if (snap.loaded) storeLoaded = true;
				for (const fn of proxyListeners) fn(snap);
				window.dispatchEvent(new CustomEvent('jaam:store',
					{ detail: snap }));
			});
			window.dispatchEvent(new CustomEvent('jaam:store-ready',
				{ detail: window.jaamStore }));
			return realStore;
		});
	storePromise.catch(() => {
		const failed = storePromise;
		setTimeout(() => {
			if (storePromise === failed) storePromise = null;
		}, 0);
	});
	return storePromise;
};

// Load once; on failure retry the SAME instance once, then
// hold the intent for 'online' instead of losing it.
const ensureLoaded = async () => {
	const store = await startStore();
	if (storeLoaded) return store;
	try {
		await store.load();
	} catch {
		await store.load(); // one retry, same instance
	}
	storeLoaded = true;
	return store;
};
const queued = (method) => (...args) => {
	let loadedOk = false;
	return ensureLoaded()
		.then((store) => { loadedOk = true; return store[method](...args); })
		.catch((error) => {
			// Only a never-loaded Store holds the intent: a
			// mutation that ran and failed already rolled
			// back + toasted in the Store, and blind replay
			// could invert a toggle that reached the server.
			if (loadedOk || method === 'load'
				|| method === 'refreshState' || method === 'api') {
				throw error;
			}
		toast.show('اتصال اینترنت قطع است؛ درخواست شما نگه داشته شد و پس از اتصال انجام می‌شود.',
			{ type: 'error' });
			return new Promise((resolve, reject) => {
				heldIntents.push({ method, args, resolve, reject });
			});
		});
};
window.addEventListener('online', () => {
	if (!heldIntents.length && !jaamConfig.stateRoute) return;
	ensureLoaded().then((store) => {
		for (const intent of heldIntents.splice(0)) {
			store[intent.method](...intent.args)
				.then(intent.resolve, intent.reject);
		}
	}).catch(() => { /* held intents stay held */ });
});
window.jaamStore = {
	get state() { return realStore ? realStore.state : lastSnapshot; },
	getState: () => (realStore ? realStore.getState() : lastSnapshot),
	subscribe(fn) {
		proxyListeners.add(fn);
		return () => proxyListeners.delete(fn);
	},
	// load() joins the initial load (no second GET /state);
	// refreshState() is the explicit fresh re-read.
	load: () => ensureLoaded().then(() => window.jaamStore.getState()),
	refreshState: queued('refreshState'),
	api: queued('api'),
	toggleWishlist: queued('toggleWishlist'),
	toggleFavorite: queued('toggleFavorite'),
	toggleCompare: queued('toggleCompare'),
	clearWishlist: queued('clearWishlist'),
	clearCompare: queued('clearCompare'),
	addToCart: queued('addToCart'),
	updateCartItem: queued('updateCartItem'),
};
window.jaamUi.store = window.jaamStore;
if (jaamConfig.stateRoute) ensureLoaded().catch(() => {});
const STATE_CONTROLS = '[data-jaam-card-action],[data-jaam-favorite],'
	+ '[data-jaam-compare],[data-jaam-daily-buy],[data-compare-add]';
for (const type of ['pointerdown', 'focusin', 'keydown', 'click']) {
	document.addEventListener(type, (event) => {
		if (event.target.closest?.(STATE_CONTROLS)) startStore();
	}, { capture: true });
}

// Header search is intent-lazy: loads on focus/hover of the
// search form; without it the form still submits as plain
// GET, and text typed before the module lands is replayed.
const searchForm = document.querySelector('[data-jaam-search]');
if (searchForm) {
	let searchLoading = null;
	const loadHeaderSearch = () => {
		searchLoading ??= import('./header-search.js?ver=1.0.0+1d7844d3')
			.then(({ initHeaderSearch }) => {
				window.jaamUi.headerSearch = initHeaderSearch(document, {
					debounceMs: HEADER_SEARCH_DEBOUNCE_MS,
				});
				const input = searchForm.querySelector('#jaam-search-input');
				if (input && input.value) {
					input.dispatchEvent(new Event('input', { bubbles: true }));
				}
			})
			.catch(() => { searchLoading = null; });
	};
	searchForm.addEventListener('focusin', loadHeaderSearch, { once: true });
	searchForm.addEventListener('pointerover', loadHeaderSearch, { once: true });
}

// Desktop megamenu is intent-lazy (item 8): desktop alone
// no longer auto-loads it. Hover/focus/click/key toward the
// trigger or nav links loads it, and that first intent is
// replayed (hover re-enters, click locks open, Enter/Space/
// ArrowDown opens to the first link). Mobile never loads it.
const megaRoot = document.querySelector('[data-jaam-megamenu]');
const megaTrigger = megaRoot?.querySelector('.category-trigger');
if (megaTrigger) {
	let megaLoading = null;
	const loadDesktopNav = (replay) => {
		if (window.jaamUi.desktopNav) return replay?.(window.jaamUi.desktopNav);
		megaLoading ??= import('./megamenu.js?ver=1.0.0+1d7844d3')
			.then(({ initDesktopNavigation }) =>
				(window.jaamUi.desktopNav = initDesktopNavigation()))
			.catch(() => { megaLoading = null; return null; });
		if (replay) megaLoading.then((nav) => nav && replay(nav));
	};
	const onIntent = (type, event) => {
		if (!window.matchMedia('(min-width: 960px)').matches) return;
		if (type === 'pointerover') {
			loadDesktopNav((nav) => {
				if (megaTrigger.matches(':hover') && !nav.isOpen()) {
					megaTrigger.dispatchEvent(new Event('pointerenter'));
				}
			});
		} else if (type === 'click' && !window.jaamUi.desktopNav) {
			loadDesktopNav((nav) => { if (!nav.isOpen()) nav.open(); });
		} else if (type === 'keydown' && !window.jaamUi.desktopNav
			&& ['Enter', ' ', 'ArrowDown'].includes(event.key)) {
			event.preventDefault();
			loadDesktopNav((nav) => nav.open({ focusFirst: true }));
		} else if (type === 'focusin') loadDesktopNav();
	};
	for (const type of ['pointerover', 'focusin', 'click', 'keydown']) {
		megaTrigger.addEventListener(type, (e) => onIntent(type, e));
	}
	megaRoot.addEventListener('pointerover', (event) => {
		if (event.target.closest?.('a,button')) onIntent('focusin', event);
	});
}

// Compare tray: shell renders only on tray routes and the
// chunk auto-loads with the first compare state — so its
// bytes are charged to those routes' caps in Enqueue
// (item 8), not hidden as "lazy". Compare intent also loads.
const trayShell = document.querySelector('[data-compare-tray]');
if (trayShell) {
	let trayLoading = null;
	const loadTray = () => {
		trayLoading ??= import('./compare-tray.js?ver=1.0.0+1d7844d3')
			.catch(() => { trayLoading = null; });
	};
	window.jaamStore.subscribe((snap) => {
		if ((snap?.compare?.ids?.length ?? 0) > 0) loadTray();
	});
	document.addEventListener('click', (event) => {
		if (event.target.closest?.(
			'[data-jaam-card-action="compare"],[data-jaam-compare]')) {
			loadTray();
		}
	});
}
