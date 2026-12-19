/**
 * GET /catalog consumer adapter (JS-P6-T10; governing
 * contract 00/04 §5.0 — endpoint owned by phase 3, this is
 * only the compare-picker/archive adapter + contract guard).
 * context is explicit and never inferred from limit/per_page:
 * search mode takes q + limit (max 12); catalog mode takes
 * filters + per_page 24|60 and never limit. ids (1..4,
 * request order, missing[]) combines with nothing else —
 * the server answers 400 validation_failed, and this adapter
 * refuses to even build such a URL.
 */

const CATALOG_FILTERS = [
	'category', 'brand', 'attr_storage', 'attr_ram', 'attr_color',
	'min_price', 'max_price', 'in_stock', 'inquiry', 'orderby',
];

export function buildCatalogUrl(restBase, params = {}) {
	const base = `${String(restBase).replace(/\/$/, '')}/catalog`;
	const query = new URLSearchParams();
	const context = params.context;
	if (context !== 'search' && context !== 'catalog') {
		throw new TypeError('catalog context must be search|catalog');
	}
	query.set('context', context);
	if (context === 'search') {
		if (!params.q) throw new TypeError('search context requires q');
		for (const forbidden of [...CATALOG_FILTERS, 'page', 'per_page', 'ids']) {
			if (params[forbidden] !== undefined) {
				throw new TypeError(`${forbidden} is not a search-mode param`);
			}
		}
		query.set('q', String(params.q));
		const limit = params.limit ?? 5;
		if (!Number.isInteger(limit) || limit < 1 || limit > 12) {
			throw new TypeError('limit must be 1..12');
		}
		query.set('limit', String(limit));
		return `${base}?${query}`;
	}
	// catalog mode
	if (params.limit !== undefined) {
		throw new TypeError('limit is not a catalog-mode param');
	}
	if (params.ids !== undefined) {
		const ids = params.ids;
		if (!Array.isArray(ids) || ids.length < 1 || ids.length > 4
			|| ids.some((id) => !Number.isInteger(id) || id <= 0)) {
			throw new TypeError('ids must be 1..4 positive integers');
		}
		for (const forbidden of [...CATALOG_FILTERS, 'q', 'page', 'per_page']) {
			if (params[forbidden] !== undefined) {
				throw new TypeError(`ids cannot combine with ${forbidden}`);
			}
		}
		query.set('ids', ids.join(','));
		return `${base}?${query}`;
	}
	if (params.q) query.set('q', String(params.q));
	for (const key of CATALOG_FILTERS) {
		if (params[key] !== undefined && params[key] !== '') {
			query.set(key, String(params[key]));
		}
	}
	for (const [key, value] of Object.entries(params)) {
		if (key.startsWith('attr_') && !CATALOG_FILTERS.includes(key)
			&& value !== undefined && value !== '') {
			query.set(key, String(value));
		}
	}
	const perPage = params.per_page ?? 24;
	if (perPage !== 24 && perPage !== 60) {
		throw new TypeError('per_page must be 24 or 60');
	}
	query.set('per_page', String(perPage));
	if (params.page !== undefined) {
		if (!Number.isInteger(params.page) || params.page < 1) {
			throw new TypeError('page must be >= 1');
		}
		query.set('page', String(params.page));
	}
	return `${base}?${query}`;
}

/**
 * Fetch one catalog page. Errors keep the governing shape
 * ({code, messageFa, fields, retryAfter}); degraded search
 * (meta.degraded) is surfaced, never shown as "no results".
 */
export async function fetchCatalog(restBase, params, deps = {}) {
	const fetchImpl = deps.fetch || ((...args) => fetch(...args));
	const response = await fetchImpl(buildCatalogUrl(restBase, params), {
		headers: { Accept: 'application/json' },
		credentials: 'same-origin',
		signal: deps.signal,
	});
	let payload = null;
	try { payload = await response.json(); } catch { payload = null; }
	if (!response.ok) {
		const error = new Error(payload?.error?.code || 'internal');
		error.code = payload?.error?.code || 'internal';
		error.status = response.status;
		error.messageFa = payload?.error?.message_fa || '';
		error.fields = payload?.error?.fields || null;
		error.retryAfter = payload?.error?.retry_after
			?? Number(response.headers?.get?.('Retry-After')) ?? null;
		throw error;
	}
	return payload.data;
}
