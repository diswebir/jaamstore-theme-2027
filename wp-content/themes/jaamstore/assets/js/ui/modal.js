/**
 * Modal primitive (JS-P1-T36; plan 01/03 §6, top-layer contract 01/02
 * §4.5.1). Native <dialog>.showModal(): background (including the skip
 * link) is inert, Escape closes only the top layer, and a second dialog
 * (gallery) opened after the first stacks above it. This module adds the
 * parts the platform does not: initial focus, focus return, scroll lock
 * without layout shift, backdrop close, and a transitionend fallback so
 * closing never depends on an animation event (01/02 §4.4).
 *
 * Integration: import { initModals } from './ui/modal.js' in the main
 * entry and call initModals() once. Openers: [data-modal-open="<id>"].
 * Motion duration is read from the --motion-base token (step 2 CSS);
 * no duration is hardcoded here.
 */

const FOCUSABLE =
	'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), ' +
	'textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

export function createModalManager(options = {}) {
	const doc = options.document || globalThis.document;
	const win = options.window || globalThis.window;
	const stack = [];
	const openers = new WeakMap();
	const closing = new WeakSet();
	const inertedBy = new WeakMap(); // dialog -> elements we inerted (fallback)
	let scrollLocks = 0;
	let savedBodyStyle = null;

	function cssHidden(el) {
		// CSS-hidden (display:none / visibility:hidden on the element or an
		// ancestor) must leave the Tab cycle: a hidden focusable would
		// swallow focus invisibly. checkVisibility covers ancestors;
		// the computed-style walk is the fallback.
		if (typeof el.checkVisibility === 'function') {
			return !el.checkVisibility({ checkVisibilityCSS: true });
		}
		for (let node = el; node && node !== doc; node = node.parentNode) {
			try {
				const style = win?.getComputedStyle?.(node);
				if (style && (style.display === 'none' || style.visibility === 'hidden')) return true;
			} catch { /* measurement failure never blocks the trap */ }
		}
		return false;
	}

	function focusables(dialog) {
		return [...dialog.querySelectorAll(FOCUSABLE)].filter(
			(el) => !el.disabled && !el.hidden && el.getAttribute('tabindex') !== '-1' && !cssHidden(el),
		);
	}

	function reducedMotion() {
		return Boolean(win?.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches);
	}

	function motionMs(dialog) {
		try {
			const raw = win.getComputedStyle(dialog).getPropertyValue('--motion-base').trim();
			const value = Number.parseFloat(raw);
			if (!Number.isFinite(value)) return 0;
			return raw.endsWith('s') && !raw.endsWith('ms') ? value * 1000 : value;
		} catch {
			return 0;
		}
	}

	function dispatch(name, dialog) {
		try {
			const EventCtor = win?.CustomEvent || globalThis.CustomEvent;
			doc.dispatchEvent(new EventCtor(name, { detail: { dialog } }));
		} catch {
			/* Event dispatch is a notification, never a blocker. */
		}
	}

	function lockScroll() {
		scrollLocks += 1;
		if (scrollLocks > 1 || !doc.body) return;
		savedBodyStyle = {
			overflow: doc.body.style.overflow || '',
			paddingInlineEnd: doc.body.style.paddingInlineEnd || '',
		};
		const scrollbar = (win?.innerWidth || 0) - (doc.documentElement?.clientWidth || 0);
		doc.body.style.overflow = 'hidden';
		if (scrollbar > 0) {
			doc.body.style.paddingInlineEnd = `${scrollbar}px`;
		}
	}

	function unlockScroll() {
		scrollLocks = Math.max(0, scrollLocks - 1);
		if (scrollLocks > 0 || !doc.body || !savedBodyStyle) return;
		doc.body.style.overflow = savedBodyStyle.overflow;
		doc.body.style.paddingInlineEnd = savedBodyStyle.paddingInlineEnd;
		savedBodyStyle = null;
	}

	function ensureBound(dialog) {
		if (dialog.dataset.jaamModalBound) return;
		dialog.dataset.jaamModalBound = 'true';

		dialog.addEventListener('cancel', (event) => {
			// Escape: only the top layer closes; run our cleanup instead of
			// the platform default so scroll/focus always restore.
			event.preventDefault();
			if (stack[stack.length - 1] === dialog) close(dialog);
		});
		dialog.addEventListener('click', (event) => {
			if (event.target === dialog) close(dialog); // Backdrop.
		});
		dialog.addEventListener('keydown', (event) => {
			if (event.key !== 'Tab') return;
			const items = focusables(dialog);
			if (items.length === 0) {
				event.preventDefault();
				return;
			}
			const first = items[0];
			const last = items[items.length - 1];
			if (event.shiftKey && doc.activeElement === first) {
				event.preventDefault();
				last.focus();
			} else if (!event.shiftKey && doc.activeElement === last) {
				event.preventDefault();
				first.focus();
			}
		});
		for (const button of dialog.querySelectorAll('[data-modal-close]')) {
			button.addEventListener('click', () => close(dialog));
		}
	}

	function inertBackground(dialog) {
		// Non-dialog fallback has no top layer: inert everything that is
		// not the dialog or an ancestor of it (skip link included), so
		// the background truly leaves the tab order (audit r2 UX §4).
		// Only elements we set are restored, and only once.
		const inerted = [];
		for (let node = dialog; node?.parentNode; node = node.parentNode) {
			for (const sibling of node.parentNode.children || []) {
				if (sibling === node) continue;
				if (sibling.getAttribute?.('inert') !== null
					&& sibling.getAttribute?.('inert') !== undefined) continue;
				sibling.setAttribute?.('inert', '');
				inerted.push(sibling);
			}
			if (node.parentNode === doc.body) break;
		}
		inertedBy.set(dialog, inerted);
	}

	function restoreBackground(dialog) {
		for (const el of inertedBy.get(dialog) || []) el.removeAttribute?.('inert');
		inertedBy.delete(dialog);
	}

	function open(dialog, opts = {}) {
		if (!dialog || dialog.open || stack.includes(dialog)) return false;
		ensureBound(dialog);
		openers.set(dialog, opts.opener || doc.activeElement || null);

		if (typeof dialog.showModal === 'function') {
			dialog.showModal();
		} else {
			// Non-dialog fallback (normal layer, --z-modal in CSS): keep the
			// skip link and background out of the tab order manually.
			dialog.setAttribute('open', '');
			dialog.classList.add('modal--fallback');
			inertBackground(dialog);
		}
		stack.push(dialog);
		lockScroll();
		dispatch('jaam:dialog-open', dialog);

		const destructive = opts.destructive ?? dialog.dataset.destructive === 'true';
		const closeButton = dialog.querySelector('[data-modal-close]');
		const preferred = dialog.querySelector('[data-initial-focus]');
		const firstMeaningful = focusables(dialog).find((el) => el !== closeButton);
		const target = destructive ? closeButton : preferred || firstMeaningful || closeButton;
		if (target) {
			target.focus();
		} else {
			dialog.setAttribute('tabindex', '-1');
			dialog.focus?.();
		}
		return true;
	}

	function close(dialog) {
		if (!dialog || closing.has(dialog)) return false;
		if (!stack.includes(dialog) && !dialog.open) return false;
		closing.add(dialog);
		dialog.classList.add('is-closing');

		let finished = false;
		const onTransitionEnd = (event) => {
			// Child transitions bubble: only the dialog's own opacity
			// transition may finish the close (audit r2 UX §4).
			if (event.target !== dialog) return;
			if (event.propertyName && event.propertyName !== 'opacity') return;
			finish();
		};
		const finish = () => {
			if (finished) return; // Idempotent: event, timer or immediate.
			finished = true;
			dialog.removeEventListener?.('transitionend', onTransitionEnd);
			dialog.classList.remove('is-closing');
			if (typeof dialog.close === 'function' && dialog.open) {
				dialog.close();
			} else {
				dialog.removeAttribute?.('open');
				dialog.classList.remove('modal--fallback');
			}
			// Remove by identity at finish time, never by an index captured
			// at close start: simultaneous closes (gallery + modal inside
			// the transition window) shift indexes and would splice the
			// wrong dialog out of the stack.
			const at = stack.indexOf(dialog);
			if (at !== -1) stack.splice(at, 1);
			restoreBackground(dialog);
			unlockScroll();
			const opener = openers.get(dialog);
			openers.delete(dialog);
			closing.delete(dialog);
			if (stack.length > 0) {
				// Another dialog is still open: focus stays inside the
				// top dialog, never jumps to this dialog's opener behind
				// it (audit r2 UX §4).
				const top = stack[stack.length - 1];
				const inside = top.contains?.(doc.activeElement);
				if (!inside) {
					const target = focusables(top)[0] || top;
					if (target === top) top.setAttribute?.('tabindex', '-1');
					target.focus?.();
				}
			} else if (opener && opener.isConnected !== false
				&& !opener.disabled && !opener.hidden && !cssHidden(opener)
				&& typeof opener.focus === 'function') {
				opener.focus();
			} else {
				// Opener died or is CSS-hidden (audit r3 UX §4): focusing
				// it would drop focus to <body>. Fall back to #main
				// (tabindex=-1 in the templates), then the skip link.
				const fallback = doc.querySelector?.('#main')
					|| doc.querySelector?.('main')
					|| doc.querySelector?.('.skip-link');
				if (fallback && typeof fallback.focus === 'function') {
					if (fallback.getAttribute?.('tabindex') === null
						&& /^(MAIN|DIV|SECTION)$/.test(fallback.tagName || '')) {
						fallback.setAttribute?.('tabindex', '-1');
					}
					fallback.focus();
				}
			}
			dispatch('jaam:dialog-close', dialog);
		};

		const duration = reducedMotion() ? 0 : motionMs(dialog);
		if (duration <= 0) {
			finish();
		} else {
			dialog.addEventListener?.('transitionend', onTransitionEnd);
			// Canon fallback: token duration + 50ms, whichever fires first.
			setTimeout(finish, duration + 50);
		}
		return true;
	}

	function init(root = doc) {
		for (const opener of root.querySelectorAll('[data-modal-open]')) {
			if (opener.dataset.jaamModalOpenerBound) continue;
			opener.dataset.jaamModalOpenerBound = 'true';
			opener.addEventListener('click', () => {
				const dialog = doc.getElementById(opener.dataset.modalOpen);
				if (dialog) open(dialog, { opener });
			});
		}
		for (const dialog of root.querySelectorAll('dialog.modal')) {
			ensureBound(dialog);
		}
	}

	return { open, close, init, stack: () => [...stack] };
}

export function initModals(options = {}) {
	const manager = createModalManager(options);
	manager.init(options.root);
	return manager;
}
