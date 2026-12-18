/**
 * Single owner of every interaction timing (plan 01/02 §4.4).
 * Values live only here and in that section; consumers import and never
 * reprint a number. Changing a constant means editing §4.4 and this file
 * in the same change, with the consumer timer test.
 */

export const MEGAMENU_ENTER_MS = 165;
export const MEGAMENU_SWITCH_MS = 115;
export const MEGAMENU_GROUP_SWITCH_MS = 140;
export const MEGAMENU_EXIT_MS = 220;

export const HEADER_SEARCH_DEBOUNCE_MS = 180;
export const MAGAZINE_SEARCH_DEBOUNCE_MS = 300; // Decision constant, not extracted.

export const TOAST_SUCCESS_MS = 2250;
export const TOAST_ERROR_MIN_MS = 5000; // Action errors stay until manual close.
export const TOAST_EXTENSION_MS = 1000; // Floor after hover/focus leaves.

export const STICKY_BUY_DELAY_MS = 0; // Immediate IntersectionObserver reaction.
export const COMPARE_PICKER_DEBOUNCE_MS = 300; // Decision constant (ADR-UX-3).
/* ADMIN_PRICE_AUTOSAVE_DEBOUNCE_MS lives in timings-admin.js
   (fix round 3 split: panel must not download front timings). */

/** Hero dwell from its own text length (01/02 §4.4 reading formula). */
export function heroDwellMs(graphemeCount) {
	const count = Math.max(0, Number(graphemeCount) || 0);
	return Math.min(12000, Math.max(6000, 3000 + 40 * count));
}

/** Transition-end fallback: token duration + 50ms (01/02 §4.4 canon). */
export function transitionFallbackMs(durationMs) {
	return Math.max(0, Number(durationMs) || 0) + 50;
}

export const TOAST_TIMINGS = Object.freeze({
	successMs: TOAST_SUCCESS_MS,
	errorMinMs: TOAST_ERROR_MIN_MS,
	extensionMs: TOAST_EXTENSION_MS,
});
