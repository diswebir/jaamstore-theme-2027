/**
 * Mobile shell behaviour (JS-P4-T23/T24/T25/T30; plan 04/03 §3.1-3.2).
 * Dialog open/close, focus trap/return, Escape/backdrop and scroll
 * lock belong to ui/modal.js ([data-modal-open]); this module only
 * adds what the drawer/bottom-nav/footer need on top:
 * - single-open drawer accordion with aria-expanded sync;
 * - opener aria-expanded sync while the drawer dialog is open;
 * - clean drawer close when the viewport crosses to desktop (>=960px,
 *   which also releases modal.js's scroll lock via its close path);
 * - bottom nav hidden while the virtual keyboard is open
 *   (visualViewport shrink), so it never covers form content;
 * - live badges via `jaam:badge` CustomEvents {key, count};
 * - back-to-top, smooth unless prefers-reduced-motion.
 */

const FA_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];

export function faDigits(value) {
	return String(value).replace(/[0-9]/g, (d) => FA_DIGITS[Number(d)]);
}

/** Keyboard is open when the visual viewport lost >120px of height. */
export function keyboardOpen(innerHeight, visualHeight) {
	return Number.isFinite(visualHeight) && innerHeight - visualHeight > 120;
}

export function initNavigation(options = {}) {
	const doc = options.document || globalThis.document;
	const win = options.window || globalThis.window;
	if (!doc || !win) return () => {};
	const cleanups = [];
	const on = (target, type, handler, opts) => {
		target?.addEventListener?.(type, handler, opts);
		cleanups.push(() => target?.removeEventListener?.(type, handler, opts));
	};

	const drawer = doc.getElementById?.('jaam-mobile-drawer') || null;
	const openers = [...(doc.querySelectorAll?.('[data-drawer-opener]') || [])];

	// Single-open accordion.
	const accordions = [...(drawer?.querySelectorAll?.('[data-drawer-accordion]') || [])];
	for (const button of accordions) {
		on(button, 'click', () => {
			const panel = doc.getElementById?.(button.getAttribute('aria-controls'));
			const willOpen = button.getAttribute('aria-expanded') !== 'true';
			for (const other of accordions) {
				other.setAttribute('aria-expanded', 'false');
				const otherPanel = doc.getElementById?.(other.getAttribute('aria-controls'));
				if (otherPanel) otherPanel.hidden = true;
			}
			button.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
			if (panel) panel.hidden = !willOpen;
		});
	}

	// Opener aria-expanded mirrors the dialog; crossing to desktop
	// closes the drawer cleanly (modal.js restores focus/scroll).
	const syncOpeners = () => {
		const open = Boolean(drawer?.open);
		for (const opener of openers) {
			opener.setAttribute('aria-expanded', open ? 'true' : 'false');
		}
	};
	if (drawer) {
		on(drawer, 'close', syncOpeners);
		const observer = typeof win.MutationObserver === 'function'
			? new win.MutationObserver(syncOpeners) : null;
		observer?.observe?.(drawer, { attributes: true, attributeFilter: ['open'] });
		if (observer) cleanups.push(() => observer.disconnect());
		const desktop = win.matchMedia?.('(min-width: 960px)');
		const onBreakpoint = (event) => {
			if (event.matches && drawer.open) drawer.close();
		};
		desktop?.addEventListener?.('change', onBreakpoint);
		if (desktop) cleanups.push(() => desktop.removeEventListener?.('change', onBreakpoint));
		syncOpeners();
	}

	// Virtual keyboard: hide the fixed bottom nav while typing.
	const bottomNav = doc.querySelector?.('.mobile-bottom') || null;
	const viewport = win.visualViewport;
	if (bottomNav && viewport) {
		const onResize = () => {
			bottomNav.classList.toggle(
				'is-keyboard-hidden',
				keyboardOpen(win.innerHeight, viewport.height),
			);
		};
		on(viewport, 'resize', onResize);
		onResize();
	}

	// Live badges: phase 6 / cart fragments dispatch jaam:badge.
	on(doc, 'jaam:badge', (event) => {
		const { key, count } = event?.detail || {};
		if (!key || !Number.isFinite(Number(count))) return;
		const n = Math.max(0, Math.trunc(Number(count)));
		for (const badge of doc.querySelectorAll?.(`[data-jaam-badge="${key}"]`) || []) {
			badge.textContent = n > 0 ? faDigits(n) : '';
			badge.hidden = n === 0;
		}
	});

	// Back to top: smooth, instant under reduced motion.
	for (const button of doc.querySelectorAll?.('[data-back-top]') || []) {
		on(button, 'click', () => {
			const reduced = Boolean(
				win.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches,
			);
			win.scrollTo?.({ top: 0, behavior: reduced ? 'auto' : 'smooth' });
		});
	}

	return () => cleanups.forEach((fn) => fn());
}
