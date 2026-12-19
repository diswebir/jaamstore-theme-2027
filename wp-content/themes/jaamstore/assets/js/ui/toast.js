/**
 * Toast primitive (JS-P1-T37; plan 01/03 §6, top-layer contract 01/02
 * §4.5.1). Replace-single: one DOM node, no queue; a success never
 * replaces an unread error; an error with an action stays until manual
 * close; a success WITH an action stays at least errorMinMs
 * (5000ms, audit r4 UX §4 — keyboard users need time to Tab to the
 * action; hover/focus still pauses), plain success keeps successMs;
 * hover/focus pauses the timer and leaving extends it.
 *
 * Durations come ONLY from the timing owner (01/02 §4.4, assets/js/
 * timings.js): the integrator passes { successMs, errorMinMs,
 * extensionMs } from that module. No duration literal lives here, and
 * construction throws without them so a missing wiring fails loudly in
 * development instead of silently inventing timings.
 * Message text is set with textContent; error copy comes from the
 * phase-8 catalog via the caller.
 */

export function createToast(options = {}) {
	const doc = options.document || globalThis.document;
	const win = options.window || globalThis.window;
	const timings = options.timings || {};
	for (const key of ['successMs', 'errorMinMs', 'extensionMs']) {
		if (!Number.isFinite(timings[key]) || timings[key] <= 0) {
			throw new Error(`jaam toast: timings.${key} must come from timings.js (01/02 §4.4)`);
		}
	}
	const now = options.now || (() => Date.now());
	const raf =
		options.requestAnimationFrame ||
		win?.requestAnimationFrame?.bind(win) ||
		((cb) => setTimeout(cb, 0));

	let el = options.element || doc.getElementById?.('jaam-toast') || null;
	if (!el) {
		el = doc.createElement('div');
		el.className = 'toast';
		el.id = 'jaam-toast';
		el.setAttribute('popover', 'manual');
		el.hidden = true;
		const message = doc.createElement('span');
		message.className = 'toast-message';
		const action = doc.createElement('button');
		action.type = 'button';
		action.className = 'toast-action';
		action.hidden = true;
		const closeButton = doc.createElement('button');
		closeButton.type = 'button';
		closeButton.className = 'toast-close';
		closeButton.setAttribute('aria-label', 'بستن پیام');
		closeButton.textContent = '×';
		el.append(message, action, closeButton);
		doc.body.append(el);
	}
	const messageEl = el.querySelector('.toast-message');
	const actionEl = el.querySelector('.toast-action');
	const closeEl = el.querySelector('.toast-close');

	let state = null; // { type, hasAction }
	let timer = null;
	let deadline = 0;
	let remaining = 0;
	let paused = false;
	let returnFocus = null; // last element focused outside the toast
	let queuedStatus = null; // success held under an error (item 7)

	function clearTimer() {
		if (timer !== null) clearTimeout(timer);
		timer = null;
	}

	function arm(ms) {
		clearTimer();
		remaining = ms;
		if (!Number.isFinite(ms)) return; // Action error: manual close only.
		deadline = now() + ms;
		timer = setTimeout(() => close(), ms);
	}

	function popoverOpen() {
		try {
			return el.matches(':popover-open');
		} catch {
			return false;
		}
	}

	function present() {
		el.hidden = false;
		if (typeof el.showPopover === 'function') {
			if (!popoverOpen()) el.showPopover();
		} else {
			// No popover support: become a child of the active dialog so the
			// toast still sits above the modal (01/02 §4.5.1 fallback).
			const dialog = doc.querySelector?.('dialog[open]');
			if (dialog && el.parentNode !== dialog) dialog.append(el);
		}
		relocateIfCoveringFocus();
	}

	function overlapArea(a, t) {
		const w = Math.min(a.right, t.right) - Math.max(a.left, t.left);
		const h = Math.min(a.bottom, t.bottom) - Math.max(a.top, t.top);
		return w > 0 && h > 0 ? w * h : 0;
	}

	function relocateIfCoveringFocus() {
		// Toast must not cover the focused element (01/02 §4.2.1.7).
		// Always measure from the DEFAULT corner first: a toast left at
		// --top by a previous show must not be judged (and kept) there
		// without re-measuring the default corner.
		el.classList.remove('toast--top');
		const active = doc.activeElement;
		if (!active || active === doc.body || el.contains?.(active)) return;
		const a = active.getBoundingClientRect?.();
		const bottom = el.getBoundingClientRect?.();
		if (!a || !bottom || bottom.width === 0) return;
		const bottomOverlap = overlapArea(a, bottom);
		if (bottomOverlap === 0) return; // default corner is clear
		el.classList.add('toast--top');
		const top = el.getBoundingClientRect?.();
		// Both corners overlap (short viewport): keep the lesser cover.
		if (top && overlapArea(a, top) > bottomOverlap) el.classList.remove('toast--top');
	}

	function show(message, opts = {}) {
		const type = opts.type === 'error' ? 'error' : 'status';
		if (state && state.type === 'error' && type === 'status') {
			// Success never replaces an unread error — and
			// is never swallowed either (item 7): it queues
			// and shows when the error closes.
			queuedStatus = { message, opts };
			return false;
		}
		if (type === 'error') queuedStatus = null;
		const action = opts.action || null;
		state = { type, hasAction: Boolean(action) };
		paused = false;

		el.setAttribute('role', type === 'error' ? 'alert' : 'status');
		el.setAttribute('aria-live', type === 'error' ? 'assertive' : 'polite');
		el.classList.toggle('toast--error', type === 'error');

		if (actionEl) {
			if (action) {
				actionEl.textContent = action.label;
				actionEl.hidden = false;
				actionEl.onclick = () => {
					action.onClick?.();
					if (!action.keepOpen) close();
				};
			} else {
				// Never hide the focused action button under
				// focus (item 7): hand focus to close first.
				if (doc.activeElement === actionEl) closeEl?.focus?.();
				actionEl.hidden = true;
				actionEl.onclick = null;
			}
		}

		// Clear before presenting so the first measure is the empty toast,
		// then re-insert so replacing text in the same live node is
		// announced by screen readers. Relocate is re-measured AFTER the
		// text lands: measuring only the empty toast underestimates its
		// size and it can end up covering the focused element (r2 UX §4).
		messageEl.textContent = '';
		present();
		raf(() => {
			if (!state) return;
			messageEl.textContent = String(message ?? '');
			relocateIfCoveringFocus();
		});

		arm(type === 'error'
			? (action ? Infinity : timings.errorMinMs)
			: (action ? Math.max(timings.successMs, timings.errorMinMs) : timings.successMs));
		return true;
	}

	function close() {
		clearTimer();
		state = null;
		if (queuedStatus) {
			const next = queuedStatus;
			queuedStatus = null;
			// Show the held success; focus inside the toast
			// stays inside (close/action), never body.
			const focusInside = el.contains?.(doc.activeElement);
			show(next.message, next.opts);
			if (focusInside && doc.activeElement === doc.body) {
				closeEl?.focus?.();
			}
			return;
		}
		paused = false;
		const focusInside = el.contains?.(doc.activeElement);
		if (typeof el.hidePopover === 'function' && popoverOpen()) el.hidePopover();
		el.hidden = true;
		el.classList.remove('toast--top');
		// Focus must never fall to <body> when the toast closes under it:
		// return it to the element focused before the toast took focus.
		// If that element is gone/disabled/hidden, fall back to #main
		// (tabindex=-1 in the templates), then the skip link — never body.
		if (focusInside) {
			// CSS-hidden check mirrors modal.js cssHidden (audit r4 UX
			// §4): a return target hidden by CSS (display/visibility on
			// itself or an ancestor) cannot take focus — focus() would
			// silently drop to <body>. checkVisibility covers
			// ancestors; the computed-style walk is the fallback.
			const cssHidden = (node) => {
				if (typeof node.checkVisibility === 'function') {
					return !node.checkVisibility({ checkVisibilityCSS: true });
				}
				for (let n = node; n && n !== doc; n = n.parentNode) {
					try {
						const style = win?.getComputedStyle?.(n);
						if (style && (style.display === 'none'
							|| style.visibility === 'hidden')) return true;
					} catch { /* measurement failure never blocks return */ }
				}
				return false;
			};
			const usable = (node) => node && node.isConnected !== false
				&& !node.disabled && !node.hidden
				&& typeof node.focus === 'function' && !cssHidden(node);
			// Sequential, NOT '#main, main, .skip-link': a selector list
			// returns DOM order, i.e. the skip link before #main
			// (audit r3 UX §4).
			const fallback = [returnFocus, doc.querySelector?.('#main'),
				doc.querySelector?.('main'), doc.querySelector?.('.skip-link')]
				.find((node) => usable(node));
			if (usable(fallback)) {
				if (fallback.getAttribute?.('tabindex') === null
					&& /^(MAIN|DIV|SECTION)$/.test(fallback.tagName || '')) {
					fallback.setAttribute?.('tabindex', '-1');
				}
				fallback.focus();
			}
		}
	}

	function pause() {
		if (!state || paused || timer === null) return;
		paused = true;
		remaining = Math.max(0, deadline - now());
		clearTimer();
	}

	function resume() {
		if (!state || !paused) return;
		paused = false;
		arm(Math.max(remaining, timings.extensionMs));
	}

	doc.addEventListener?.('focusin', (event) => {
		if (event.target && !el.contains?.(event.target)) returnFocus = event.target;
	});
	el.addEventListener('mouseenter', pause);
	el.addEventListener('mouseleave', resume);
	el.addEventListener('focusin', pause);
	el.addEventListener('focusout', (event) => {
		if (!el.contains?.(event.relatedTarget)) resume();
	});
	closeEl?.addEventListener('click', close);

	// A fresh dialog would cover a popover shown before it: hide + show
	// again above the new top layer, preserving focus, message (no repeat
	// announcement) and the running timer.
	doc.addEventListener?.('jaam:dialog-open', () => {
		if (!state || typeof el.showPopover !== 'function' || !popoverOpen()) return;
		const focusedInside = el.contains?.(doc.activeElement) ? doc.activeElement : null;
		el.hidePopover();
		el.showPopover();
		focusedInside?.focus?.();
	});

	return {
		show,
		close,
		element: el,
		isVisible: () => state !== null,
		currentType: () => state?.type ?? null,
	};
}
