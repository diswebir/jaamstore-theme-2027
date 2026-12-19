// JS-P1-T36/T37/T42 unit tests. No jsdom in the pinned lockfile, so a
// minimal fake DOM implements exactly the surface the ui modules use.
// Live-browser keyboard/axe proof remains the G1 gate (see step-3 report).
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createModalManager } from '../../wp-content/themes/jaamstore/assets/js/ui/modal.js';
import { createToast } from '../../wp-content/themes/jaamstore/assets/js/ui/toast.js';
import {
	computeBarStack,
	createBarsCoordinator,
} from '../../wp-content/themes/jaamstore/assets/js/ui/bars.js';
import {
	heroDwellMs,
	TOAST_TIMINGS,
	transitionFallbackMs,
} from '../../wp-content/themes/jaamstore/assets/js/timings.js';

class FakeClassList {
	constructor(el) { this.el = el; }
	add(...names) { names.forEach((n) => this.el._classes.add(n)); }
	remove(...names) { names.forEach((n) => this.el._classes.delete(n)); }
	contains(name) { return this.el._classes.has(name); }
	toggle(name, force) {
		const on = force === undefined ? !this.contains(name) : Boolean(force);
		if (on) this.add(name); else this.remove(name);
		return on;
	}
}

class FakeElement {
	constructor(tag, doc) {
		this.tagName = tag.toUpperCase();
		this.ownerDocument = doc;
		this.children = [];
		this.parentNode = null;
		this.dataset = {};
		this._classes = new Set();
		this.classList = new FakeClassList(this);
		this._attrs = {};
		this._listeners = {};
		this.style = { setProperty: (k, v) => { this.style[k] = v; } };
		this.hidden = false;
		this.disabled = false;
		this.open = false;
		this._popoverOpen = false;
		this.rect = { left: 0, top: 0, right: 0, bottom: 0, width: 0, height: 0 };
		this.offsetHeight = 0;
		this._text = '';
	}
	get className() { return [...this._classes].join(' '); }
	set className(value) { this._classes = new Set(String(value).split(/\s+/).filter(Boolean)); }
	get id() { return this._attrs.id || ''; }
	set id(value) { this._attrs.id = value; }
	get textContent() { return this._text; }
	set textContent(value) { this._text = String(value); }
	setAttribute(name, value) { this._attrs[name] = String(value); }
	getAttribute(name) { return name in this._attrs ? this._attrs[name] : null; }
	removeAttribute(name) { delete this._attrs[name]; }
	append(...nodes) {
		for (const node of nodes) { node.parentNode = this; this.children.push(node); }
	}
	contains(node) {
		if (!node) return false;
		if (node === this) return true;
		return this.children.some((child) => child.contains(node));
	}
	addEventListener(type, fn) { (this._listeners[type] ||= []).push(fn); }
	removeEventListener(type, fn) {
		this._listeners[type] = (this._listeners[type] || []).filter((f) => f !== fn);
	}
	dispatch(type, event = {}) {
		event.type = type;
		event.target ??= this;
		event.preventDefault ??= () => { event.defaultPrevented = true; };
		for (const fn of [...(this._listeners[type] || [])]) fn(event);
		return event;
	}
	focus() { this.ownerDocument.activeElement = this; }
	getBoundingClientRect() { return this.rect; }
	showModal() { this.open = true; }
	close() { this.open = false; }
	showPopover() { this._popoverOpen = true; }
	hidePopover() { this._popoverOpen = false; }
	matches(selector) {
		if (selector === ':popover-open') return this._popoverOpen;
		return selector.split(',').some((part) => this._matchesOne(part.trim()));
	}
	_matchesOne(selector) {
		if (selector.includes(':not([disabled])') && this.disabled) return false;
		selector = selector.replace(/:not\([^)]*\)/g, '');
		const tag = selector.match(/^[a-z]+/i)?.[0];
		if (tag && this.tagName !== tag.toUpperCase()) return false;
		for (const cls of selector.matchAll(/\.([\w-]+)/g)) {
			if (!this._classes.has(cls[1])) return false;
		}
		for (const attr of selector.matchAll(/\[([\w-]+)(?:="([^"]*)")?\]/g)) {
			const value = this.getAttribute(attr[1]);
			const datasetKey = attr[1].replace(/^data-/, '').replace(/-(\w)/g, (_, c) => c.toUpperCase());
			const present = value !== null || datasetKey in this.dataset;
			if (!present) return false;
			if (attr[2] !== undefined && value !== attr[2]) return false;
		}
		if (!tag && !selector.includes('.') && !selector.includes('[')) return false;
		return true;
	}
	querySelectorAll(selector) {
		const out = [];
		const walk = (el) => {
			for (const child of el.children) {
				if (child.matches(selector)) out.push(child);
				walk(child);
			}
		};
		walk(this);
		return out;
	}
	querySelector(selector) { return this.querySelectorAll(selector)[0] || null; }
}

