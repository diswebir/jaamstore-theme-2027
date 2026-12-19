// Phase 5 builder C (doc 03): archive filter URL/REST mapping.
// Pure helpers; DOM behaviour is live-probed against the test WP.
import { describe, expect, it } from 'vitest';
import {
	buildPageUrl,
	buildRestUrl,
	clearFilters,
	normalizeState,
	parsePriceInput,
	removeChip,
	stateFromUrl,
} from '../../wp-content/themes/jaamstore/assets/js/archive-filters.js';

const EXTRA = ['sim', 'chip'];

describe('canonical page URL', () => {
	it('fixed order, defaults omitted, values sorted/deduped', () => {
		expect(buildPageUrl('/shop/', {
			view: 'list', per_page: 60, orderby: 'price',
			brand: ['xiaomi', 'apple', 'apple'], s: 'ایفون',
			attr_storage: ['262144', '131072'], inquiry: false,
			in_stock: true, attrs: { sim: ['dual'] },
		}, EXTRA)).toBe('/shop/?s=%D8%A7%DB%8C%D9%81%D9%88%D9%86'
			+ '&brand=apple,xiaomi&attr_storage=131072,262144'
			+ '&attr_sim=dual&in_stock=1&orderby=price&per_page=60&view=list');
	});
	it('defaults produce the bare base; page 2 gets the suffix', () => {
		expect(buildPageUrl('/shop/', {}, EXTRA)).toBe('/shop/');
		expect(buildPageUrl('/product-category/mobile/',
			{ brand: ['apple'], page: 2 }, EXTRA))
			.toBe('/product-category/mobile/page/2/?brand=apple');
	});
	it('unregistered attr and bad values drop; inquiry drops price', () => {
		expect(buildPageUrl('/shop/', {
			attrs: { nope: ['x'] }, per_page: 999, view: 'bogus',
			inquiry: true, min_price: 100, max_price: 200,
		}, EXTRA)).toBe('/shop/?inquiry=1');
		expect(normalizeState({ min_price: 300, max_price: 200 }).min_price)
			.toBeNull();
	});
});

describe('state <-> URL round trip', () => {
	it('parses page suffix and filters', () => {
		const state = stateFromUrl(
			'https://x.test/shop/page/3/?brand=apple&attr_sim=dual&view=list',
			EXTRA);
		expect(state.page).toBe(3);
		expect(state.brand).toEqual(['apple']);
		expect(state.attrs.sim).toEqual(['dual']);
		expect(state.view).toBe('list');
		expect(buildPageUrl('/shop/', state, EXTRA))
			.toBe('/shop/page/3/?brand=apple&attr_sim=dual&view=list');
	});
});

describe('REST mapping', () => {
	it('context=catalog, s->q, category, page; never limit/view', () => {
		const url = buildRestUrl('/wp-json/jaamstore/v1/catalog', {
			s: 'ایفون', brand: ['apple'], page: 2, per_page: 60,
			view: 'list', attrs: { sim: ['dual'] }, inquiry: true,
		}, 'mobile', EXTRA);
		expect(url).toContain('context=catalog');
		expect(url).toContain('q=');
		expect(url).toContain('category=mobile');
		expect(url).toContain('attr_sim=dual');
		expect(url).toContain('inquiry=1');
		expect(url).toContain('page=2');
		expect(url).toContain('per_page=60');
		expect(url).not.toContain('limit=');
		expect(url).not.toContain('view=');
		expect(url).not.toContain('s=');
	});
	it('empty q means full scope list (no q param)', () => {
		expect(buildRestUrl('/r', {}, '', EXTRA))
			.toBe('/r?context=catalog&page=1&per_page=24');
	});
});

describe('chips and clear', () => {
	it('removes single values, price pair, toggles, search', () => {
		const state = normalizeState({
			s: 'ایفون', brand: ['apple', 'xiaomi'],
			min_price: 100, max_price: 200, in_stock: true,
			attrs: { sim: ['dual'] }, page: 4,
		}, EXTRA);
		expect(removeChip(state,
			{ facet_key: 'brand', value: 'apple' }, EXTRA).brand)
			.toEqual(['xiaomi']);
		const noPrice = removeChip(state,
			{ facet_key: 'price', value: '100-200' }, EXTRA);
		expect(noPrice.min_price).toBeNull();
		expect(noPrice.max_price).toBeNull();
		expect(noPrice.page).toBe(1);
		expect(removeChip(state,
			{ facet_key: 'attr:sim', value: 'dual' }, EXTRA).attrs)
			.toEqual({});
		expect(removeChip(state,
			{ facet_key: 'q', value: 'ایفون' }, EXTRA).s).toBe('');
	});
	it('clear keeps presentation only', () => {
		const cleared = clearFilters({
			brand: ['apple'], orderby: 'price', view: 'list', per_page: 60,
		}, EXTRA);
		expect(cleared.brand).toEqual([]);
		expect(cleared.orderby).toBe('price');
		expect(cleared.view).toBe('list');
	});
});

describe('price input', () => {
	it('parses Persian digits and separators', () => {
		expect(parsePriceInput('۵۰٬۰۰۰٬۰۰۰')).toBe(50000000);
		expect(parsePriceInput('50,000')).toBe(50000);
		expect(parsePriceInput('abc')).toBeNull();
		expect(parsePriceInput('-5')).toBeNull();
		expect(parsePriceInput('')).toBeNull();
	});
});
