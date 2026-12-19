/**
 * Shop archive filters (phase 5 doc 03, JS-P5-T17/T18).
 *
 * AJAX over the governing phase-3 endpoint ONLY:
 * GET {restUrl}?context=catalog (never the header-search mode,
 * never `limit`, no HTML-fragment endpoint). Page state truth is
 * the URL: s -> q, /page/{n}/ -> page, category from the archive
 * path; every other filter param maps 1:1. The same URL without
 * JS server-renders the same result. pushState happens only
 * after a successful response; on error/offline the previous
 * grid, chips and URL stay untouched and a toast offers retry.
 * Rapid changes: AbortController + sequence, last response wins.
 * Server data is rendered with textContent/createElement only.
 */

const ORDERBY = ['popularity', 'date', 'price', 'price-desc'];
const LIST_KEYS = ['brand', 'attr_storage', 'attr_ram', 'attr_color'];
const GROUP_PARAM = {
	brand: 'brand', storage: 'attr_storage', ram: 'attr_ram',
	color: 'attr_color',
};
const MAX_VISIBLE_OPTIONS = 12;
const MAX_VISIBLE_CHIPS = 8;

export function faNumber(value) {
	return new Intl.NumberFormat('fa-IR').format(Number(value) || 0);
}

/** Persian/Arabic digits + separators -> integer Toman or null. */
export function parsePriceInput(raw) {
	const text = String(raw ?? '')
		.replace(/[۰-۹]/g, (d) => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)))
		.replace(/[٠-٩]/g, (d) => String('٠١٢٣٤٥٦٧٨٩'.indexOf(d)))
		.replace(/[٬,\s]/g, '');
	if (!/^\d+$/.test(text)) return null;
	const value = Number(text);
	return Number.isSafeInteger(value) && value >= 0 ? value : null;
}

export function formatPriceInput(value) {
	if (value === null || value === undefined || value === '') return '';
	return faNumber(value);
}

function sortedUnique(values, numeric = false) {
	const out = [...new Set((values || []).map(String).filter(Boolean))];
	out.sort(numeric
		? (a, b) => Number(a) - Number(b)
		: (a, b) => (a < b ? -1 : a > b ? 1 : 0));
	return out;
}

export function emptyState() {
	return {
		s: '', brand: [], attr_storage: [], attr_ram: [],
		attr_color: [], attrs: {}, min_price: null, max_price: null,
		in_stock: false, inquiry: false, orderby: 'popularity',
		per_page: 24, view: 'grid', page: 1,
	};
}

/** Mirror of the server lenient normalize (doc 03 §2.3). */
export function normalizeState(input = {}, extraSlugs = []) {
	const state = { ...emptyState(), ...input };
	state.s = String(state.s || '').trim();
	if ([...state.s.replace(/\s+/g, '')].length < 2) state.s = '';
	for (const key of LIST_KEYS) {
		state[key] = sortedUnique(state[key],
			key === 'attr_storage' || key === 'attr_ram');
	}
	const attrs = {};
	for (const slug of [...extraSlugs].sort()) {
		const values = sortedUnique((state.attrs || {})[slug]);
		if (values.length) attrs[slug] = values;
	}
	state.attrs = attrs;
	state.min_price = parsePriceInput(state.min_price);
	state.max_price = parsePriceInput(state.max_price);
	if (state.min_price !== null && state.max_price !== null
		&& state.min_price > state.max_price) {
		state.min_price = null;
		state.max_price = null;
	}
	state.in_stock = state.in_stock === true || state.in_stock === '1';
	state.inquiry = state.inquiry === true || state.inquiry === '1';
	if (state.inquiry) {
		state.min_price = null;
		state.max_price = null;
	}
	if (!ORDERBY.includes(state.orderby)) state.orderby = 'popularity';
	state.per_page = Number(state.per_page) === 60 ? 60 : 24;
	state.view = state.view === 'list' ? 'list' : 'grid';
	state.page = Math.max(1, Math.min(1000, Number(state.page) || 1));
	return state;
}

