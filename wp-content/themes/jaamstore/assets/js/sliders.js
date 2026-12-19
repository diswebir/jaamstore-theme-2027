/**
 * Horizontal product rails (JS-P5-T11; plan 05/02 §2.5).
 *
 * Progressive enhancement only: the track is a native RTL scroller
 * with scroll-snap, so without this file every card is reachable.
 * Arrows appear only on REAL overflow at the current width (never
 * by card count), are re-measured on resize, step exactly two
 * cards, never wrap around, and disable at the ends. RTL scrollLeft
 * runs negative in current browsers; the step sign comes from the
 * track's computed direction, and end detection uses |scrollLeft|
 * so the legacy positive model degrades to the same answer.
 */

export function railStep(track) {
	const cards = track.querySelectorAll('.product-card');
	if (!cards.length) return track.clientWidth || 0;
	const first = cards[0];
	const gap = cards.length > 1
		? Math.abs(cards[1].offsetLeft - first.offsetLeft) - first.offsetWidth
		: 0;
	return 2 * (first.offsetWidth + Math.max(0, gap));
}

export function initRail(section, options = {}) {
	const win = options.window || globalThis.window;
	const track = section.querySelector('[data-rail-track]');
	const arrows = section.querySelector('[data-rail-arrows]');
	const prev = section.querySelector('[data-rail-prev]');
	const next = section.querySelector('[data-rail-next]');
	if (!track) return null;
	const reduced = () => win?.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
	const isRtl = () => (options.direction
		|| win?.getComputedStyle?.(track)?.direction || 'rtl') === 'rtl';
	const maxScroll = () => Math.max(0, track.scrollWidth - track.clientWidth);

	function update() {
		const overflow = maxScroll() > 1;
		if (arrows) arrows.hidden = !overflow;
		const pos = Math.abs(track.scrollLeft || 0);
		// In RTL, "prev" returns toward the inline start (pos -> 0).
		if (prev) prev.disabled = !overflow || pos <= 1;
		if (next) next.disabled = !overflow || pos >= maxScroll() - 1;
		return overflow;
	}
	function step(direction) { // +1 toward the end, -1 toward the start
		const delta = railStep(track) * direction * (isRtl() ? -1 : 1);
		track.scrollBy({ left: delta, behavior: reduced() ? 'auto' : 'smooth' });
	}
	const onPrev = () => step(-1);
	const onNext = () => step(1);
	prev?.addEventListener('click', onPrev);
	next?.addEventListener('click', onNext);
	track.addEventListener?.('scroll', update, { passive: true });
	win?.addEventListener?.('resize', update);
	let observer = null;
	if (typeof win?.ResizeObserver === 'function') {
		observer = new win.ResizeObserver(update);
		observer.observe(track);
	}
	// Keyboard focus on an off-view card pulls it into view (§2.5);
	// native focus scrolling usually does this, this is the guard.
	const onFocusIn = (event) => {
		const card = event.target?.closest?.('.product-card');
		if (!card || typeof card.getBoundingClientRect !== 'function'
			|| typeof track.getBoundingClientRect !== 'function') return;
		const c = card.getBoundingClientRect();
		const t = track.getBoundingClientRect();
		if (c.left < t.left || c.right > t.right) {
			card.scrollIntoView?.({ block: 'nearest', inline: 'nearest' });
		}
	};
	track.addEventListener?.('focusin', onFocusIn);
	update();
	return {
		update,
		destroy() {
			prev?.removeEventListener?.('click', onPrev);
			next?.removeEventListener?.('click', onNext);
			track.removeEventListener?.('scroll', update);
			track.removeEventListener?.('focusin', onFocusIn);
			win?.removeEventListener?.('resize', update);
			observer?.disconnect();
		},
	};
}

export function initProductRails(root, options = {}) {
	const scope = root || options.document || globalThis.document;
	return [...scope.querySelectorAll('[data-jaam-rail]')]
		.map((section) => initRail(section, options))
		.filter(Boolean);
}

// Auto-init (phase 5 E): home route only (Enqueue); arrows
// reveal on real overflow, without JS cards stay reachable.
if (typeof document !== 'undefined'
	&& document.querySelector('[data-jaam-rail]')) {
	initProductRails(document);
}
