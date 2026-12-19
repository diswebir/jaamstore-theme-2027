// Phase 5 builder B (JS-P5-T10/T11): card actions + rail arrows.
// Fake store = the phase-6 adapter contract; no network, no timers.
import { describe, expect, it, vi } from 'vitest';
import { initProductCards } from '../../wp-content/themes/jaamstore/assets/js/product-card.js';
import { initRail, railStep } from '../../wp-content/themes/jaamstore/assets/js/sliders.js';

class El {
	constructor(tag = 'div') {
		this.tagName = tag.toUpperCase(); this.children = []; this.parentNode = null;
		this.dataset = {}; this._attrs = {}; this._listeners = {}; this._classes = new Set();
		this.hidden = false; this.disabled = false; this.textContent = '';
		this.classList = {
			add: (...n) => n.forEach((x) => this._classes.add(x)),
			remove: (...n) => n.forEach((x) => this._classes.delete(x)),
			contains: (n) => this._classes.has(n),
			toggle: (n, f) => { const on = f === undefined ? !this._classes.has(n) : !!f; on ? this._classes.add(n) : this._classes.delete(n); return on; },
		};
	}
	append(...kids) { kids.forEach((k) => { k.parentNode = this; this.children.push(k); }); return this; }
	setAttribute(k, v) { this._attrs[k] = String(v); }
	getAttribute(k) { return this._attrs[k] ?? null; }
	removeAttribute(k) { delete this._attrs[k]; }
	addEventListener(t, fn) { (this._listeners[t] ??= []).push(fn); }
	removeEventListener(t, fn) { this._listeners[t] = (this._listeners[t] || []).filter((f) => f !== fn); }
	dispatch(t, ev = {}) {
		const e = { target: this, preventDefault: vi.fn(), ...ev };
		// bubble to ancestors (delegated click handler lives on root)
		for (let n = this; n; n = n.parentNode) (n._listeners[t] || []).slice().forEach((fn) => fn(e));
		return e;
	}
	matches(sel) {
		if (sel.includes(',')) {
			return sel.split(',').some((part) => this.matches(part.trim()));
		}
		if (sel.startsWith('.')) return this._classes.has(sel.slice(1));
		const m = sel.match(/^\[([\w-]+)(?:="([^"]*)")?\]$/);
		if (m) {
			const key = m[1].replace('data-', '').replace(/-([a-z])/g, (_, c) => c.toUpperCase());
			return m[2] === undefined ? key in this.dataset : this.dataset[key] === m[2];
		}
		return false;
	}
	querySelectorAll(sel) {
		// support ".money b" descendant form used by markInCart
		const parts = sel.split(' ');
		let level = [this];
		for (const part of parts) {
			const out = [];
			const walk = (el) => el.children.forEach((c) => { if (c.matches(part) || c.tagName === part.toUpperCase()) out.push(c); walk(c); });
			level.forEach(walk); level = out;
		}
		return level;
	}
	querySelector(sel) { return this.querySelectorAll(sel)[0] ?? null; }
	closest(sel) { for (let n = this; n; n = n.parentNode) if (n.matches?.(sel)) return n; return null; }
}

function card(id) {
	const c = new El('article'); c.dataset.jaamProductCard = ''; c.dataset.productId = String(id);
	c.dataset.cartUrl = '/cart/';
	const mk = (action) => {
		const b = new El('button'); b.dataset.jaamCardAction = action;
		b.setAttribute('aria-pressed', 'false'); c.append(b); return b;
	};
	const money = new El('span'); money._classes.add('money');
	const b = new El('b'); b.textContent = '۱۰۰'; money.append(b); c.append(money);
	return { c, fav: mk('favorite'), cmp: mk('compare'), cart: mk('cart') };
}

describe('product card actions', () => {
	it('optimistic favorite reverts on error; double click = one request', async () => {
		const root = new El(); const a = card(7); const twin = card(7);
		root.append(a.c, twin.c);
		let reject; const toggleFavorite = vi.fn(() => new Promise((_, r) => { reject = r; }));
		const toast = { show: vi.fn() };
		initProductCards(root, { store: { toggleFavorite }, toast, isOnline: () => true });
		a.fav.dispatch('click'); a.fav.dispatch('click');
		expect(toggleFavorite).toHaveBeenCalledTimes(1);
		expect(a.fav.getAttribute('aria-pressed')).toBe('true'); // optimistic, both rails
		expect(twin.fav.getAttribute('aria-pressed')).toBe('true');
		reject(new Error('سرور خطا داد'));
		await vi.waitFor(() => expect(a.fav.getAttribute('aria-pressed')).toBe('false'));
		expect(twin.fav.getAttribute('aria-pressed')).toBe('false');
		expect(toast.show).toHaveBeenCalled();
	});

	it('cart ticks only after server confirm; nonce_expired retries once', async () => {
		const root = new El(); const a = card(9); root.append(a.c);
		const err = Object.assign(new Error('expired'), { code: 'nonce_expired', status: 403 });
		const addToCart = vi.fn().mockRejectedValueOnce(err)
			.mockResolvedValue({ inCart: true, priceLabel: '۱۲٬۵۰۰٬۰۰۰' });
		const refreshState = vi.fn().mockResolvedValue(undefined);
		initProductCards(root, { store: { addToCart }, refreshState, toast: { show: vi.fn() }, isOnline: () => true });
		a.cart.dispatch('click');
		expect(a.cart.dataset.state).toBe('pending'); // not ticked yet
		await vi.waitFor(() => expect(a.cart.dataset.state).toBe('added'));
		expect(addToCart).toHaveBeenCalledTimes(2);
		expect(refreshState).toHaveBeenCalledTimes(1);
		expect(a.c.querySelector('.money b').textContent).toBe('۱۲٬۵۰۰٬۰۰۰');
	});

	it('offline and compare cap leave no optimistic state', async () => {
		const root = new El(); const a = card(3); root.append(a.c);
		const toast = { show: vi.fn() };
		initProductCards(root, {
			store: { toggleCompare: vi.fn() }, toast, isOnline: () => false,
		});
		a.cmp.dispatch('click');
		expect(a.cmp.getAttribute('aria-pressed')).toBe('false');
		expect(toast.show.mock.calls.flat().join(' ')).toContain('اتصال اینترنت قطع است');
	});
});

describe('product rail', () => {
	function rail({ scrollWidth, clientWidth, scrollLeft = 0 }) {
		const section = new El('section');
		const arrows = new El(); arrows.dataset.railArrows = ''; arrows.hidden = true;
		const prev = new El('button'); prev.dataset.railPrev = '';
		const next = new El('button'); next.dataset.railNext = '';
		arrows.append(prev, next);
		const track = new El(); track.dataset.railTrack = '';
		Object.assign(track, { scrollWidth, clientWidth, scrollLeft, scrollBy: vi.fn() });
		for (let i = 0; i < 6; i++) {
			const c = new El('article'); c._classes.add('product-card');
			c.offsetWidth = 200; c.offsetLeft = -i * 216; track.append(c);
		}
		section.append(arrows, track);
		const win = { addEventListener: vi.fn(), removeEventListener: vi.fn(),
			matchMedia: () => ({ matches: true }), getComputedStyle: () => ({ direction: 'rtl' }) };
		return { section, arrows, prev, next, track, win };
	}

	it('arrows only on real overflow; RTL next steps two cards leftward', () => {
		const fit = rail({ scrollWidth: 800, clientWidth: 800 });
		initRail(fit.section, { window: fit.win });
		expect(fit.arrows.hidden).toBe(true);

		const r = rail({ scrollWidth: 1400, clientWidth: 800 });
		initRail(r.section, { window: r.win });
		expect(r.arrows.hidden).toBe(false);
		expect(r.prev.disabled).toBe(true); // at inline start
		expect(r.next.disabled).toBe(false);
		expect(railStep(r.track)).toBe(432); // 2 x (200 + 16 gap)
		r.next.dispatch('click');
		expect(r.track.scrollBy).toHaveBeenCalledWith({ left: -432, behavior: 'auto' });
		r.track.scrollLeft = -600; // end reached (RTL negative model)
		r.track.dispatch('scroll');
		expect(r.next.disabled).toBe(true);
		expect(r.prev.disabled).toBe(false);
	});
});
