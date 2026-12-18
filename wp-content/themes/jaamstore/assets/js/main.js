/**
 * Front entry for the phase-1 ui primitives (JS-P1-T36/T37/T42).
 * Wiring (done in Enqueue): 'assets/js/main.js' is the default
 * jaamstore_front_scripts entry on every front route and is served
 * as type="module" (script_loader_tag via MODULE_ENTRIES), so the
 * imports below run as a native ES module graph.
 * Imports carry ?ver=1.0.0+1d373c7d version> (style.css Version, asserted in
 * tests) and Enqueue::modulePreload prints the identical versioned
 * URLs, so an update never mixes a fresh entry with stale cached
 * dependencies (audit r2 SEO §2).
 * Bars are picked up by data attributes when phases 4-6 render them:
 * [data-jaam-bar="nav"|"sticky-buy"|"tray"].
 */

import { initModals } from './ui/modal.js?ver=1.0.0+1d373c7d';
import { createToast } from './ui/toast.js?ver=1.0.0+1d373c7d';
import { createBarsCoordinator } from './ui/bars.js?ver=1.0.0+1d373c7d';
import { HEADER_SEARCH_DEBOUNCE_MS, TOAST_TIMINGS } from './timings.js?ver=1.0.0+1d373c7d';
import { initHeaderSearch } from './header-search.js?ver=1.0.0+1d373c7d';
import { initNavigation } from './navigation.js?ver=1.0.0+1d373c7d';
import { initDesktopNavigation } from './megamenu.js?ver=1.0.0+1d373c7d';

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
const desktopNav = initDesktopNavigation();
const headerSearch = initHeaderSearch(document, {
	debounceMs: HEADER_SEARCH_DEBOUNCE_MS,
});

window.jaamUi = { modals, toast, bars, navigation, desktopNav, headerSearch };