/** Canonical page URL: fixed key order, defaults omitted. */
export function buildPageUrl(basePath, rawState, extraSlugs = []) {
	const state = normalizeState(rawState, extraSlugs);
	const base = `/${String(basePath || '/shop/').replace(/^\/+|\/+$/g, '')}/`;
	const path = state.page > 1 ? `${base}page/${state.page}/` : base;
	const pairs = [];
	const add = (key, value) => pairs.push(
		`${key}=${encodeURIComponent(value).replace(/%2C/g, ',')}`);
	if (state.s) add('s', state.s);
	if (state.brand.length) add('brand', state.brand.join(','));
	if (state.attr_storage.length) add('attr_storage', state.attr_storage.join(','));
	if (state.attr_ram.length) add('attr_ram', state.attr_ram.join(','));
	if (state.attr_color.length) add('attr_color', state.attr_color.join(','));
	for (const slug of Object.keys(state.attrs).sort()) {
		add(`attr_${slug}`, state.attrs[slug].join(','));
	}
	if (state.min_price !== null) add('min_price', state.min_price);
	if (state.max_price !== null) add('max_price', state.max_price);
	if (state.in_stock) add('in_stock', '1');
	if (state.inquiry) add('inquiry', '1');
	if (state.orderby !== 'popularity') add('orderby', state.orderby);
	if (state.per_page !== 24) add('per_page', state.per_page);
	if (state.view !== 'grid') add('view', state.view);
	return pairs.length ? `${path}?${pairs.join('&')}` : path;
}

/** State from a page URL (popstate / first load). */
export function stateFromUrl(url, extraSlugs = []) {
	const parsed = new URL(url, 'https://jaamstore.invalid');
	const pageMatch = parsed.pathname.match(/\/page\/(\d+)\/?$/);
	const get = (key) => parsed.searchParams.get(key) || '';
	const list = (key) => get(key) ? get(key).split(',') : [];
	const attrs = {};
	for (const slug of extraSlugs) attrs[slug] = list(`attr_${slug}`);
	return normalizeState({
		s: get('s'), brand: list('brand'),
		attr_storage: list('attr_storage'), attr_ram: list('attr_ram'),
		attr_color: list('attr_color'), attrs,
		min_price: get('min_price'), max_price: get('max_price'),
		in_stock: get('in_stock'), inquiry: get('inquiry'),
		orderby: get('orderby') || 'popularity',
		per_page: get('per_page') || 24, view: get('view') || 'grid',
		page: pageMatch ? Number(pageMatch[1]) : 1,
	}, extraSlugs);
}

/** REST catalog params for a state. Never `limit`, never `view`. */
export function restParams(state, categorySlug = '', extraSlugs = [], forced = {}) {
	const s = normalizeState(state, extraSlugs);
	const params = new URLSearchParams();
	params.set('context', 'catalog');
	if (s.s) params.set('q', s.s);
	if (categorySlug) params.set('category', categorySlug);
	if (s.brand.length) params.set('brand', s.brand.join(','));
	if (s.attr_storage.length) params.set('attr_storage', s.attr_storage.join(','));
	if (s.attr_ram.length) params.set('attr_ram', s.attr_ram.join(','));
	if (s.attr_color.length) params.set('attr_color', s.attr_color.join(','));
	for (const slug of Object.keys(s.attrs).sort()) {
		params.set(`attr_${slug}`, s.attrs[slug].join(','));
	}
	if (s.min_price !== null) params.set('min_price', String(s.min_price));
	if (s.max_price !== null) params.set('max_price', String(s.max_price));
	if (s.in_stock) params.set('in_stock', '1');
	if (s.inquiry) params.set('inquiry', '1');
	if (s.orderby !== 'popularity') params.set('orderby', s.orderby);
	// Forced taxonomy-archive filter (brand/attribute path):
	// exclusive in REST (fix round 2 — replaces any same-facet
	// request value, never merges), never in the page URL
	// (the path carries it).
	for (const [key, value] of Object.entries(forced || {})) {
		if (!value) continue;
		params.set(key, String(value));
	}
	params.set('page', String(s.page));
	params.set('per_page', String(s.per_page));
	return params;
}

