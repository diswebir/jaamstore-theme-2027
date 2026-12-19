/**
 * Archive AJAX render helpers (phase5 fix1 #2/#4), loaded by
 * dynamic import() only on the first filter request so the
 * initial archive route stays inside the §7 JS budget; the
 * server-rendered first page needs none of this.
 */

// Card B parity (#2): clone the server card skeleton
// (<template data-jaam-card-template>) and fill it; without
// a template, a minimal honest card. State machine matches
// product-card.php; inquiry never shows a number.
const GROUP_PARAM = {
	brand: 'brand', storage: 'attr_storage', ram: 'attr_ram',
	color: 'attr_color',
};
const MAX_VISIBLE_OPTIONS = 12;
const MAX_VISIBLE_CHIPS = 8;

export function renderFacets(facets, { doc, forms, expandedGroups, groupSearch, faNumber }) {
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

export function renderChips(chips, { doc, chipsEl, forced, state, extraSlugs, basePath, buildPageUrl, clearFilters, faNumber }) {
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

export function renderPages(meta, { doc, pagesEl, state, extraSlugs, basePath, buildPageUrl, faNumber }) {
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



export function cardEl(item, index, { doc, cardTpl, cartUrl, safeUrl, faNumber }) {
	const title = String(item.title || '');
	const url = safeUrl(item.url);
	const price = item.price || {};
	const amount = Number.isInteger(price.price_toman)
		&& price.price_toman > 0 ? price.price_toman : null;
	let regular = Number.isInteger(price.regular_price_toman)
		? price.regular_price_toman : null;
	const type = ['variable', 'grouped', 'external'].includes(item.type)
		? item.type : 'simple';
	const state = price.is_inquiry || amount === null ? 'inquiry'
		: item.in_stock === false || item.purchasable === false
			? 'unavailable'
			: type === 'variable' ? 'variable'
				: type !== 'simple' ? 'detail'
					: price.on_sale && regular > amount ? 'sale' : 'priced';
	if (state !== 'sale') regular = null;
	const tpl = cardTpl?.content?.firstElementChild
		|| cardTpl?.firstElementChild;
	if (!tpl?.cloneNode) {
		const a = doc.createElement('article');
		a.className = 'product-card';
		a.setAttribute('data-jaam-product-card', '');
		a.dataset.productId = String(item.id ?? '');
		a.dataset.cardState = state;
		a.textContent = `${title} ${state === 'inquiry'
			? 'استعلام قیمت' : state === 'unavailable' ? 'ناموجود'
				: `${faNumber(amount)} تومان`}`;
		return a;
	}
	const el = tpl.cloneNode(true);
	const q = (sel) => el.querySelector(sel);
	const drop = (sel) => q(sel)?.remove?.();
	el.dataset.productId = String(item.id ?? '');
	el.dataset.cardState = state;
	if (cartUrl) el.dataset.cartUrl = cartUrl;
	const link = q('.product-image');
	if (url) link.href = url;
	const src = safeUrl(item.image?.src);
	if (src) {
		drop('.card-placeholder');
		const img = q('img');
		img.src = src;
		const srcset = String(item.image?.srcset || '').split(',')
			.map((part) => {
				const bits = part.trim().split(/\s+/);
				const u = safeUrl(bits[0]);
				return u ? u + (/^\d+(?:\.\d+)?[wx]$/.test(bits[1] || '')
					? ` ${bits[1]}` : '') : '';
			}).filter(Boolean).join(', ');
		if (srcset) {
			img.srcset = srcset;
			img.sizes = '(max-width: 650px) 45vw, 300px';
		}
		img.alt = item.image?.alt || title;
		img.loading = index < 4 ? 'eager' : 'lazy';
		if (index === 0) img.setAttribute('fetchpriority', 'high');
	} else drop('img');
	const discount = state === 'sale'
		? Math.floor(((regular - amount) * 100) / regular) : 0;
	const badge = discount >= 1 ? `٪${faNumber(discount)} تخفیف`
		: state !== 'inquiry' && state !== 'unavailable'
			&& (item.badges || []).some((b) => b?.key === 'new')
			? 'جدید' : '';
	if (badge) {
		const b = q('.card-badge');
		b.textContent = badge;
		if (discount >= 1) b.className += ' card-badge--sale';
	} else drop('.card-badge');
	const colors = (item.colors || []).filter((c) =>
		/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/.test(c?.hex || ''));
	if (colors.length) {
		const sw = q('.swatches');
		sw.setAttribute('aria-label', `رنگ‌ها: ${colors
			.map((c) => c.label).filter(Boolean).join('، ')}`);
		for (const c of colors.slice(0, 4)) {
			const dot = doc.createElement('span');
			dot.setAttribute('style', `background:${c.hex}`);
			dot.setAttribute('aria-hidden', 'true');
			if (c.label) dot.title = c.label;
			sw.append(dot);
		}
		if (colors.length > 4) {
			const more = doc.createElement('small');
			more.setAttribute('aria-hidden', 'true');
			more.textContent = `+${faNumber(colors.length - 4)}`;
			sw.append(more);
		}
	} else drop('.swatches');
	for (const [action, label] of [
		['favorite', `افزودن «${title}» به علاقه‌مندی‌ها`],
		['compare', `افزودن «${title}» به مقایسه`],
	]) {
		q(`[data-jaam-card-action="${action}"]`)
			?.setAttribute('aria-label', label);
	}
	const titleLink = q('h3 a');
	titleLink.textContent = title;
	titleLink.setAttribute('aria-label', title);
	if (url) titleLink.href = url;
	if (item.brand?.label) q('.card-subtitle').textContent = item.brand.label;
	else drop('.card-subtitle');
	const avg = Number(item.rating?.avg);
	const count = Number(item.rating?.count) || 0;
	if (count > 0 && avg > 0 && avg <= 5) {
		const r = q('.card-rating');
		r.setAttribute('aria-label',
			`امتیاز ${faNumber(Math.round(avg))} از ۵، ${faNumber(count)} دیدگاه`);
		q('[data-rating-value]').textContent = faNumber(avg.toFixed(1));
		r.querySelector('small').textContent
			= `(${faNumber(count)} دیدگاه)`;
	} else drop('.card-rating');
	if (state === 'inquiry' || state === 'unavailable') {
		drop('.card-price');
		const label = q('[data-state-label]');
		label.className = state === 'inquiry'
			? 'money money--inquiry' : 'inquiry card-state-label';
		label.textContent = state === 'inquiry'
			? 'استعلام قیمت' : 'ناموجود';
	} else {
		drop('[data-state-label]');
		if (state !== 'variable') drop('.card-price-from');
		q('.card-price .money b').textContent = faNumber(amount);
		if (state === 'sale') {
			q('.card-regular b').textContent = faNumber(regular);
		} else drop('.card-regular');
	}
	if (state === 'priced' || state === 'sale') {
		drop('.card-choose'); drop('[data-detail-link]');
		q('[data-jaam-card-action="cart"]')?.setAttribute(
			'aria-label', `افزودن «${title}» به سبد خرید`);
	} else if (state === 'variable') {
		drop('[data-jaam-card-action="cart"]');
		drop('[data-detail-link]');
		const a = q('.card-choose');
		if (url) a.href = url;
		a.setAttribute('aria-label', `انتخاب گزینه‌های «${title}»`);
	} else {
		drop('[data-jaam-card-action="cart"]'); drop('.card-choose');
		const a = q('[data-detail-link]');
		if (url) a.href = url;
		a.setAttribute('aria-label', `مشاهده «${title}»`);
	}
	return el;
}

// Focus descriptor [kind,form,group,a,b] survives the
// replaceChildren re-render (#4).
export function captureFocus({ doc, root, forms }) {
	const el = doc.activeElement;
	if (!el || el === doc.body || !root.contains?.(el)) return null;
	const box = el.closest?.('[data-facet-group]');
	const at = [forms.indexOf(el.closest?.('[data-filter-form]')),
		box?.dataset.facetGroup];
	if (el.matches?.('input[type="checkbox"]')) {
		return ['f', ...at, el.name, el.value];
	}
	if (el.dataset?.chipKey) {
		return ['c', el.dataset.chipKey, el.dataset.chipValue];
	}
	if (el.dataset?.clearAll) return ['x'];
	if (el.dataset?.page) return ['p', el.dataset.page];
	if (el.matches?.('[data-group-search]')) {
		return ['s', ...at, el.selectionStart, el.selectionEnd];
	}
	if (el.matches?.('[data-show-more]')) return ['m', ...at];
	return null;
}
export function restoreFocus(d, { forms, chipsEl, pagesEl, totalEl }) {
	if (!d) return;
	// Fix3: a target inside a [hidden] ancestor (collapsed
	// label, emptied group, hidden group search) cannot
	// take focus; skip it and keep falling through the
	// chain to the result count.
	const vis = (el) => {
		for (let n = el; n; n = n.parentNode) {
			if (n.hidden || n.hasAttribute?.('hidden')) return false;
		}
		return !!el;
	};
	const pick = (list) => list.find(vis) || totalEl;
	let t = null;
	if ('fsm'.includes(d[0])) {
		const box = (forms[d[1]] || forms[0])?.querySelector(
			`[data-facet-group="${d[2]}"]`);
		const boxes = [...(box?.querySelectorAll(
			'input[type="checkbox"]') || [])];
		const search = box?.querySelector('[data-group-search]');
		t = d[0] === 'f'
			? pick([boxes.find((i) => i.name === d[3]
				&& i.value === d[4]), ...boxes, search])
			: d[0] === 's' ? pick([search])
				: pick([box?.querySelector('[data-show-more]'),
					...boxes, search]);
	} else if (d[0] === 'x') {
		// Clear-all removes itself: land on the result count.
		t = pick([chipsEl?.querySelector('[data-clear-all]')]);
	} else if (d[0] === 'c') {
		const chips = [...(chipsEl?.querySelectorAll(
			'[data-chip-key]') || [])];
		t = pick([chips.find((b) => b.dataset.chipKey === d[1]
			&& b.dataset.chipValue === d[2]), ...chips,
			chipsEl?.querySelector('[data-clear-all]')]);
	} else {
		t = pick([pagesEl?.querySelector(`[data-page="${d[1]}"]`),
			pagesEl?.querySelector('[aria-current="page"]')]);
	}
	if (!t?.focus) return;
	if (t === totalEl) t.setAttribute('tabindex', '-1');
	t.focus();
	if (d[0] === 's' && Number.isInteger(d[3])) {
		try { t.setSelectionRange?.(d[3], d[4]); } catch { /* noop */ }
	}
}

