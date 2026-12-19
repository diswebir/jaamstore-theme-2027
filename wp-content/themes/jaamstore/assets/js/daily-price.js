/**
 * Daily-price table interaction (JS-P5-T27, plan 05/04 §3).
 * Search/brand-filter/sort run client-side over the JSON island
 * rendered with the page; no URL parameters are ever created, so
 * the canonical stays /daily-price/ and index,follow. DOM holds
 * only visible rows (cap from the server, max 100); "show more"
 * reveals the next page of the same filtered set. All cell text
 * is set with textContent — product titles are never HTML here.
 */
import { formatToman } from './variation-picker.js?ver=1.0.0+8c5a9042';

export const SORTS = ['default', 'price-asc', 'price-desc', 'name'];

export function normalizeFa(text) {
	return String(text ?? '')
		.replace(/[۰-۹]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d))
		.replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d))
		.replace(/ي/g, 'ی').replace(/ك/g, 'ک')
		.replace(/‌/g, ' ')
		.toLowerCase().trim();
}

function sortPrice(row) {
	return row.price_toman ?? row.price_min ?? null;
}

/** Pure filter+sort; inquiry/priceless rows sort last by price. */
export function filterRows(rows, { q = '', brand = '', sort = 'default' } = {}) {
	const needle = normalizeFa(q);
	let out = (rows || []).filter((row) => {
		if (brand && row.brand !== brand) return false;
		if (!needle) return true;
		const haystack = normalizeFa(
			`${row.title} ${row.brand} ${row.storage} ${row.ram}`);
		return needle.split(/\s+/).every((word) => haystack.includes(word));
	});
	out = [...out];
	if (sort === 'name') {
		out.sort((a, b) => String(a.title).localeCompare(String(b.title), 'fa'));
	} else if (sort === 'price-asc' || sort === 'price-desc') {
		const dir = sort === 'price-asc' ? 1 : -1;
		out.sort((a, b) => {
			const pa = sortPrice(a);
			const pb = sortPrice(b);
			if (pa === null && pb === null) return 0;
			if (pa === null) return 1;
			if (pb === null) return -1;
			return (pa - pb) * dir;
		});
	}
	return out;
}