function makeEnv() {
	const doc = {
		_listeners: {},
		activeElement: null,
		createElement: (tag) => new FakeElement(tag, doc),
		addEventListener(type, fn) { (this._listeners[type] ||= []).push(fn); },
		dispatchEvent(event) {
			for (const fn of [...(this._listeners[event.type] || [])]) fn(event);
			return true;
		},
		getElementById(id) {
			return doc.body.querySelectorAll('[id]').find((el) => el.id === id) || null;
		},
		querySelector(selector) { return doc.body.querySelector(selector); },
		querySelectorAll(selector) { return doc.body.querySelectorAll(selector); },
	};
	doc.body = new FakeElement('body', doc);
	doc.documentElement = new FakeElement('html', doc);
	doc.documentElement.clientWidth = 1000;
	doc.activeElement = doc.body;
	const rafQueue = [];
	const win = {
		innerWidth: 1015,
		matchMedia: () => ({ matches: false }),
		getComputedStyle: (el) => ({
			getPropertyValue: () => '0ms',
			display: el._display || 'block',
		}),
		CustomEvent: class { constructor(type, init) { this.type = type; this.detail = init?.detail; } },
		requestAnimationFrame: (cb) => { rafQueue.push(cb); return rafQueue.length; },
		addEventListener: () => {},
		removeEventListener: () => {},
	};
	return { doc, win, flushRaf: () => { while (rafQueue.length) rafQueue.shift()(); } };
}

function makeDialog(doc, { destructive = false } = {}) {
	const dialog = doc.createElement('dialog');
	dialog.className = 'modal';
	if (destructive) dialog.dataset.destructive = 'true';
	const close = doc.createElement('button');
	close.setAttribute('data-modal-close', '');
	const action = doc.createElement('button');
	action.setAttribute('data-initial-focus', '');
	const last = doc.createElement('a');
	last.setAttribute('href', '/x');
	dialog.append(close, action, last);
	doc.body.append(dialog);
	return { dialog, close, action, last };
}

