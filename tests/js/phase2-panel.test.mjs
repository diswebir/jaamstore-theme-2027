// Phase 2 panel JS (builder B): dirty state, Persian settings
// search, repeater reorder, grapheme counting, form serialisation,
// preview postMessage guard and save-failure mapping (§5).
import { describe, expect, it } from 'vitest';
import {
  createDirtyTracker,
  entriesToObject,
  graphemeLength,
  isValidPreviewMessage,
  moveItem,
  normalizeFa,
  previewMessage,
  reindexBracketName,
  reindexId,
  rowHasContent,
  saveFailureKind,
  searchSettings,
  toFaDigits,
} from '../../wp-content/themes/jaamstore/assets/js/admin-panel.js';

describe('normalizeFa + settings search', () => {
  it('unifies Arabic/Persian letters, ZWNJ, diacritics and digits', () => {
    expect(normalizeFa('مي‌شود')).toBe(normalizeFa('می شود'));
    expect(normalizeFa('كپسول')).toBe('کپسول');
    expect(normalizeFa('آیفون ۱۷')).toBe('آیفون 17');
    expect(normalizeFa('مُوبایل')).toBe('موبایل');
  });

  const index = [
    { key: 'brand_name', label: 'نام برند', tab: '1', tabLabel: 'هویت', description: '' },
    { key: 'consult_mobile', label: 'موبایل مشاوره خرید', tab: '2', tabLabel: 'تماس', description: '' },
    { key: 'order_mode', label: 'حالت سفارش', tab: '6', tabLabel: 'سفارش', description: '', hidden: true },
  ];

  it('finds fields by label, key and tab with fa normalisation', () => {
    expect(searchSettings(index, 'موبايل').map((i) => i.key)).toEqual(['consult_mobile']);
    expect(searchSettings(index, 'brand').map((i) => i.key)).toEqual(['brand_name']);
    expect(searchSettings(index, 'تماس').map((i) => i.key)).toEqual(['consult_mobile']);
  });

  it('never returns capability-hidden fields and empty query matches nothing', () => {
    expect(searchSettings(index, 'حالت سفارش')).toEqual([]);
    expect(searchSettings(index, '  ')).toEqual([]);
    expect(searchSettings(index, 'ناموجود')).toEqual([]);
  });
});

describe('dirty tracker', () => {
  it('tracks per-tab dirty state', () => {
    const dirty = createDirtyTracker();
    expect(dirty.isDirty()).toBe(false);
    dirty.mark('1');
    dirty.mark(3);
    expect(dirty.isDirty('1')).toBe(true);
    expect(dirty.isDirty('2')).toBe(false);
    expect(dirty.tabs().sort()).toEqual(['1', '3']);
    dirty.clear('1');
    expect(dirty.isDirty()).toBe(true);
    dirty.clear('3');
    expect(dirty.isDirty()).toBe(false);
  });
});

describe('repeater reorder (keyboard up/down core)', () => {
  it('moves items and refuses out-of-range moves', () => {
    expect(moveItem(['a', 'b', 'c'], 0, 1)).toEqual(['b', 'a', 'c']);
    expect(moveItem(['a', 'b', 'c'], 2, 1)).toEqual(['a', 'c', 'b']);
    expect(moveItem(['a', 'b'], 0, -1)).toEqual(['a', 'b']);
    expect(moveItem(['a', 'b'], 1, 2)).toEqual(['a', 'b']);
    expect(moveItem(['a', 'b'], 1, 1)).toEqual(['a', 'b']);
  });
});

describe('grapheme length (§3.2 vectors)', () => {
  it('counts ZWNJ words and combining marks as graphemes', () => {
    expect(graphemeLength('می‌شود')).toBe(5); // ZWNJ joins the previous grapheme
    expect(graphemeLength('مُوبایل')).toBe(6);
    expect(graphemeLength('')).toBe(0);
  });
});

