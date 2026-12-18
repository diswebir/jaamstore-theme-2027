// Phase 4 step 3 (builder C): navigation.js accordion/badge/keyboard.
import { describe, expect, it, vi } from 'vitest';
import {
	faDigits,
	initNavigation,
	keyboardOpen,
} from '../../wp-content/themes/jaamstore/assets/js/navigation.js';

class El {
	constructor(id = '') {
		this.id = id;
		this.attrs = {};
		this.listeners = {};
		this.hidden = false;
		this.open = false;
		this.textContent = '';
		this.classes = new Set();
		this.classList = {
			toggle: (name, force) => (force ? this.classes.add(name) : this.classes.delete(name)),
			contains: (name) => this.classes.has(name),
		};
		this.children = { '[data-drawer-accordion]': [] };
	}
	getAttribute(name) { return this.attrs[name] ?? null; }
	setAttribute(name, value) { this.attrs[name] = value; }
	addEventListener(type, fn) { (this.listeners[type] ||= []).push(fn); }
	removeEventListener(type, fn) {
		this.listeners[type] = (this.listeners[type] || []).filter((f) => f !== fn);
	}
	dispatch(type, event = {}) { (this.listeners[type] || []).forEach((fn) => fn(event)); }
	querySelectorAll(sel) { return this.children[sel] || []; }
	close() { this.open = false; this.dispatch('close'); }
}

function fixture() {
	const drawer = new El('jaam-mobile-drawer');
	const btnA = new El(); btnA.setAttribute('aria-controls', 'p-a'); btnA.setAttribute('aria-expanded', 'false');
	const btnB = new El(); btnB.setAttribute('aria-controls', 'p-b'); btnB.setAttribute('aria-expanded', 'false');
	drawer.children['[data-drawer-accordion]'] = [btnA, btnB];
	const panelA = new El('p-a'); panelA.hidden = true;
	const panelB = new El('p-b'); panelB.hidden = true;
	const opener = new El(); opener.setAttribute('aria-expanded', 'false');
	const bottom = new El();
	const badge = new El(); badge.hidden = true;
	const backTop = new El();
	const byId = { 'jaam-mobile-drawer': drawer, 'p-a': panelA, 'p-b': panelB };
	const doc = new El();
	doc.getElementById = (id) => byId[id] || null;
	doc.querySelector = (sel) => (sel === '.mobile-bottom' ? bottom : null);
	doc.querySelectorAll = (sel) => ({
		'[data-drawer-opener]': [opener],
		'[data-jaam-badge="cart"]': [badge],
		'[data-back-top]': [backTop],
	}[sel] || []);
	const viewport = new El(); viewport.height = 700;
	const win = {
		innerHeight: 700,
		visualViewport: viewport,
		matchMedia: (q) => ({
			matches: q.includes('reduced-motion'),
			addEventListener: vi.fn(),
			removeEventListener: vi.fn(),
		}),
		scrollTo: vi.fn(),
	};
	return { drawer, btnA, btnB, panelA, panelB, opener, bottom, badge, backTop, doc, win, viewport };
}

describe('phase4 shell navigation', () => {
	it('faDigits + keyboardOpen', () => {
		expect(faDigits(123)).toBe('۱۲۳');
		expect(keyboardOpen(700, 400)).toBe(true);
		expect(keyboardOpen(700, 690)).toBe(false);
	});

	it('accordion keeps one group open with aria sync', () => {
		const f = fixture();
		initNavigation({ document: f.doc, window: f.win });
		f.btnA.dispatch('click');
		expect(f.btnA.getAttribute('aria-expanded')).toBe('true');
		expect(f.panelA.hidden).toBe(false);
		f.btnB.dispatch('click');
		expect(f.btnA.getAttribute('aria-expanded')).toBe('false');
		expect(f.panelA.hidden).toBe(true);
		expect(f.panelB.hidden).toBe(false);
		f.btnB.dispatch('click');
		expect(f.panelB.hidden).toBe(true);
	});

	it('opener aria sync, keyboard hides bottom nav, live badge, back-top', () => {
		const f = fixture();
		initNavigation({ document: f.doc, window: f.win });
		f.drawer.open = true;
		f.drawer.close();
		expect(f.opener.getAttribute('aria-expanded')).toBe('false');
		f.viewport.height = 380;
		f.viewport.dispatch('resize');
		expect(f.bottom.classes.has('is-keyboard-hidden')).toBe(true);
		f.doc.dispatch('jaam:badge', { detail: { key: 'cart', count: 3 } });
		expect(f.badge.textContent).toBe('۳');
		expect(f.badge.hidden).toBe(false);
		f.doc.dispatch('jaam:badge', { detail: { key: 'cart', count: 0 } });
		expect(f.badge.hidden).toBe(true);
		f.backTop.dispatch('click');
		expect(f.win.scrollTo).toHaveBeenCalledWith({ top: 0, behavior: 'auto' });
	});
});