/** Forced facet is exclusive (fix round 2): same-facet
 * tick/URL values are stripped from state (the path carries
 * the forced value; restParams applies it to REST only), so
 * they never survive into chips, forms or the page URL. */
export function applyForced(state, forced = {}) {
	const next = { ...state, attrs: { ...(state.attrs || {}) } };
	for (const [key, value] of Object.entries(forced || {})) {
		if (!value) continue;
		if (Array.isArray(next[key])) next[key] = [];
		else if (key.startsWith('attr_')) next.attrs[key.slice(5)] = [];
	}
	return next;
}

export function buildRestUrl(restUrl, state, categorySlug = '', extraSlugs = [], forced = {}) {
	const sep = restUrl.includes('?') ? '&' : '?';
	return `${restUrl}${sep}${restParams(state, categorySlug, extraSlugs, forced)}`;
}

/** Removing a chip = removing its param/value (phase-3 contract). */
export function removeChip(rawState, chip, extraSlugs = []) {
	const state = normalizeState(rawState, extraSlugs);
	const key = chip?.facet_key || '';
	const value = String(chip?.value ?? '');
	const drop = (list) => list.filter((v) => v !== value);
	if (key === 'q') state.s = '';
	else if (key === 'brand') state.brand = drop(state.brand);
	else if (key === 'storage') state.attr_storage = drop(state.attr_storage);
	else if (key === 'ram') state.attr_ram = drop(state.attr_ram);
	else if (key === 'color') state.attr_color = drop(state.attr_color);
	else if (key === 'price') { state.min_price = null; state.max_price = null; }
	else if (key === 'in_stock') state.in_stock = false;
	else if (key === 'inquiry') state.inquiry = false;
	else if (key.startsWith('attr:')) {
		const slug = key.slice(5);
		if (state.attrs[slug]) state.attrs[slug] = drop(state.attrs[slug]);
	}
	state.page = 1;
	return normalizeState(state, extraSlugs);
}

export function clearFilters(rawState, extraSlugs = []) {
	const state = normalizeState(rawState, extraSlugs);
	return normalizeState({
		...emptyState(), orderby: state.orderby,
		per_page: state.per_page, view: state.view,
	}, extraSlugs);
}

