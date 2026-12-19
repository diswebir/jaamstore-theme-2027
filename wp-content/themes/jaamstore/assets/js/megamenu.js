/**
 * Desktop megamenu interaction (plan 04/02 JS-P4-T19..T21, §3.5).
 * Separate from header search (A) and mobile navigation.js (C).
 * Hover-intent timers are ONLY the phase-1 timings.js constants.
 * Diagonal pointer travel trigger->panel never closes. Click locks,
 * second click / shade / Escape / scroll closes. Keyboard:
 * Enter/Space opens to first link, arrows move rail<->content
 * (RTL-aware), Escape refocuses trigger, Tab past the end closes.
 * Below 960px never activates (drawer is step 3). Opening fires
 * onOpen + `jaam:megamenu-open` so header search closes;
 * `jaam:search-open` closes this menu. Z-order: phase-1 tokens.
 */
import {
	MEGAMENU_ENTER_MS,
	MEGAMENU_EXIT_MS,
	MEGAMENU_GROUP_SWITCH_MS,
	MEGAMENU_SWITCH_MS,
} from './timings.js?ver=1.0.0+8c5a9042';

const DESKTOP_MIN = 960;

export function initMegaMenu(root, options = {}) {
	if (!root) return { isOpen: () => false, open() {}, close() {}, destroy() {} };
	const doc = options.document ?? root.ownerDocument ?? globalThis.document;
	const win = options.window ?? globalThis.window;
	const trigger = root.querySelector('.category-trigger');
	const panel = root.querySelector('.mega-menu');
	const shade = root.querySelector('.mega-shade');
	const railButtons = [...root.querySelectorAll('[data-mega-group]')];
	const contents = [...root.querySelectorAll('[data-mega-content]')];
	const closeBtns = [...root.querySelectorAll('[data-mega-close]')];
	const allLink = root.querySelector('.mega-all');
	if (!trigger || !panel) return { isOpen: () => false, open() {}, close() {}, destroy() {} };

	let openState = false;
	let locked = false;
	let active = 0;
	let enterTimer = null;
	let exitTimer = null;
	let groupTimer = null;
	const timers = options.timers ?? { setTimeout, clearTimeout };
	const later = (fn, ms) => timers.setTimeout(fn, ms);
	const cancel = (id) => { if (id !== null) timers.clearTimeout(id); };
	const isDesktop = () => (win?.innerWidth ?? DESKTOP_MIN) >= DESKTOP_MIN;

	function setGroup(index, focusFirst = false) {
		active = Math.max(0, Math.min(index, contents.length - 1));
		railButtons.forEach((btn, i) => {
			btn.classList.toggle('chosen', i === active);
			if (i === active) btn.setAttribute('aria-current', 'true');
			else btn.removeAttribute?.('aria-current');
		});
		contents.forEach((c, i) => { c.hidden = i !== active; });
		if (focusFirst) contents[active]?.querySelector('a')?.focus();
	}

	function open({ lock = false, focusFirst = false } = {}) {
		if (!isDesktop()) return;
		cancel(enterTimer); cancel(exitTimer);
		locked = lock || locked;
		if (!openState) {
			openState = true;
			panel.hidden = false;
			if (shade) shade.hidden = false;
			trigger.setAttribute('aria-expanded', 'true');
			options.onOpen?.();
			const CE = win?.CustomEvent ?? globalThis.CustomEvent;
			if (CE && root.dispatchEvent) {
				root.dispatchEvent(new CE('jaam:megamenu-open', { bubbles: true }));
			}
		}
		if (focusFirst) contents[active]?.querySelector('a')?.focus();
	}

	function close({ refocus = false } = {}) {
		cancel(enterTimer); cancel(exitTimer); cancel(groupTimer);
		openState = false;
		locked = false;
		panel.hidden = true;
		if (shade) shade.hidden = true;
		trigger.setAttribute('aria-expanded', 'false');
		if (refocus) trigger.focus();
	}

	const scheduleOpen = (ms) => {
		if (openState || !isDesktop()) return;
		cancel(exitTimer); cancel(enterTimer);
		enterTimer = later(() => open(), ms);
	};
	const scheduleClose = () => {
		cancel(enterTimer);
		if (!openState || locked) return;
		cancel(exitTimer);
		exitTimer = later(() => close(), MEGAMENU_EXIT_MS);
	};

	const onTriggerEnter = () => scheduleOpen(MEGAMENU_ENTER_MS);
	const onNavSwitchEnter = () => { if (!openState) scheduleOpen(MEGAMENU_SWITCH_MS); };
	const onLeave = (e) => {
		if (e?.relatedTarget && root.contains?.(e.relatedTarget)) return;
		scheduleClose();
	};
	const onPanelEnter = () => { cancel(exitTimer); cancel(enterTimer); };
	const onTriggerClick = () => {
		if (!isDesktop()) return;
		if (openState && locked) close();
		else open({ lock: true });
	};
	const onShadeClick = () => close();
	const onScroll = () => { if (openState) close(); };
	const onSearchOpen = () => { if (openState) close(); };

	trigger.addEventListener('pointerenter', onTriggerEnter);
	trigger.addEventListener('pointerleave', onLeave);
	trigger.addEventListener('click', onTriggerClick);
	panel.addEventListener('pointerenter', onPanelEnter);
	panel.addEventListener('pointerleave', onLeave);
	shade?.addEventListener('click', onShadeClick);
	const onCloseClick = () => close({ refocus: true });
	closeBtns.forEach((btn) => btn.addEventListener('click', onCloseClick));
	win?.addEventListener?.('scroll', onScroll, { passive: true });
	doc?.addEventListener?.('jaam:search-open', onSearchOpen);
	root.querySelectorAll('.nav-row > a').forEach((a) =>
		a.addEventListener('pointerenter', onNavSwitchEnter));

	railButtons.forEach((btn, i) => {
		btn.addEventListener('pointerenter', () => {
			cancel(groupTimer);
			groupTimer = later(() => setGroup(i), MEGAMENU_GROUP_SWITCH_MS);
		});
		btn.addEventListener('click', () => setGroup(i));
		btn.addEventListener('focus', () => setGroup(i));
	});

	// Every focusable in the open panel, in DOM order: rail,
	// all-categories, active section links AND its close
	// button (phase-4 fix round 1, UX audit 2 — close/all
	// were missing, so Tab could strand focus).
	const focusables = () => [
		...railButtons,
		allLink,
		...(contents[active]?.querySelectorAll('a, button') ?? []),
	].filter(Boolean);

	const onKeydown = (e) => {
		const target = e.target;
		if (target === trigger && (e.key === 'Enter' || e.key === ' ')) {
			e.preventDefault();
			open({ lock: true, focusFirst: true });
			return;
		}
		if (!openState) return;
		if (e.key === 'Escape') { e.preventDefault(); close({ refocus: true }); return; }
		const items = focusables();
		const idx = items.indexOf(target);
		if (e.key === 'Tab' && idx === items.length - 1 && !e.shiftKey) {
			// Deterministic focus hand-off: never hide the panel
			// under the focused element (focus would drop to
			// the document start).
			e.preventDefault();
			close({ refocus: true });
			return;
		}
		if (e.key === 'Tab' && e.shiftKey && idx === 0) {
			e.preventDefault();
			close({ refocus: true });
			return;
		}
		if (idx < 0) return;
		const inRail = railButtons.includes(target);
		if (e.key === 'ArrowDown') { e.preventDefault(); items[Math.min(idx + 1, items.length - 1)]?.focus(); }
		else if (e.key === 'ArrowUp') { e.preventDefault(); items[Math.max(idx - 1, 0)]?.focus(); }
		else if (e.key === 'ArrowLeft' && inRail) {
			e.preventDefault(); contents[active]?.querySelector('a')?.focus();
		} else if (e.key === 'ArrowRight' && !inRail) {
			e.preventDefault(); railButtons[active]?.focus();
		}
	};
	// One keydown listener (root): trigger events bubble here;
	// the old second trigger listener ran every key twice.
	root.addEventListener('keydown', onKeydown);
	setGroup(0);

	return {
		isOpen: () => openState,
		open: (opts = {}) => open({ lock: true, ...opts }),
		close: () => close(),
		setGroup,
		destroy() {
			close();
			trigger.removeEventListener?.('pointerenter', onTriggerEnter);
			trigger.removeEventListener?.('pointerleave', onLeave);
			trigger.removeEventListener?.('click', onTriggerClick);
			closeBtns.forEach((btn) => btn.removeEventListener?.('click', onCloseClick));
			panel.removeEventListener?.('pointerenter', onPanelEnter);
			panel.removeEventListener?.('pointerleave', onLeave);
			shade?.removeEventListener?.('click', onShadeClick);
			root.removeEventListener?.('keydown', onKeydown);
			win?.removeEventListener?.('scroll', onScroll);
			doc?.removeEventListener?.('jaam:search-open', onSearchOpen);
		},
	};
}

/** Auto-init when the header renders the desktop nav (builder A). */
export function initDesktopNavigation(options = {}) {
	const doc = options.document ?? globalThis.document;
	const root = doc?.querySelector?.('[data-jaam-megamenu]');
	return root ? initMegaMenu(root, options) : null;
}
