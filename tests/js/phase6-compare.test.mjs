// JS-P6-T14/T15/T16 (plan 06/02 §2.1, §2.3, §2.5): filter logic,
// Store adapter cap/duplicate/rollback surfacing, picker params.
// Targeted: npx vitest run tests/js/phase6-compare.test.mjs
import { describe, expect, it, vi } from 'vitest';
import { normalizeFa, rowVisible }
	from '../../wp-content/themes/jaamstore/assets/js/compare.js';
import {
	addToCompare, clearCompare, compareIdsFrom, removeFromCompare,
} from '../../wp-content/themes/jaamstore/assets/js/compare-store.js';
import { pickerParams, priceLabel }
	from '../../wp-content/themes/jaamstore/assets/js/compare-picker.js';

function fakeStore(initial = []) {
	let ids = [...initial];
	return {
		getState: () => ({ compare: [...ids] }),
		toggleCompare: vi.fn(async (id) => {
			ids = ids.includes(id)
				? ids.filter((x) => x !== id) : [...ids, id];
			return { active: ids.includes(id) };
		}),
		ids: () => ids,
	};
}
const toast = () => ({ show: vi.fn() });

describe('compare filters (T14)', () => {
	it('normalizes Persian search variants', () => {
		expect(normalizeFa('حافظه‌ي داخلي ۲۵۶')).toBe('حافظه ی داخلی 256');
	});
	it('diff-only and search compose as intersection', () => {
		const row = { diff: true, search: 'نمایشگر 6.5 اینچ' };
		expect(rowVisible(row, { diffOnly: true, query: 'نمايشگر' })).toBe(true);
		expect(rowVisible(row, { diffOnly: true, query: 'باتری' })).toBe(false);
		expect(rowVisible({ diff: false, search: 'رم' },
			{ diffOnly: true, query: '' })).toBe(false);
		expect(rowVisible({ diff: false, search: 'رم' },
			{ diffOnly: false, query: '' })).toBe(true);
	});
});

describe('store adapter (T15/T16)', () => {
	it('reads ordered ids capped at 4', () => {
		expect(compareIdsFrom({ compare: [3, 1, 3, 2, 4, 5] }))
			.toEqual([3, 1, 2, 4]);
	});
	it('duplicate add messages and never calls the store', async () => {
		const store = fakeStore([7]);
		const t = toast();
		const result = await addToCompare(store, 7, { toast: t });
		expect(result).toMatchObject({ ok: false, reason: 'duplicate' });
		expect(store.toggleCompare).not.toHaveBeenCalled();
		expect(t.show).toHaveBeenCalledWith('در مقایسه هست',
			expect.anything());
	});
	it('fifth product hits the cap, list untouched', async () => {
		const store = fakeStore([1, 2, 3, 4]);
		const result = await addToCompare(store, 5, { toast: toast() });
		expect(result).toMatchObject({ ok: false, reason: 'full' });
		expect(store.ids()).toEqual([1, 2, 3, 4]);
		expect(store.toggleCompare).not.toHaveBeenCalled();
	});
	it('remove and clear go through the store', async () => {
		const store = fakeStore([1, 2]);
		await removeFromCompare(store, 1, { toast: toast() });
		expect(store.ids()).toEqual([2]);
		await clearCompare(store, { toast: toast() });
		expect(store.ids()).toEqual([]);
	});
	it('store failure surfaces toast and keeps prior list', async () => {
		const store = fakeStore([1]);
		store.toggleCompare = vi.fn(async () => {
			throw Object.assign(new Error('خطای سرور'), { code: 'server' });
		});
		const t = toast();
		const result = await addToCompare(store, 2, { toast: t });
		expect(result.ok).toBe(false);
		expect(store.ids()).toEqual([1]);
		expect(t.show).toHaveBeenCalled();
	});
});

describe('picker (T16)', () => {
	it('uses catalog mode, per_page=24, never limit', () => {
		expect(pickerParams({ q: 'گوشی', category: 'mobile', page: 2 }))
			.toEqual({ context: 'catalog', per_page: 24, page: 2,
				q: 'گوشی', category: 'mobile' });
		expect(pickerParams({ q: 'گ' })).not.toHaveProperty('q');
	});
	it('inquiry price label never prints a number', () => {
		expect(priceLabel({ price: { is_inquiry: true, price_toman: null } }))
			.toBe('استعلامی');
		expect(priceLabel({ price: { is_inquiry: false, price_toman: 1000 } }))
			.toContain('تومان');
	});
});