describe('modal (JS-P1-T36)', () => {
	it('opens top-layer, focuses first meaningful control, locks scroll', () => {
		const { doc, win } = makeEnv();
		const opener = doc.createElement('button');
		doc.body.append(opener);
		opener.focus();
		const { dialog, action } = makeDialog(doc);
		const manager = createModalManager({ document: doc, window: win });
		expect(manager.open(dialog, { opener })).toBe(true);
		expect(dialog.open).toBe(true);
		expect(doc.activeElement).toBe(action);
		expect(doc.body.style.overflow).toBe('hidden');
		expect(doc.body.style.paddingInlineEnd).toBe('15px');
		manager.close(dialog);
		expect(dialog.open).toBe(false);
		expect(doc.activeElement).toBe(opener);
		expect(doc.body.style.overflow).toBe('');
	});

	it('destructive modal focuses close; Tab wraps inside', () => {
		const { doc, win } = makeEnv();
		const { dialog, close, last } = makeDialog(doc, { destructive: true });
		const manager = createModalManager({ document: doc, window: win });
		manager.open(dialog);
		expect(doc.activeElement).toBe(close);
		last.focus();
		const event = dialog.dispatch('keydown', { key: 'Tab', shiftKey: false });
		expect(event.defaultPrevented).toBe(true);
		expect(doc.activeElement).toBe(close);
	});

	it('Escape (cancel) closes only the top layer: gallery over modal', () => {
		const { doc, win } = makeEnv();
		const modal = makeDialog(doc);
		const gallery = makeDialog(doc);
		const manager = createModalManager({ document: doc, window: win });
		manager.open(modal.dialog);
		manager.open(gallery.dialog);
		gallery.dialog.dispatch('cancel', {});
		expect(gallery.dialog.open).toBe(false);
		expect(modal.dialog.open).toBe(true);
		expect(doc.body.style.overflow).toBe('hidden'); // Still locked by modal.
		modal.dialog.dispatch('cancel', {});
		expect(modal.dialog.open).toBe(false);
		expect(doc.body.style.overflow).toBe('');
	});

	it('backdrop click closes; content click does not', () => {
		const { doc, win } = makeEnv();
		const { dialog, action } = makeDialog(doc);
		const manager = createModalManager({ document: doc, window: win });
		manager.open(dialog);
		dialog.dispatch('click', { target: action });
		expect(dialog.open).toBe(true);
		dialog.dispatch('click', { target: dialog });
		expect(dialog.open).toBe(false);
	});
});

describe('toast (JS-P1-T37)', () => {
	beforeEach(() => vi.useFakeTimers());
	afterEach(() => vi.useRealTimers());
	// Test-only timing values; production values come from timings.js.
	const timings = { successMs: 1000, errorMinMs: 2000, extensionMs: 500 };

	it('throws without timing-owner values', () => {
		const { doc, win } = makeEnv();
		expect(() => createToast({ document: doc, window: win })).toThrow(/timings\.js/);
	});

	it('replace-single, success never replaces unread error, role switches', () => {
		const { doc, win, flushRaf } = makeEnv();
		let clock = 0;
		const toast = createToast({ document: doc, window: win, timings, now: () => clock });
		const node = toast.element;
		expect(toast.show('انجام شد')).toBe(true);
		flushRaf();
		expect(node.querySelector('.toast-message').textContent).toBe('انجام شد');
		expect(node.getAttribute('role')).toBe('status');

		expect(toast.show('خطا رخ داد', { type: 'error' })).toBe(true);
		flushRaf();
		expect(toast.element).toBe(node); // Same node, no queue.
		expect(node.getAttribute('role')).toBe('alert');
		expect(toast.show('موفقیت')).toBe(false); // Queued under error.
		flushRaf();
		expect(node.querySelector('.toast-message').textContent).toBe('خطا رخ داد');

		clock += 2000;
		vi.advanceTimersByTime(2000);
		// Fix round 2 item 7: the queued success is not
		// swallowed — it shows when the error closes.
		flushRaf();
		expect(toast.isVisible()).toBe(true);
		expect(node.querySelector('.toast-message').textContent).toBe('موفقیت');
	});

	it('error with action stays until manual close; hover pauses + extends', () => {
		const { doc, win, flushRaf } = makeEnv();
		let clock = 0;
		const toast = createToast({ document: doc, window: win, timings, now: () => clock });
		const onClick = vi.fn();
		toast.show('خطا', { type: 'error', action: { label: 'تلاش دوباره', onClick } });
		flushRaf();
		vi.advanceTimersByTime(60000);
		expect(toast.isVisible()).toBe(true);
		toast.element.querySelector('.toast-action').onclick();
		expect(onClick).toHaveBeenCalledOnce();
		expect(toast.isVisible()).toBe(false);

		toast.show('پیام');
		flushRaf();
		clock = 900; // 100ms left of successMs.
		toast.element.dispatch('mouseenter', {});
		vi.advanceTimersByTime(5000);
		expect(toast.isVisible()).toBe(true); // Paused under hover.
		toast.element.dispatch('mouseleave', {});
		vi.advanceTimersByTime(499);
		expect(toast.isVisible()).toBe(true); // Extension floor applies.
		vi.advanceTimersByTime(1);
		expect(toast.isVisible()).toBe(false);
	});

	it('re-popovers above a fresh dialog, preserving focus and message', () => {
		const { doc, win, flushRaf } = makeEnv();
		const toast = createToast({ document: doc, window: win, timings, now: () => 0 });
		toast.show('خطا', { type: 'error', action: { label: 'تلاش دوباره', onClick: () => {} } });
		flushRaf();
		const action = toast.element.querySelector('.toast-action');
		action.focus();
		const hide = vi.spyOn(toast.element, 'hidePopover');
		const show = vi.spyOn(toast.element, 'showPopover');
		doc.dispatchEvent(new win.CustomEvent('jaam:dialog-open', { detail: {} }));
		expect(hide).toHaveBeenCalledOnce();
		expect(show).toHaveBeenCalledOnce();
		expect(doc.activeElement).toBe(action);
		expect(toast.element.querySelector('.toast-message').textContent).toBe('خطا');
	});
});