describe('entriesToObject', () => {
  it('builds nested fields incl. repeater indices', () => {
    const obj = entriesToObject([
      ['fields[brand_name]', 'جم'],
      ['fields[capsules][0]', 'آیفون'],
      ['fields[capsules][1]', 'سامسونگ'],
      ['fields[logo][id]', '42'],
      ['fields[logo][alt]', 'لوگو'],
    ]);
    expect(obj.fields.brand_name).toBe('جم');
    expect(obj.fields.capsules).toEqual(['آیفون', 'سامسونگ']); // real array (fix round 2)
    expect(obj.fields.logo).toEqual({ id: '42', alt: 'لوگو' });
  });
});

describe('preview postMessage guard', () => {
  it('accepts only same-origin + matching nonce', () => {
    const message = previewMessage('n1', { brand_name: 'جم' });
    expect(isValidPreviewMessage(
      { origin: 'https://example.test', data: message },
      'https://example.test', 'n1',
    )).toBe(true);
    expect(isValidPreviewMessage(
      { origin: 'https://evil.test', data: message },
      'https://example.test', 'n1',
    )).toBe(false);
    expect(isValidPreviewMessage(
      { origin: 'https://example.test', data: previewMessage('wrong', {}) },
      'https://example.test', 'n1',
    )).toBe(false);
    expect(isValidPreviewMessage(null, 'https://example.test', 'n1')).toBe(false);
  });
});

describe('save failure kinds (§5.4)', () => {
  it('maps nonce/conflict/network/validation', () => {
    expect(saveFailureKind(403, 'nonce_expired')).toBe('nonce_expired');
    expect(saveFailureKind(409, '')).toBe('conflict');
    expect(saveFailureKind(0, 'network')).toBe('network');
    expect(saveFailureKind(422, '')).toBe('validation');
    expect(saveFailureKind(428, 'contact_confirmation_required')).toBe('contact_confirmation');
  });
});

describe('metabox repeater reindex (T32/T47 integration)', () => {
  it('rewrites only the depth-th numeric bracket', () => {
    expect(reindexBracketName('jaam_meta[_jaam_colors][2][name]', 1, 0))
      .toBe('jaam_meta[_jaam_colors][0][name]');
    // Moving a FAQ section (depth 1) keeps question indexes.
    expect(reindexBracketName('jaam_meta[_jaam_faq_sections][1][items][2][question]', 1, 0))
      .toBe('jaam_meta[_jaam_faq_sections][0][items][2][question]');
    // Moving a question (depth 2) keeps the section index.
    expect(reindexBracketName('jaam_meta[_jaam_faq_sections][1][items][2][question]', 2, 0))
      .toBe('jaam_meta[_jaam_faq_sections][1][items][0][question]');
    expect(reindexId('jaam-faq-q-1-2', 2, 0)).toBe('jaam-faq-q-1-0');
    expect(reindexId('jaam-color-name-2', 1, 0)).toBe('jaam-color-name-0');
  });
  it('rowHasContent ignores empty and zero values', () => {
    expect(rowHasContent(['', '0', '  '])).toBe(false);
    expect(rowHasContent(['', 'مشکی'])).toBe(true);
  });
});

describe('fix round 1 helpers', () => {
  it('toFaDigits converts merchant-facing numbers', () => {
    expect(toFaDigits('صفحه 2 از 10')).toBe('صفحه ۲ از ۱۰');
    expect(toFaDigits(0)).toBe('۰');
  });
  it('reindex resolves template __INDEX__ only at its own depth', () => {
    expect(reindexBracketName(
      'fields[megamenu_groups][__INDEX__][columns][0][title]', 1, 2,
    )).toBe('fields[megamenu_groups][2][columns][0][title]');
    expect(reindexBracketName(
      'fields[megamenu_groups][1][columns][__INDEX__][title]', 2, 3,
    )).toBe('fields[megamenu_groups][1][columns][3][title]');
    expect(reindexId('jaam-field-megamenu_groups-__INDEX__-columns-0-title', 1, 2))
      .toBe('jaam-field-megamenu_groups-2-columns-0-title');
    expect(reindexId('jaam-field-megamenu_groups-1-columns-__INDEX__-title', 2, 3))
      .toBe('jaam-field-megamenu_groups-1-columns-3-title');
  });
});