function safeUrl(url) {
	const raw = String(url || '').trim();
	if (/[\x00-\x20\x7f\\]/.test(raw)) return '';
	if (raw.startsWith('/') && !raw.startsWith('//')) return raw;
	if (/^https?:\/\//i.test(raw)) return raw;
	return '';
}

export function initArchiveFilters(root, deps = {}) {
	if (!root) return null;
	const doc = deps.document || root.ownerDocument;
	const win = deps.window || doc.defaultView;
	const fetchImpl = deps.fetch || ((...args) => win.fetch(...args));
	const toast = deps.toast || win.jaamUi?.toast || null;
	const restUrl = root.dataset.restUrl || '';
	const basePath = root.dataset.basePath || '/shop/';
	const categorySlug = root.dataset.category || '';
	const extraSlugs = (root.dataset.extraAttrs || '')
		.split(',').map((s) => s.trim()).filter(Boolean);
	let forced = {};
	try { forced = JSON.parse(root.dataset.forced || '{}'); } catch { forced = {}; }
	const cartUrl = safeUrl(root.dataset.cartUrl || '');
	// Show-more / group-search state survives re-renders (#4).
	const expandedGroups = new Set();
	const groupSearch = new Map();
	const cardTpl = root.querySelector('[data-jaam-card-template]');

	const grid = root.querySelector('[data-archive-grid]');
	const main = root.querySelector('[data-archive-main]');
	const totalEl = root.querySelector('[data-archive-total]');
	const chipsEl = root.querySelector('[data-archive-chips]');
	const pagesEl = root.querySelector('[data-archive-pages]');
	const emptyEl = root.querySelector('[data-archive-empty]');
	const statusEl = root.querySelector('[data-archive-status]');
	const sheet = root.querySelector('[data-filter-sheet]');
	const forms = [...root.querySelectorAll('[data-filter-form]')];

	let state = applyForced(
		stateFromUrl(win.location.href, extraSlugs), forced);
	let sequence = 0;
	let controller = null;
	let lastGoodUrl = win.location.pathname + win.location.search;

	const announce = (text) => {
		if (statusEl) statusEl.textContent = text;
	};

	function stateFromForm(form) {
		const next = { ...state, attrs: { ...state.attrs } };
		for (const key of LIST_KEYS) next[key] = [];
		for (const slug of extraSlugs) next.attrs[slug] = [];
		next.in_stock = false;
		next.inquiry = false;
		for (const input of form.querySelectorAll('input[type="checkbox"]:checked')) {
			const name = input.name.replace(/\[\]$/, '');
			if (LIST_KEYS.includes(name)) next[name].push(input.value);
			else if (name.startsWith('attr_')) {
				const slug = name.slice(5);
				if (extraSlugs.includes(slug)) next.attrs[slug].push(input.value);
			} else if (name === 'in_stock') next.in_stock = true;
			else if (name === 'inquiry') next.inquiry = true;
		}
		const min = form.querySelector('[name="min_price"]');
		const max = form.querySelector('[name="max_price"]');
		next.min_price = min ? parsePriceInput(min.value) : null;
		next.max_price = max ? parsePriceInput(max.value) : null;
		next.page = 1;
		return normalizeState(next, extraSlugs);
	}

	function syncForms() {
		for (const form of forms) {
			for (const input of form.querySelectorAll('input[type="checkbox"]')) {
				const name = input.name.replace(/\[\]$/, '');
				if (LIST_KEYS.includes(name)) {
					input.checked = state[name].includes(input.value);
				} else if (name.startsWith('attr_')) {
					const slug = name.slice(5);
					input.checked = (state.attrs[slug] || []).includes(input.value);
				} else if (name === 'in_stock') input.checked = state.in_stock;
				else if (name === 'inquiry') input.checked = state.inquiry;
			}
			const min = form.querySelector('[name="min_price"]');
			const max = form.querySelector('[name="max_price"]');
			if (min && doc.activeElement !== min) min.value = formatPriceInput(state.min_price);
			if (max && doc.activeElement !== max) max.value = formatPriceInput(state.max_price);
		}
		for (const btn of root.querySelectorAll('[data-orderby]')) {
			btn.setAttribute('aria-pressed',
				btn.dataset.orderby === state.orderby ? 'true' : 'false');
		}
		for (const btn of root.querySelectorAll('[data-view-value]')) {
			btn.setAttribute('aria-pressed',
				btn.dataset.viewValue === state.view ? 'true' : 'false');
		}
		for (const select of root.querySelectorAll('[data-per-page]')) {
			select.value = String(state.per_page);
		}
		for (const select of root.querySelectorAll('[data-mobile-sort]')) {
			select.value = state.orderby;
		}
		if (grid) grid.classList.toggle('as-list', state.view === 'list');
	}


	function renderFacets(facets) {
		forms.forEach((form, formIndex) => {
			for (const group of facets || []) {
				const param = GROUP_PARAM[group.key]
					|| (group.key?.startsWith('attr:')
						? `attr_${group.key.slice(5)}` : null);
				if (!param) continue;
				const box = form.querySelector(
					`[data-facet-group="${group.key}"]`);
				if (!box) continue;
				const options = group.options || [];
				box.hidden = options.length === 0;
				const list = box.querySelector('.filter-options');
				if (!list) continue;
				const groupId = `${formIndex}:${group.key}`;
				const expanded = expandedGroups.has(groupId);
				const needle = (groupSearch.get(groupId) || '').trim();
				list.replaceChildren();
				options.forEach((option, index) => {
					const label = doc.createElement('label');
					if (index >= MAX_VISIBLE_OPTIONS) {
						label.dataset.moreOption = '1';
						label.hidden = !expanded;
					}
					if (needle && !String(option.label).includes(needle)) {
						label.hidden = true;
					}
					const input = doc.createElement('input');
					input.type = 'checkbox';
					input.name = `${param}[]`;
					input.value = String(option.value);
					input.checked = Boolean(option.selected);
					const text = doc.createElement('span');
					text.textContent = `${option.label} (${faNumber(option.count)})`;
					label.append(input, text);
					list.append(label);
				});
				const more = box.querySelector('[data-show-more]');
				if (more) {
					more.hidden = options.length <= MAX_VISIBLE_OPTIONS || expanded;
				}
				const search = box.querySelector('[data-group-search]');
				if (search) {
					search.hidden = options.length <= MAX_VISIBLE_OPTIONS;
					if (doc.activeElement !== search && needle) {
						search.value = needle;
					}
				}
			}
		});
	}

	function renderChips(chips) {
		if (!chipsEl) return;
		chipsEl.replaceChildren();
		const list = (chips || []).filter((chip) => !Object.entries(forced)
			.some(([key, value]) => {
				const facet = key === 'brand' ? 'brand'
					: key.startsWith('attr_') ? key.slice(5) : key;
				return String(chip.value) === String(value)
					&& (chip.facet_key === facet
						|| chip.facet_key === `attr:${key.slice(5)}`);
			}));
		chipsEl.hidden = list.length === 0;
		const visible = list.length > MAX_VISIBLE_CHIPS
			? list.slice(0, MAX_VISIBLE_CHIPS - 1) : list;
		for (const chip of visible) {
			const button = doc.createElement('button');
			button.type = 'button';
			button.dataset.chipKey = chip.facet_key;
			button.dataset.chipValue = chip.value;
			button.setAttribute('aria-label', `حذف فیلتر ${chip.label}`);
			button.textContent = `${chip.label} ×`;
			chipsEl.append(button);
		}
		if (list.length > MAX_VISIBLE_CHIPS) {
			const more = doc.createElement('span');
			more.className = 'chips-more';
			more.textContent = `+${faNumber(list.length - visible.length)} فیلتر دیگر`;
			chipsEl.append(more);
		}
		if (list.length) {
			const clear = doc.createElement('a');
			clear.href = buildPageUrl(basePath,
				clearFilters(state, extraSlugs), extraSlugs);
			clear.dataset.clearAll = '1';
			clear.textContent = 'حذف همه';
			chipsEl.append(clear);
		}
	}

	function renderPages(meta) {
		if (!pagesEl) return;
		pagesEl.replaceChildren();
		const totalPages = Number(meta?.total_pages) || 0;
		pagesEl.hidden = totalPages <= 1;
		if (totalPages <= 1) return;
		const current = Number(meta.page) || 1;
		const wanted = [...new Set([1, 2, current - 1, current,
			current + 1, totalPages - 1, totalPages])]
			.filter((p) => p >= 1 && p <= totalPages)
			.sort((a, b) => a - b);
		let previous = 0;
		for (const page of wanted) {
			if (previous && page - previous > 1) {
				const gap = doc.createElement('span');
				gap.textContent = '…';
				pagesEl.append(gap);
			}
			const link = doc.createElement('a');
			link.href = buildPageUrl(basePath,
				{ ...state, page }, extraSlugs);
			link.dataset.page = String(page);
			link.textContent = faNumber(page);
			if (page === current) link.setAttribute('aria-current', 'page');
			pagesEl.append(link);
			previous = page;
		}
	}


	function render(data, mod) {
		const focusDesc = mod.captureFocus({ doc, root, forms });
		if (grid) {
			grid.replaceChildren(
				...(data.items || []).map((item, i) => mod.cardEl(item, i,
				{ doc, cardTpl, cartUrl, safeUrl, faNumber })));
		}
		if (emptyEl) emptyEl.hidden = (data.items || []).length > 0;
		if (grid) grid.hidden = (data.items || []).length === 0;
		if (totalEl) {
			totalEl.textContent = `${faNumber(data.meta?.total)} محصول`;
		}
		renderFacets(data.facets);
		renderChips(data.chips);
		renderPages(data.meta);
		syncForms();
		mod.restoreFocus(focusDesc, { forms, chipsEl, pagesEl, totalEl });
		// Fresh cards carry aria-pressed=false; product-card
		// re-applies the last Store state on this event
		// (fix round 2, phase-6 contract).
		root.dispatchEvent?.(new (win.CustomEvent || CustomEvent)(
			'jaam:archive-rendered', { bubbles: true }));
		announce(`${faNumber(data.meta?.total)} محصول یافت شد.`);
	}

	async function request(rawNext, { push = true, scroll = false } = {}) {
		const nextState = applyForced(rawNext, forced);
		const mySequence = ++sequence;
		const renderMod = import('./archive-render.js?ver=1.0.0+c5f3b1ae');
		controller?.abort();
		controller = typeof AbortController !== 'undefined'
			? new AbortController() : null;
		if (main) main.setAttribute('aria-busy', 'true');
		try {
			if (win.navigator && win.navigator.onLine === false) {
				throw new Error('offline');
			}
			const response = await fetchImpl(
				buildRestUrl(restUrl, nextState, categorySlug, extraSlugs, forced),
				{ headers: { Accept: 'application/json' },
					signal: controller?.signal });
			const body = await response.json().catch(() => null);
			if (mySequence !== sequence) return false;
			if (!response.ok || !body?.data) {
				const message = body?.error?.message_fa
					|| 'دریافت نتایج ممکن نشد؛ دوباره تلاش کنید.';
				throw Object.assign(new Error(message),
					{ status: response.status });
			}
			state = normalizeState(nextState, extraSlugs);
			const mod = await renderMod;
			if (mySequence !== sequence) return false;
			render(body.data, mod);
			const url = buildPageUrl(basePath, state, extraSlugs);
			if (push) win.history.pushState({ jaamArchive: true }, '', url);
			else win.history.replaceState({ jaamArchive: true }, '', url);
			lastGoodUrl = url;
			if (scroll && main) {
				main.scrollIntoView({ block: 'start' });
			}
			return true;
		} catch (error) {
			if (mySequence !== sequence || error?.name === 'AbortError') {
				return false;
			}
			// Previous grid/chips/URL stay; offer retry (doc 03 §2.5).
			win.history.replaceState({ jaamArchive: true }, '', lastGoodUrl);
			syncForms();
			const message = error?.message === 'offline'
				? 'اتصال اینترنت قطع است؛ نتایج قبلی حفظ شد.'
				: (error?.message || 'دریافت نتایج ممکن نشد؛ دوباره تلاش کنید.');
			announce(message);
			toast?.show(message, {
				type: 'error',
				action: {
					label: 'تلاش دوباره',
					onClick: () => request(nextState, { push, scroll }),
				},
			});
			return false;
		} finally {
			if (mySequence === sequence && main) {
				main.setAttribute('aria-busy', 'false');
			}
		}
	}

	// Desktop form: immediate apply on change (price via its button).
	for (const form of forms) {
		const isSheet = form.dataset.filterForm === 'sheet';
		form.addEventListener('change', (event) => {
			if (event.target.matches('[data-price-input]')) return;
			if (isSheet) { updatePreview(form); return; }
			request(stateFromForm(form));
		});
		form.addEventListener('submit', (event) => {
			event.preventDefault();
			if (isSheet) return;
			request(stateFromForm(form));
		});
		for (const input of form.querySelectorAll('[data-price-input]')) {
			input.addEventListener('input', () => {
				const value = parsePriceInput(input.value);
				input.value = value === null ? input.value.replace(/[^\d۰-۹٠-٩٬,]/g, '')
					: formatPriceInput(value);
			});
		}
		form.addEventListener('click', (event) => {
			const more = event.target.closest('[data-show-more]');
			if (more) {
				const box = more.closest('[data-facet-group]');
				expandedGroups.add(
					`${forms.indexOf(form)}:${box?.dataset.facetGroup}`);
				let first = null;
				for (const label of box.querySelectorAll('[data-more-option]')) {
					label.hidden = false;
					first ??= label.querySelector('input[type="checkbox"]');
				}
				more.hidden = true;
				first?.focus?.(); // button hides: focus must not die
			}
		});
		form.addEventListener('input', (event) => {
			if (!event.target.matches('[data-group-search]')) return;
			const box = event.target.closest('[data-facet-group]');
			const needle = event.target.value.trim();
			groupSearch.set(
				`${forms.indexOf(form)}:${box?.dataset.facetGroup}`,
				event.target.value);
			for (const label of box.querySelectorAll('.filter-options label')) {
				label.hidden = needle !== ''
					&& !label.textContent.includes(needle);
			}
		});
	}

	// Mobile sheet: draft state, preview count, single apply.
	let previewSequence = 0;
	async function updatePreview(form) {
		const countEl = sheet?.querySelector('[data-apply-count]');
		if (!countEl) return;
		const mySequence = ++previewSequence;
		try {
			const draft = stateFromForm(form);
			const response = await fetchImpl(
				buildRestUrl(restUrl, draft, categorySlug, extraSlugs, forced),
				{ headers: { Accept: 'application/json' } });
			const body = await response.json().catch(() => null);
			if (mySequence !== previewSequence) return;
			countEl.textContent = response.ok && body?.data
				? ` (${faNumber(body.data.meta?.total)} محصول)` : '';
		} catch {
			if (mySequence === previewSequence) countEl.textContent = '';
		}
	}

	const openButton = root.querySelector('[data-open-filters]');
	let lastOpener = null;
	openButton?.addEventListener('click', () => {
		if (!sheet) return;
		lastOpener = openButton;
		syncForms();
		if (typeof sheet.showModal === 'function') sheet.showModal();
		else sheet.hidden = false;
		const sheetForm = sheet.querySelector('[data-filter-form="sheet"]');
		if (sheetForm) updatePreview(sheetForm);
	});
	sheet?.querySelector('[data-close-sheet]')?.addEventListener('click',
		() => sheet.close?.());
	sheet?.addEventListener('close', () => lastOpener?.focus?.());
	sheet?.querySelector('[data-apply-filters]')?.addEventListener('click',
		async () => {
			const form = sheet.querySelector('[data-filter-form="sheet"]');
			if (!form) return;
			const ok = await request(stateFromForm(form));
			if (ok) sheet.close?.();
		});

	root.addEventListener('click', (event) => {
		const sortBtn = event.target.closest('[data-orderby]');
		if (sortBtn) {
			event.preventDefault();
			request({ ...state, orderby: sortBtn.dataset.orderby, page: 1 });
			return;
		}
		const viewBtn = event.target.closest('[data-view-value]');
		if (viewBtn) {
			event.preventDefault();
			// View is presentation: URL only, no refetch needed.
			state = normalizeState(
				{ ...state, view: viewBtn.dataset.viewValue }, extraSlugs);
			syncForms();
			const url = buildPageUrl(basePath, state, extraSlugs);
			win.history.pushState({ jaamArchive: true }, '', url);
			lastGoodUrl = url;
			return;
		}
		const chipBtn = event.target.closest('[data-chip-key]');
		if (chipBtn) {
			event.preventDefault();
			request(removeChip(state, {
				facet_key: chipBtn.dataset.chipKey,
				value: chipBtn.dataset.chipValue,
			}, extraSlugs));
			return;
		}
		if (event.target.closest('[data-clear-all]')) {
			event.preventDefault();
			request(clearFilters(state, extraSlugs));
			return;
		}
		const pageLink = event.target.closest('[data-page]');
		if (pageLink) {
			event.preventDefault();
			request({ ...state, page: Number(pageLink.dataset.page) },
				{ scroll: true });
		}
	});
	root.addEventListener('change', (event) => {
		if (event.target.matches('[data-per-page]')) {
			request({ ...state,
				per_page: Number(event.target.value), page: 1 });
		}
		if (event.target.matches('[data-mobile-sort]')) {
			request({ ...state, orderby: event.target.value, page: 1 });
		}
	});

	win.addEventListener('popstate', () => {
		const next = stateFromUrl(win.location.href, extraSlugs);
		lastGoodUrl = win.location.pathname + win.location.search;
		request(next, { push: false });
	});

	syncForms();
	return { request, getState: () => state };
}

// Auto-init on the archive root (module enqueued by the template).
if (typeof document !== 'undefined') {
	const root = document.querySelector('[data-jaam-archive]');
	if (root) initArchiveFilters(root);
}