/** Same URL policy as archive-filters safeUrl (fix1 #13). */
export function safeUrl(url) {
	const raw = String(url || '').trim();
	if (/[\x00-\x20\x7f\\]/.test(raw)) return '';
	if (raw.startsWith('/') && !raw.startsWith('//')) return raw;
	if (/^https?:\/\//i.test(raw)) return raw;
	return '';
}

export function priceLabel(row) {
	if (row.price_state === 'inquiry' || row.is_inquiry) return 'استعلام قیمت';
	if (row.price_state === 'range') {
		return `${formatToman(row.price_min)} تا ${formatToman(row.price_max)}`;
	}
	if (row.price_state === 'default_variation') {
		return `${formatToman(row.price_toman)} (واریانت پیش‌فرض)`;
	}
	return formatToman(row.price_toman);
}

export function initDailyPrice(root, options = {}) {
	if (!root) return null;
	const doc = root.ownerDocument || globalThis.document;
	const island = root.querySelector('[data-jaam-daily-data]');
	let data = { rows: [], per_page: 100 };
	try { data = JSON.parse(island?.textContent || '{}'); } catch { /* server rows stand */ }
	const tbody = root.querySelector('[data-jaam-daily-rows]');
	const search = root.querySelector('[data-jaam-daily-search]');
	const brandSelect = root.querySelector('[data-jaam-daily-brand]');
	const sortSelect = root.querySelector('[data-jaam-daily-sort]');
	const moreButton = root.querySelector('[data-jaam-daily-more]');
	const countEl = root.querySelector('[data-jaam-daily-count]');
	const emptyEl = root.querySelector('[data-jaam-daily-empty]');
	if (!tbody) return null;
	const perPage = Math.max(1, Math.min(100, Number(data.per_page) || 100));
	let visible = perPage;
	let current = data.rows || [];

	function cell(text, className) {
		const td = doc.createElement('td');
		if (className) td.className = className;
		td.textContent = text;
		return td;
	}

	function render() {
		tbody.textContent = '';
		for (const row of current.slice(0, visible)) {
			const tr = doc.createElement('tr');
			tr.dataset.productId = String(row.id);
			const nameTd = doc.createElement('td');
			nameTd.className = 'daily-price__name';
			const imageSrc = safeUrl(row.image?.src);
			if (imageSrc) {
				const img = doc.createElement('img');
				img.src = imageSrc;
				img.alt = row.image.alt || '';
				img.loading = 'lazy';
				img.width = 48;
				img.height = 48;
				nameTd.append(img);
			}
			const link = doc.createElement('a');
			link.href = safeUrl(row.url) || '#';
			link.textContent = row.title;
			nameTd.append(link);
			if (!row.in_stock && !row.is_inquiry) {
				const badge = doc.createElement('span');
				badge.className = 'daily-price__badge';
				badge.textContent = 'ناموجود';
				nameTd.append(badge);
			}
			tr.append(nameTd);
			tr.append(cell([row.storage, row.ram].filter(Boolean).join(' / ') || '—',
				'daily-price__spec'));
			tr.append(cell(priceLabel(row), 'daily-price__price'));
			const actionTd = doc.createElement('td');
			if (row.can_buy) {
				const buy = doc.createElement('button');
				buy.type = 'button';
				buy.className = 'daily-price__buy';
				buy.dataset.jaamDailyBuy = String(row.id);
				buy.textContent = 'افزودن به سبد';
				actionTd.append(buy);
			}
			const compare = doc.createElement('button');
			compare.type = 'button';
			compare.className = 'daily-price__compare';
			compare.dataset.jaamCompare = String(row.id);
			const active = (globalThis.window?.jaamStore
				?.state?.compare?.ids || []).includes(row.id);
			compare.setAttribute('aria-pressed', String(active));
			compare.textContent = active
				? 'حذف از مقایسه' : 'افزودن به مقایسه';
			actionTd.append(compare);
			tr.append(actionTd);
			tbody.append(tr);
		}
		if (countEl) {
			countEl.textContent = `${Math.min(visible, current.length).toLocaleString('fa-IR')}`
				+ ` از ${current.length.toLocaleString('fa-IR')} مدل`;
		}
		if (moreButton) moreButton.hidden = visible >= current.length;
		if (emptyEl) emptyEl.hidden = current.length > 0;
	}

	function refresh() {
		current = filterRows(data.rows || [], {
			q: search?.value || '',
			brand: brandSelect?.value || '',
			sort: SORTS.includes(sortSelect?.value) ? sortSelect.value : 'default',
		});
		visible = perPage;
		render();
	}

	// Compare: real Store toggle when wired, honest message
	// until phase 6 — never a dead button (fix1 #3).
	root.addEventListener?.('click', async (event) => {
		const buyBtn = event.target?.closest?.('[data-jaam-daily-buy]');
		if (buyBtn) {
			const id = Number(buyBtn.dataset.jaamDailyBuy);
			const store = options.store || globalThis.window?.jaamStore;
			const toast = options.toast || globalThis.window?.jaamUi?.toast;
			if (typeof store?.addToCart !== 'function') {
				toast?.show?.('این قابلیت هنوز فعال نشده است',
					{ type: 'error' });
				return;
			}
			const row = (data.rows || []).find((r) => r.id === id);
			buyBtn.disabled = true;
			try {
				const result = await store.addToCart({
					productId: id,
					expectedPriceToman: row?.price_toman || undefined,
				});
				toast?.show?.(result?.price_changed
					? `قیمت تغییر کرده است؛ قیمت تازه: ${result.priceLabel || ''} تومان`
					: 'به سبد خرید اضافه شد', { type: 'status' });
			} catch (err) {
				if (!err?.messageFa) {
					toast?.show?.('انجام نشد؛ دوباره تلاش کنید',
						{ type: 'error' });
				}
			} finally {
				buyBtn.disabled = false;
			}
			return;
		}
		const btn = event.target?.closest?.('[data-jaam-compare]');
		if (!btn) return;
		const id = Number(btn.dataset.jaamCompare);
		if (!Number.isInteger(id) || id <= 0) return;
		const store = options.store || globalThis.window?.jaamStore;
		const toast = options.toast || globalThis.window?.jaamUi?.toast;
		if (typeof store?.toggleCompare !== 'function') {
			toast?.show?.('این قابلیت هنوز فعال نشده است', { type: 'error' });
			return;
		}
		try {
			const result = await store.toggleCompare(id);
			const active = result?.active
				?? btn.getAttribute('aria-pressed') !== 'true';
			for (const b of root.querySelectorAll(
				`[data-jaam-compare="${id}"]`)) {
				b.setAttribute('aria-pressed', active ? 'true' : 'false');
				b.textContent = active ? 'حذف از مقایسه' : 'افزودن به مقایسه';
			}
			if (result?.message) toast?.show?.(result.message);
		} catch (err) {
			if (!err?.messageFa) {
				toast?.show?.('انجام نشد؛ دوباره تلاش کنید',
					{ type: 'error' });
			}
		}
	});
	search?.addEventListener('input', refresh);
	brandSelect?.addEventListener('change', refresh);
	sortSelect?.addEventListener('change', refresh);
	moreButton?.addEventListener('click', () => {
		visible += perPage;
		render();
	});
	render();
	return { refresh, getCurrent: () => current };
}

if (typeof document !== 'undefined') {
	const el = document.querySelector('[data-jaam-daily-price]');
	if (el) initDailyPrice(el);
}
