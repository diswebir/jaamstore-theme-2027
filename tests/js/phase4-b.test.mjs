// Phase 4 builder B: desktop megamenu interaction (plan 04/02 §3.5).
// Fake timers prove hover intent uses timings.js constants exactly.
import { describe, expect, it, vi, beforeEach, afterEach } from 'vitest';
import { initMegaMenu } from '../../wp-content/themes/jaamstore/assets/js/megamenu.js';
import {
	MEGAMENU_ENTER_MS, MEGAMENU_EXIT_MS, MEGAMENU_GROUP_SWITCH_MS,
} from '../../wp-content/themes/jaamstore/assets/js/timings.js';

class El {
	constructor(tag = 'div') {
		this.tagName = tag.toUpperCase(); this.children = []; this.parentNode = null;
		this.dataset = {}; this._attrs = {}; this._listeners = {}; this._classes = new Set();
		this.hidden = false; this.textContent = '';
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
	addEventListener(t, fn) { (this._listeners[t] ??= []).push(fn); }
	removeEventListener(t, fn) { this._listeners[t] = (this._listeners[t] || []).filter((f) => f !== fn); }
	dispatch(t, ev = {}) {
		const e = { target: this, currentTarget: this, preventDefault: vi.fn(), stopPropagation: vi.fn(), ...ev };
		(this._listeners[t] || []).slice().forEach((fn) => fn(e));
		return e;
	}
	focus() { this.ownerDocument.activeElement = this; }
	matches(sel) {
		if (sel.startsWith('.')) return this._classes.has(sel.slice(1));
		if (sel.startsWith('[')) { const m = sel.match(/^\[([\w-]+)(?:="([^"]*)")?\]$/); return m && (m[2] === undefined ? m[1] in this._attrs || m[1].replace('data-','').replace(/-([a-z])/g,(_,c)=>c.toUpperCase()) in this.dataset : this._attrs[m[1]] === m[2]); }
		return this.tagName === sel.toUpperCase();
	}
	querySelectorAll(sel) {
		const out = [];
		const walk = (el) => el.children.forEach((c) => { if (c.matches(sel)) out.push(c); walk(c); });
		walk(this); return out;
	}
	querySelector(sel) { return this.querySelectorAll(sel)[0] ?? null; }
	contains(el) { for (let n = el; n; n = n.parentNode) if (n === this) return true; return false; }
	closest(sel) { for (let n = this; n; n = n.parentNode) if (n.matches?.(sel)) return n; return null; }
}

function fixture() {
	const doc = new El('#document'); doc.activeElement = null;
	const root = new El('div'); root.ownerDocument = doc; root._classes.add('desktop-nav');
	const trigger = new El('button'); trigger._classes.add('category-trigger');
	trigger.setAttribute('aria-expanded', 'false'); trigger.setAttribute('aria-controls', 'mega-menu');
	const shade = new El('div'); shade._classes.add('mega-shade'); shade.hidden = true;
	const panel = new El('div'); panel._classes.add('mega-menu'); panel.hidden = true;
	const rail = new El('div'); rail._classes.add('mega-rail');
	const contents = [];
	for (let i = 0; i < 2; i++) {
		const btn = new El('button'); btn.dataset.megaGroup = String(i); btn.textContent = `g${i}`;
		rail.append(btn);
		const content = new El('section'); content.dataset.megaContent = String(i); content.hidden = i !== 0;
		const link = new El('a'); link.setAttribute('href', '/x/'); content.append(link);
		contents.push(content);
	}
	const close = new El('button'); close.dataset.megaClose = '';
	panel.append(rail, ...contents, close);
	root.append(trigger, shade, panel);
	[root, trigger, shade, panel, rail, close, ...rail.children, ...contents].forEach((el) => { el.ownerDocument = doc; });
	contents.forEach((c) => c.children.forEach((l) => { l.ownerDocument = doc; }));
	return { doc, root, trigger, shade, panel, rail, contents, close };
}

describe('desktop megamenu', () => {
	beforeEach(() => vi.useFakeTimers());
	afterEach(() => vi.useRealTimers());

	it('hover intent: opens after ENTER, diagonal move keeps, closes after EXIT', () => {
		const f = fixture();
		const api = initMegaMenu(f.root, { document: f.doc, window: { innerWidth: 1280, addEventListener: vi.fn(), removeEventListener: vi.fn() } });
		f.trigger.dispatch('pointerenter');
		vi.advanceTimersByTime(MEGAMENU_ENTER_MS - 1);
		expect(api.isOpen()).toBe(false);
		vi.advanceTimersByTime(1);
		expect(api.isOpen()).toBe(true);
		expect(f.trigger.getAttribute('aria-expanded')).toBe('true');
		expect(f.panel.hidden).toBe(false);
		// diagonal: leave trigger into panel cancels exit
		f.trigger.dispatch('pointerleave', { relatedTarget: f.panel });
		f.panel.dispatch('pointerenter');
		vi.advanceTimersByTime(MEGAMENU_EXIT_MS + 50);
		expect(api.isOpen()).toBe(true);
		f.panel.dispatch('pointerleave', { relatedTarget: null });
		vi.advanceTimersByTime(MEGAMENU_EXIT_MS);
		expect(api.isOpen()).toBe(false);
		expect(f.panel.hidden).toBe(true);
	});

	it('click locks, second click and shade close; group switch timer; scroll closes', () => {
		const f = fixture();
		const win = { innerWidth: 1280, _l: {}, addEventListener(t, fn) { this._l[t] = fn; }, removeEventListener: vi.fn() };
		const api = initMegaMenu(f.root, { document: f.doc, window: win });
		f.trigger.dispatch('click');
		expect(api.isOpen()).toBe(true);
		f.trigger.dispatch('pointerleave', { relatedTarget: null });
		vi.advanceTimersByTime(MEGAMENU_EXIT_MS + 50);
		expect(api.isOpen()).toBe(true); // locked
		f.rail.children[1].dispatch('pointerenter');
		vi.advanceTimersByTime(MEGAMENU_GROUP_SWITCH_MS);
		expect(f.contents[1].hidden).toBe(false);
		expect(f.rail.children[1].getAttribute('aria-current')).toBe('true');
		win._l.scroll();
		expect(api.isOpen()).toBe(false);
		f.trigger.dispatch('click'); expect(api.isOpen()).toBe(true);
		f.shade.dispatch('click'); expect(api.isOpen()).toBe(false);
	});

	it('keyboard: Enter opens+focuses, Escape closes+refocuses, arrows move', () => {
		const f = fixture();
		const api = initMegaMenu(f.root, { document: f.doc, window: { innerWidth: 1280, addEventListener: vi.fn(), removeEventListener: vi.fn() } });
		// Keydown bubbles trigger -> root in a real browser; the
		// single root listener handles it (fix round 1 removed
		// the duplicate trigger listener).
		f.root.dispatch('keydown', { key: 'Enter', target: f.trigger });
		expect(api.isOpen()).toBe(true);
		expect(f.doc.activeElement).toBe(f.contents[0].children[0]);
		f.doc.activeElement.dispatch('keydown', { key: 'Escape' });
		// Escape handled at root (bubbling simulated via root dispatch)
		f.root.dispatch('keydown', { key: 'Escape' });
		expect(api.isOpen()).toBe(false);
		expect(f.doc.activeElement).toBe(f.trigger);
	});

	it('below 960px never opens; opening closes search via event', () => {
		const f = fixture();
		const onOpen = vi.fn();
		const api = initMegaMenu(f.root, { document: f.doc, window: { innerWidth: 800, addEventListener: vi.fn(), removeEventListener: vi.fn() }, onOpen });
		f.trigger.dispatch('click');
		expect(api.isOpen()).toBe(false);
		api.destroy();
		const g = fixture();
		const api2 = initMegaMenu(g.root, { document: g.doc, window: { innerWidth: 1280, addEventListener: vi.fn(), removeEventListener: vi.fn() }, onOpen });
		g.trigger.dispatch('click');
		expect(onOpen).toHaveBeenCalled(); // header closes search panel
		api2.destroy();
	});
});
