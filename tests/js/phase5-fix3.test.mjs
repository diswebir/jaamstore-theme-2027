// Phase 5 fix round 3 JS (audit r3 UX): restoreFocus must
// skip [hidden]-ancestor targets and fall through to the
// result count. (applyState cart-badge removal minor was
// tried and reverted: +77B minified gzip breaks the
// single-route JS budget headroom of 12B; phase-6 item.)
import { describe, expect, it, vi } from 'vitest';
import { captureFocus, restoreFocus } from '../../wp-content/themes/jaamstore/assets/js/archive-render.js';

const flush = () => new Promise((r) => setTimeout(r, 0));
const camel = (s) => s.replace(/-([a-z])/g, (_, c) => c.toUpperCase());
const kebab = (s) => s.replace(/[A-Z]/g, (c) => `-${c.toLowerCase()}`);

class El {
	constructor(tag = 'div') {
		this.tagName = tag.toUpperCase();
		this.children = []; this.parentNode = null;
		this._attrs = {}; this._listeners = {}; this._classes = new Set();
		this._text = ''; this.hidden = false; this.disabled = false;
		this.checked = false; this.value = ''; this.name = ''; this.type = '';
		this.href = ''; this.src = ''; this.alt = ''; this.open = false;
		const self = this;
		this.dataset = new Proxy({}, {
			get: (_, k) => self._attrs[`data-${kebab(String(k))}`],
			set: (_, k, v) => { self._attrs[`data-${kebab(String(k))}`] = String(v); return true; },
			has: (_, k) => `data-${kebab(String(k))}` in self._attrs,
			deleteProperty: (_, k) => { delete self._attrs[`data-${kebab(String(k))}`]; return true; },
		});
		this.classList = {
			add: (...n) => n.forEach((x) => this._classes.add(x)),
			remove: (...n) => n.forEach((x) => this._classes.delete(x)),
			contains: (n) => this._classes.has(n),
			toggle: (n, f) => {
				const on = f === undefined ? !this._classes.has(n) : !!f;
				if (on) this._classes.add(n); else this._classes.delete(n);
				return on;
			},
		};
	}
	set className(v) { this._classes = new Set(String(v).split(/\s+/).filter(Boolean)); }
	get className() { return [...this._classes].join(' '); }
	set textContent(v) { this._text = String(v); if (v === '') this.children = []; }
	get textContent() { return this._text + this.children.map((c) => c.textContent).join(''); }
	set innerHTML(v) { this._html = String(v); this.children = []; }
	get innerHTML() { return this._html || ''; }
	append(...kids) { kids.forEach((k) => { k.parentNode = this; this.children.push(k); }); return this; }
	replaceChildren(...kids) { this.children = []; this.append(...kids); }
	setAttribute(k, v) { this._attrs[k] = String(v); }
	getAttribute(k) { return k in this._attrs ? this._attrs[k] : null; }
	hasAttribute(k) { return k in this._attrs; }
	removeAttribute(k) { delete this._attrs[k]; }
	toggleAttribute(k, force) {
		const on = force === undefined ? !(k in this._attrs) : !!force;
		if (on) this._attrs[k] = ''; else delete this._attrs[k];
		return on;
	}
	addEventListener(t, fn) { (this._listeners[t] ??= []).push(fn); }
	removeEventListener(t, fn) { this._listeners[t] = (this._listeners[t] || []).filter((f) => f !== fn); }
	dispatch(t, ev = {}) {
		const e = { target: this, preventDefault: vi.fn(), ...ev };
		for (let n = this; n; n = n.parentNode) {
			(n._listeners[t] || []).slice().forEach((fn) => fn(e));
		}
		return e;
	}
	focus() { this._focused = true; if (this.ownerDocument) this.ownerDocument.activeElement = this; }
	contains(el) { for (let n = el; n; n = n.parentNode) if (n === this) return true; return false; }
	get childNodes() { return this.children; }
	get firstElementChild() { return this.children[0] || null; }
	cloneNode(deep) { const c = new El(this.tagName); c._attrs = {...this._attrs}; c._classes = new Set(this._classes); c._text = this._text; c.ownerDocument = this.ownerDocument; c.href = this.href; if (deep) c.append(...this.children.map((k) => k.cloneNode(true))); return c; }
	remove() { if (this.parentNode) this.parentNode.children = this.parentNode.children.filter((c) => c !== this); }
	get attributes() { return Object.entries(this._attrs).map(([name, value]) => ({ name, value })); }
	scrollIntoView() { this._scrolled = true; }
	showModal() { this.open = true; }
	close() { this.open = false; this.dispatch('close'); }
	matches(sel) {
		return sel.split(',').some((raw) => {
			let s = raw.trim();
			if (s.includes(':checked')) {
				if (!this.checked) return false;
				s = s.replace(':checked', '');
			}
			const tag = s.match(/^[a-zA-Z][\w-]*/);
			if (tag && this.tagName !== tag[0].toUpperCase()) return false;
			for (const m of s.matchAll(/\.([\w-]+)/g)) {
				if (!this._classes.has(m[1])) return false;
			}
			for (const m of s.matchAll(/\[([\w-]+)(?:="([^"]*)")?\]/g)) {
				let actual = this.getAttribute(m[1]);
				if (actual === null && m[1] === 'name') actual = this.name || null;
				if (actual === null && m[1] === 'type') actual = this.type || null;
				if (actual === null) return false;
				if (m[2] !== undefined && actual !== m[2]) return false;
			}
			return true;
		});
	}
	closest(sel) {
		for (let n = this; n; n = n.parentNode) if (n.matches(sel)) return n;
		return null;
	}
	querySelectorAll(sel) {
		const parts = sel.trim().split(/\s+/);
		let level = [this];
		for (const part of parts) {
			const out = [];
			const walk = (el) => el.children.forEach((c) => {
				if (c.matches(part)) out.push(c);
				walk(c);
			});
			level.forEach(walk);
			level = out;
		}
		return level;
	}
	querySelector(sel) { return this.querySelectorAll(sel)[0] || null; }
}

function makeDoc() {
	const doc = {
		body: new El('body'), activeElement: null, hidden: false,
		createElement: (tag) => {
			const el = new El(tag);
			el.ownerDocument = doc;
			return el;
		},
		addEventListener: vi.fn(),
		querySelector: () => null,
	};
	return doc;
}
function el(tag, attrs = {}, kids = []) {
	const e = new El(tag);
	for (const [k, v] of Object.entries(attrs)) {
		if (k === 'class') e.className = v;
		else if (k === 'text') e.textContent = v;
		else if (['name', 'type', 'value', 'href', 'src', 'alt', 'checked', 'hidden'].includes(k)) e[k] = v;
		else e.setAttribute(k, v);
	}
	e.append(...kids);
	return e;
}


describe('restoreFocus hidden edges (fix3)', () => {
	function fixture() {
		const doc = makeDoc();
		const total = el('p', { 'data-archive-total': '', text: '۳ محصول' });
		const chips = el('div', { 'data-archive-chips': '' });
		const pages = el('nav', { 'data-archive-pages': '' });
		const labelA = el('label', {}, [
			el('input', { type: 'checkbox', name: 'brand[]', value: 'apple' })]);
		const labelB = el('label', {}, [
			el('input', { type: 'checkbox', name: 'brand[]', value: 'samsung' })]);
		const search = el('input', { type: 'search', 'data-group-search': '' });
		const more = el('button', { 'data-show-more': '', text: 'بیشتر' });
		const box = el('fieldset', { 'data-facet-group': 'brand' },
			[search, labelA, labelB, more]);
		const form = el('form', { 'data-filter-form': 'desktop' }, [box]);
		const root = el('div', {}, [total, chips, pages, form]);
		const walk = (e) => { e.ownerDocument = doc; e.children.forEach(walk); };
		walk(root);
		const restore = (desc) => restoreFocus(desc,
			{ forms: [form], chipsEl: chips, pagesEl: pages, totalEl: total });
		return { doc, total, box, form, labelA, labelB, search, more, restore,
			boxes: box.querySelectorAll('input[type="checkbox"]') };
	}
	it('exact checkbox in hidden label falls to visible survivor', () => {
		const f = fixture();
		f.boxes[0].focus();
		const desc = captureFocus({ doc: f.doc, root: f.box, forms: [f.form] });
		f.labelA.hidden = true;
		f.restore(desc);
		expect(f.doc.activeElement).toBe(f.boxes[1]);
	});
	it('all checkboxes hidden falls to visible group search', () => {
		const f = fixture();
		f.boxes[0].focus();
		const desc = captureFocus({ doc: f.doc, root: f.box, forms: [f.form] });
		f.labelA.hidden = true;
		f.labelB.hidden = true;
		f.restore(desc);
		expect(f.doc.activeElement).toBe(f.search);
	});
	it('empty hidden group falls through to result count', () => {
		const f = fixture();
		f.boxes[1].focus();
		const desc = captureFocus({ doc: f.doc, root: f.box, forms: [f.form] });
		f.box.hidden = true;
		f.restore(desc);
		expect(f.doc.activeElement).toBe(f.total);
		expect(f.total.getAttribute('tabindex')).toBe('-1');
	});
	it('hidden group search falls through to result count', () => {
		const f = fixture();
		f.search.focus();
		const desc = captureFocus({ doc: f.doc, root: f.box, forms: [f.form] });
		f.search.hidden = true;
		f.restore(desc);
		expect(f.doc.activeElement).toBe(f.total);
	});
	it('show-more in hidden group falls through to count', () => {
		const f = fixture();
		f.more.focus();
		const desc = captureFocus({ doc: f.doc, root: f.box, forms: [f.form] });
		f.box.hidden = true;
		f.restore(desc);
		expect(f.doc.activeElement).toBe(f.total);
	});
});

