/**
 * Front entry for the phase-1 ui primitives (JS-P1-T36/T37/T42).
 * Wiring (done in Enqueue): 'assets/js/main.js' is the default
 * jaamstore_front_scripts entry on every front route and is served
 * as type="module" (script_loader_tag via MODULE_ENTRIES), so the
 * imports below run as a native ES module graph.
 * Imports carry ?ver=1.0.0+de2aad9c version> (style.css Version, asserted in
 * tests) and Enqueue::modulePreload prints the identical versioned
 * URLs, so an update never mixes a fresh entry with stale cached
 * dependencies (audit r2 SEO §2).
 * Bars are picked up by data attributes when phases 4-6 render them:
 * [data-jaam-bar="nav"|"sticky-buy"|"tray"].
 */

import { initModals } from './ui/modal.js?ver=1.0.0+de2aad9c';
import { createToast } from './ui/toast.js?ver=1.0.0+de2aad9c';
import { createBarsCoordinator } from './ui/bars.js?ver=1.0.0+de2aad9c';
import { HEADER_SEARCH_DEBOUNCE_MS, TOAST_TIMINGS } from './timings.js?ver=1.0.0+de2aad9c';
import { initNavigation } from './navigation.js?ver=1.0.0+de2aad9c';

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

// Phase 6 client Store (wishlist/compare/cart mirror): dynamic
// import like megamenu/header-search, so the preload graph and
// its sync test stay untouched. REST base derives from the
// search form's data-rest-url (rest_url(), never hard-coded);
// state loads without a page nonce (06/01 §3.2).
const loadStore = () => import('./store.js?ver=1.0.0+de2aad9c')
	.then(({ createStore, bindStoreDom, unifyStore }) => {
		const catalogUrl = document
			.querySelector('[data-jaam-search]')?.dataset.restUrl || '';
		const restBase = catalogUrl.replace(/\/catalog\/?$/, '')
			|| document.querySelector('[data-rest-base]')
				?.dataset.restBase
			|| '/wp-json/jaamstore/v1';
		const store = createStore({ toast, restBase });
		// ONE contract object for every surface (card/single/
		// daily/compare/wishlist): jaamStore === jaamUi.store.
		// Assigned before load() so early consumers resolve it;
		// jaam:store-ready lets init-time capturers re-resolve,
		// jaam:store pushes every state change (applyState).
		const unified = unifyStore(store);
		window.jaamStore = unified;
		window.jaamUi.store = unified;
		bindStoreDom(store, document);
		store.subscribe((state) => window.dispatchEvent(
			new CustomEvent('jaam:store', { detail: state })));
		window.dispatchEvent(new CustomEvent('jaam:store-ready',
			{ detail: unified }));
		return store.load();
	})
	.catch(() => { /* content works without interactive state */ });
// Deferred chunk: idle (or first pointer intent on a state
// button) so the Store is not first-load JS (README §7 caps);
// badges stay hidden until state lands (§3.2), never a lying 0.
let storeStarted = false;
const startStore = () => {
	if (storeStarted) return;
	storeStarted = true;
	loadStore();
};
if ('requestIdleCallback' in window) {
	requestIdleCallback(startStore, { timeout: 1500 });
} else {
	setTimeout(startStore, 300);
}
document.addEventListener('pointerdown', (event) => {
	if (event.target.closest?.(
		'[data-jaam-card-action],[data-jaam-favorite],'
		+ '[data-jaam-compare],[data-jaam-daily-buy]')) startStore();
}, { capture: true });

// Header search is lazy (phase-4 fix round 2, SEO audit 2): the
// largest module loads only on search intent (focus/hover of the
// search form); without it the form still submits as plain GET.
// Text typed before the module lands is replayed as an input
// event so no keystroke is lost.
const searchForm = document.querySelector('[data-jaam-search]');
if (searchForm) {
	let searchLoading = null;
	const loadHeaderSearch = () => {
		searchLoading ??= import('./header-search.js?ver=1.0.0+de2aad9c')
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
	import('./megamenu.js?ver=1.0.0+de2aad9c')
		.then(({ initDesktopNavigation }) => {
			window.jaamUi.desktopNav = initDesktopNavigation();
		})
		.catch(() => { window.jaamUi.desktopNav = null; });
};
if (desktopQuery.matches) loadDesktopNav();
desktopQuery.addEventListener?.('change', (event) => {
	if (event.matches) loadDesktopNav();
});

// Compare tray is lazy (phase 6 doc 02): the archive JS cap has
// no room for it eagerly, so it loads on the first compare state
// push or compare click, only where the tray shell rendered
// (never on the compare page itself).
const trayShell = document.querySelector('[data-compare-tray]');
if (trayShell) {
	let trayLoading = null;
	const loadTray = () => {
		trayLoading ??= import('./compare-tray.js?ver=1.0.0+de2aad9c')
			.catch(() => { trayLoading = null; });
	};
	if ((window.jaamStore?.state?.compare?.ids?.length ?? 0) > 0) {
		loadTray();
	}
	window.addEventListener('jaam:store', (event) => {
		const ids = event.detail?.compare?.ids;
		if (Array.isArray(ids) && ids.length > 0) loadTray();
	});
	document.addEventListener('click', (event) => {
		if (event.target.closest?.(
			'[data-jaam-card-action="compare"],[data-jaam-compare]')) {
			loadTray();
		}
	});
}
