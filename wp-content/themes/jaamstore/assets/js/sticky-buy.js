/**
 * Mobile sticky buy bar (JS-P5-T25, plan 05/04 §2.3).
 * Shows only while the buy box is out of view and the footer is
 * not visible; bar stacking/z-index/scroll-padding come from the
 * phase-1 bar contract (ui/bars.js + tokens --z-sticky-buy), this
 * module only toggles visibility and mirrors the buy-box state
 * (variation-picker.js updates every [data-jaam-price]/[data-jaam-buy]
 * together, so the bar can never show a stale price or an enabled
 * button without a valid variation). Timing constant is owned by
 * timings.js (§4.4); no number is reprinted here.
 */
import { STICKY_BUY_DELAY_MS } from './timings.js?ver=1.0.0+c5f3b1ae';

export function shouldShowSticky({ buyBoxVisible, footerVisible }) {
	return !buyBoxVisible && !footerVisible;
}

export function initStickyBuy(root, options = {}) {
	if (!root) return null;
	const doc = root.ownerDocument || globalThis.document;
	const bar = root.querySelector('[data-jaam-sticky-buy]');
	const buyBox = root.querySelector('[data-jaam-buy-box]');
	const footer = options.footer
		|| doc.querySelector('footer, [data-jaam-footer]');
	if (!bar || !buyBox) return null;
	const Observer = options.IntersectionObserver
		|| globalThis.IntersectionObserver;
	let buyBoxVisible = true;
	let footerVisible = false;
	let timer = null;

	function apply() {
		const show = shouldShowSticky({ buyBoxVisible, footerVisible });
		bar.hidden = !show;
		bar.classList.toggle('is-visible', show);
		bar.setAttribute('aria-hidden', show ? 'false' : 'true');
		// Let the phase-1 bars coordinator restack immediately.
		globalThis.window?.jaamUi?.bars?.update?.();
	}
	function schedule() {
		if (STICKY_BUY_DELAY_MS > 0) {
			clearTimeout(timer);
			timer = setTimeout(apply, STICKY_BUY_DELAY_MS);
		} else {
			apply();
		}
	}

	if (typeof Observer === 'function') {
		const observer = new Observer((entries) => {
			for (const entry of entries) {
				if (entry.target === buyBox) buyBoxVisible = !!entry.isIntersecting;
				if (entry.target === footer) footerVisible = !!entry.isIntersecting;
			}
			schedule();
		}, { threshold: 0 });
		observer.observe(buyBox);
		if (footer) observer.observe(footer);
		apply();
		return { apply, observer };
	}
	bar.hidden = true;
	return { apply, observer: null };
}

if (typeof document !== 'undefined') {
	const el = document.querySelector('[data-jaam-product]');
	if (el) initStickyBuy(el);
}
