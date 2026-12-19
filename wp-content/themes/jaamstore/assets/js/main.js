/**
 * Front entry for the phase-1 ui primitives (JS-P1-T36/T37/T42).
 * Wiring (done in Enqueue): 'assets/js/main.js' is the default
 * jaamstore_front_scripts entry on every front route and is served
 * as type="module" (script_loader_tag via MODULE_ENTRIES), so the
 * imports below run as a native ES module graph.
 * Imports carry ?ver=1.0.0+c5f3b1ae version> (style.css Version, asserted in
 * tests) and Enqueue::modulePreload prints the identical versioned
 * URLs, so an update never mixes a fresh entry with stale cached
 * dependencies (audit r2 SEO §2).
 * Bars are picked up by data attributes when phases 4-6 render them:
 * [data-jaam-bar="nav"|"sticky-buy"|"tray"].
 */

import { initModals } from './ui/modal.js?ver=1.0.0+c5f3b1ae';
import { createToast } from './ui/toast.js?ver=1.0.0+c5f3b1ae';
import { createBarsCoordinator } from './ui/bars.js?ver=1.0.0+c5f3b1ae';
import { HEADER_SEARCH_DEBOUNCE_MS, TOAST_TIMINGS } from './timings.js?ver=1.0.0+c5f3b1ae';
import { initNavigation } from './navigation.js?ver=1.0.0+c5f3b1ae';

const modals = initModals();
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

window.jaamUi = { modals, toast, bars, navigation, desktopNav: null, headerSearch: null, store: null };

// Phase 6 client Store (wishlist/compare/cart mirror; fix
// round 1 items 1/2/3/7). Server-injected config only
// (window.jaamConfig from Enqueue: restBase, loginUrl,
// stateRoute) — no hard-coded REST path, no URL regex. The
// Store chunk auto-loads ONLY on state routes, where its
// bytes are charged to the route JS budget (Enqueue
// AUTO_CHUNKS + budget test); on stateless routes there is
// no chunk load and no GET /state. First intent (click /
// keyboard / focus on a state control) before the chunk
// lands is QUEUED on the proxy below and replayed in order
// after load — never lost, never "not ready yet".
const jaamConfig = window.jaamConfig || {};
const emptySnapshot = () => ({
	wishlist: { ids: [], status: 'idle' },
	compare: { ids: [], status: 'idle' },
	cart: { data: { items: [], count: 0 }, status: 'idle' },
	loaded: false,
});
let realStore = null;
let storePromise = null;
let lastSnapshot = emptySnapshot();
const proxyListeners = new Set();
const startStore = () => {
	if (storePromise) return storePromise;
	if (!jaamConfig.restBase) {
		storePromise = Promise.reject(new Error(
			'jaamStore: server config (restBase) missing'));
		storePromise.catch(() => {});
		return storePromise;
	}
	storePromise = import('./store.js?ver=1.0.0+c5f3b1ae')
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
				for (const fn of proxyListeners) fn(snap);
				window.dispatchEvent(new CustomEvent('jaam:store',
					{ detail: snap }));
			});
			window.dispatchEvent(new CustomEvent('jaam:store-ready',
				{ detail: window.jaamStore }));
			return store.load().then(() => realStore);
		});
	storePromise.catch(() => {
		// Content works without interactive state; a later
		// intent may retry the chunk load.
		const failed = storePromise;
		setTimeout(() => {
			if (storePromise === failed) storePromise = null;
		}, 0);
	});
	return storePromise;
};
const queued = (method) => (...args) => startStore()
	.then((store) => store[method](...args));
window.jaamStore = {
	get state() { return realStore ? realStore.state : lastSnapshot; },
	getState: () => (realStore ? realStore.getState() : lastSnapshot),
	subscribe(fn) {
		proxyListeners.add(fn);
		return () => proxyListeners.delete(fn);
	},
	// load() joins the initial load (no second GET /state);
	// refreshState() is the explicit re-read.
	load: () => startStore().then(() => window.jaamStore.getState()),
	refreshState: queued('load'),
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
if (jaamConfig.stateRoute) startStore();
const STATE_CONTROLS = '[data-jaam-card-action],[data-jaam-favorite],'
	+ '[data-jaam-compare],[data-jaam-daily-buy],[data-compare-add]';
for (const type of ['pointerdown', 'focusin', 'keydown', 'click']) {
	document.addEventListener(type, (event) => {
		if (event.target.closest?.(STATE_CONTROLS)) startStore();
	}, { capture: true });
}

// Header search is lazy (phase-4 fix round 2, SEO audit 2): the
// largest module loads only on search intent (focus/hover of the
// search form); without it the form still submits as plain GET.
// Text typed before the module lands is replayed as an input
// event so no keystroke is lost.
const searchForm = document.querySelector('[data-jaam-search]');
if (searchForm) {
	let searchLoading = null;
	const loadHeaderSearch = () => {
		searchLoading ??= import('./header-search.js?ver=1.0.0+c5f3b1ae')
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

// Desktop megamenu is lazy (phase-4 fix round 1, SEO audit 2):
// mobile never downloads/parses it. It loads only when the
// viewport is desktop (>=960px, the megamenu.js canon) AND a
// configured trigger exists; crossing to desktop later loads
// it then. No modulepreload for it in Enqueue either.
const desktopQuery = window.matchMedia('(min-width: 960px)');
const loadDesktopNav = () => {
	if (window.jaamUi.desktopNav
		|| !document.querySelector('[data-jaam-megamenu] .category-trigger')) return;
	import('./megamenu.js?ver=1.0.0+c5f3b1ae')
		.then(({ initDesktopNavigation }) => {
			window.jaamUi.desktopNav = initDesktopNavigation();
		})
		.catch(() => { window.jaamUi.desktopNav = null; });
};
if (desktopQuery.matches) loadDesktopNav();
desktopQuery.addEventListener?.('change', (event) => {
	if (event.matches) loadDesktopNav();
});

// Compare tray is a budgeted lazy chunk (fix round 1 item
// 1): the shell renders only on tray routes (home/shop/
// categories/wishlist/daily — footer.php), never on
// cart/checkout/account/content/compare. The chunk loads on
// compare intent or when state first shows compare ids;
// its bytes carry a hard lazy budget in the budget test.
const trayShell = document.querySelector('[data-compare-tray]');
if (trayShell) {
	let trayLoading = null;
	const loadTray = () => {
		trayLoading ??= import('./compare-tray.js?ver=1.0.0+c5f3b1ae')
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