describe('bars (JS-P1-T42)', () => {
	it('computeBarStack offsets never overlap', () => {
		expect(computeBarStack({ navH: 64, stickyH: 72, trayH: 56 })).toEqual({
			navH: 64, stickyH: 72, trayH: 56,
			stickyBottom: 64, trayBottom: 136, scrollPadBottom: 192,
		});
		expect(computeBarStack({}).scrollPadBottom).toBe(0);
	});

	it('update sets height vars, scroll pad, and tray capsule beside sticky buy', () => {
		const { doc, win } = makeEnv();
		const nav = doc.createElement('nav'); nav.offsetHeight = 64;
		const stickyBuy = doc.createElement('div'); stickyBuy.offsetHeight = 72;
		const tray = doc.createElement('div'); tray.offsetHeight = 56;
		const trayToggle = doc.createElement('button');
		trayToggle.setAttribute('data-tray-toggle', '');
		tray.append(trayToggle);
		const bars = createBarsCoordinator({
			document: doc, window: win, bars: { nav, stickyBuy, tray },
		});
		bars.setTrayPreferred(true);
		const style = doc.documentElement.style;
		expect(style['--jaam-bottom-nav-h']).toBe('64px');
		expect(style['--scroll-pad-bottom']).toContain('192px');
		expect(style['--scroll-pad-bottom']).toContain('safe-area-inset-bottom');
		expect(tray.classList.contains('is-capsule')).toBe(true);
		expect(tray.getAttribute('aria-expanded')).toBeNull(); // container: never
		expect(trayToggle.getAttribute('aria-expanded')).toBe('false');

		stickyBuy.hidden = true;
		bars.update();
		expect(tray.classList.contains('is-capsule')).toBe(false);
		expect(trayToggle.getAttribute('aria-expanded')).toBe('true'); // Preference returns.
		expect(style['--scroll-pad-bottom']).toContain('120px');
	});
});

describe('timings owner (01/02 §4.4)', () => {
	it('toast timings and hero dwell formula', () => {
		expect(TOAST_TIMINGS.successMs).toBeGreaterThan(0);
		expect(TOAST_TIMINGS.errorMinMs).toBeGreaterThan(TOAST_TIMINGS.successMs);
		expect(heroDwellMs(0)).toBe(6000);
		expect(heroDwellMs(184)).toBe(10360); // 64+120 grapheme ceiling case.
		expect(heroDwellMs(10000)).toBe(12000);
		expect(transitionFallbackMs(250)).toBe(300);
	});
});
