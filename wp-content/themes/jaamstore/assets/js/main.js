/**
 * Front entry for the phase-1 ui primitives (JS-P1-T36/T37/T42).
 * Wiring (done in Enqueue): 'assets/js/main.js' is the default
 * jaamstore_front_scripts entry on every front route and is served
 * as type="module" (script_loader_tag via MODULE_ENTRIES), so the
 * imports below run as a native ES module graph.
 * Imports carry ?ver=1.0.0+d9f0f38d version> (style.css Version, asserted in
 * tests) and Enqueue::modulePreload prints the identical versioned
 * URLs, so an update never mixes a fresh entry with stale cached
 * dependencies (audit r2 SEO §2).
 * Bars are picked up by data attributes when phases 4-6 render them:
 * [data-jaam-bar="nav"|"sticky-buy"|"tray"].
 */

import { initModals } from './ui/modal.js?ver=1.0.0+d9f0f38d';
import { createToast } from './ui/toast.js?ver=1.0.0+d9f0f38d';
import { createBarsCoordinator } from './ui/bars.js?ver=1.0.0+d9f0f38d';
import { HEADER_SEARCH_DEBOUNCE_MS, TOAST_TIMINGS } from './timings.js?ver=1.0.0+d9f0f38d';
import { initNavigation } from './navigation.js?ver=1.0.0+d9f0f38d';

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

window.jaamUi = { modals, toast, bars, navigation, desktopNav: null, headerSearch: null };

// Header search is lazy (phase-4 fix round 2, SEO audit 2): the
// largest module loads only on search intent (focus/hover of the
// search form); without it the form still submits as plain GET.
// Text typed before the module lands is replayed as an input
// event so no keystroke is lost.
const searchForm = document.querySelector('[data-jaam-search]');
if (searchForm) {
	let searchLoading = null;
	const loadHeaderSearch = () => {
		searchLoading ??= import('./header-search.js?ver=1.0.0+d9f0f38d')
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
	import('./megamenu.js?ver=1.0.0+d9f0f38d')
		.then(({ initDesktopNavigation }) => {
			window.jaamUi.desktopNav = initDesktopNavigation();
		})
		.catch(() => { window.jaamUi.desktopNav = null; });
};
if (desktopQuery.matches) loadDesktopNav();
desktopQuery.addEventListener?.('change', (event) => {
	if (event.matches) loadDesktopNav();
});
