/**
 * Bottom-bars coordinator (JS-P1-T42; canon 01/02 §4.5.2). Mobile stack,
 * bottom to top: bottom navigation, sticky buy bar directly above it,
 * compare tray above both. No overlap in any visibility combination;
 * heights travel through --jaam-*-h variables and --scroll-pad-bottom so
 * focused content at page end is never hidden under the bars.
 * Phases 5 (sticky buy) and 6 (tray) depend on this task only, never on
 * each other, and add no second coexistence contract.
 *
 * CSS contract (step 2 / navigation.css): bars position with
 * bottom: var(--jaam-bottom-nav-h) etc.; .compare-tray.is-capsule is the
 * shrunken counter+compare pill; html scroll-padding-bottom uses
 * var(--scroll-pad-bottom).
 */

export function computeBarStack({ navH = 0, stickyH = 0, trayH = 0 } = {}) {
	const nav = Math.max(0, navH);
	const sticky = Math.max(0, stickyH);
	const tray = Math.max(0, trayH);
	return {
		navH: nav,
		stickyH: sticky,
		trayH: tray,
		stickyBottom: nav,
		trayBottom: nav + sticky,
		scrollPadBottom: nav + sticky + tray,
	};
}

export function createBarsCoordinator(options = {}) {
	const doc = options.document || globalThis.document;
	const win = options.window || globalThis.window;
	const bars = options.bars || {};
	let trayPreferredExpanded = false;
	let observer = null;

	function visibleHeight(el) {
		if (!el || el.hidden) return 0;
		try {
			if (win?.getComputedStyle?.(el)?.display === 'none') return 0;
		} catch {
			/* Measurement below still decides. */
		}
		return el.offsetHeight || 0;
	}

	function update() {
		const navH = visibleHeight(bars.nav);
		const stickyH = visibleHeight(bars.stickyBuy);
		const trayH = visibleHeight(bars.tray);
		const stack = computeBarStack({ navH, stickyH, trayH });
		const rootStyle = doc.documentElement.style;
		rootStyle.setProperty('--jaam-bottom-nav-h', `${stack.navH}px`);
		rootStyle.setProperty('--jaam-sticky-buy-h', `${stack.stickyH}px`);
		rootStyle.setProperty('--jaam-tray-h', `${stack.trayH}px`);
		rootStyle.setProperty(
			'--scroll-pad-bottom',
			`calc(${stack.scrollPadBottom}px + env(safe-area-inset-bottom, 0px) + 16px)`,
		);

		if (bars.tray) {
			// Beside a visible sticky buy bar the tray stays a capsule and
			// never auto-expands; when the bar hides, the user's preferred
			// state returns.
			const capsule = stickyH > 0;
			if (capsule && !bars.tray.classList.contains('is-capsule')) {
				// Capsule hides .tray-products/.tray-remove (display:none):
				// focus inside them would fall to <body> (audit r3 UX §4).
				// Move it to the first tray control that stays visible.
				const active = doc.activeElement;
				const inHiddenPart = (node) => {
					for (let n = node; n && n !== bars.tray; n = n.parentNode) {
						if (n.classList?.contains('tray-products')
							|| n.classList?.contains('tray-remove')) return true;
					}
					return false;
				};
				if (active && bars.tray.contains?.(active) && inHiddenPart(active)) {
					const toggle = bars.trayToggle
						|| bars.tray.querySelector?.('[data-tray-toggle]');
					const candidates = toggle ? [toggle]
						: [...(bars.tray.querySelectorAll?.(
							'a[href], button:not([disabled])') || [])]
							.filter((c) => !inHiddenPart(c));
					candidates[0]?.focus?.();
				}
			}
			bars.tray.classList.toggle('is-capsule', capsule);
			// aria-expanded belongs on the controlling button, never on
			// the non-interactive tray container (screen readers ignore
			// it there). Resolve ONLY an explicit trayToggle or the
			// tray's [data-tray-toggle]: falling back to the first button
			// put aria-expanded on the compare action (audit r2 UX §4).
			// No toggle in markup = no aria-expanded anywhere.
			bars.tray.removeAttribute?.('aria-expanded');
			const toggle = bars.trayToggle
				|| bars.tray.querySelector?.('[data-tray-toggle]');
			if (toggle) {
				toggle.setAttribute(
					'aria-expanded',
					String(capsule ? false : trayPreferredExpanded),
				);
				if (bars.tray.id && !toggle.getAttribute?.('aria-controls')) {
					toggle.setAttribute('aria-controls', bars.tray.id);
				}
			}
		}
		return stack;
	}

	function setTrayPreferred(expanded) {
		trayPreferredExpanded = Boolean(expanded);
		return update();
	}

	function observe() {
		update();
		const ResizeObserverCtor = options.ResizeObserver || win?.ResizeObserver;
		if (ResizeObserverCtor) {
			observer = new ResizeObserverCtor(() => update());
			for (const el of Object.values(bars)) {
				if (el) observer.observe(el);
			}
		}
		win?.addEventListener?.('resize', update);
		return () => {
			observer?.disconnect();
			win?.removeEventListener?.('resize', update);
		};
	}

	return { update, observe, setTrayPreferred };
}
