// Phase 3 fix round 2 integration: card/orb/article preview
// wiring in admin-metabox (lines the panel-DOM suite never
// reached; per-file coverage sat at 89.78% vs the 90 floor).
import { describe, expect, it } from 'vitest';
import { initMetaboxes } from '../../wp-content/themes/jaamstore/assets/js/admin-metabox.js';

function el(extra = {}) {
  return {
    children: [], textContent: '', className: '', value: '',
    listeners: {},
    setAttribute() {}, removeAttribute() {}, hasAttribute: () => false,
    append() {}, appendChild() {}, focus() {},
    classList: { add() {}, remove() {}, contains: () => false },
    addEventListener(type, fn) { this.listeners[type] = fn; },
    querySelector: () => null,
    ...extra,
  };
}

describe('metabox previews (fix round 2 integration)', () => {
  it('card, orb and article previews follow their fields', () => {
    const cardTitle = el(); const cardCaption = el(); const cardMode = el();
    const card = el({ children: [cardTitle, cardCaption, cardMode] });
    const orbSpan = el();
    const orb = el({ querySelector: () => orbSpan });
    const orbName = el();
    const articleTitle = el();
    const article = el({ children: [articleTitle] });
    const fields = {
      '_jaam_short_name': el({ value: ' آیفون ۱۷ ' }),
      '_jaam_caption': el({ value: 'توضیح کوتاه' }),
      '_jaam_price_mode': el({ value: 'inquiry' }),
      '_jaam_short_label': el({ value: ' موبایل ' }),
      '_jaam_orb_style': el({ value: 'gold' }),
    };
    const title = el({ value: ' مقاله تازه ' });
    const bySelector = new Map([
      ['[data-jaam-card-preview]', card],
      ['[data-jaam-orb-preview]', orb],
      ['[data-jaam-article-preview]', article],
      ['[data-jaam-orb-filename] span', orbName],
      ['#title', title],
    ]);
    const doc = {
      body: { appendChild() {} },
      createElement: () => el(),
      addEventListener() {},
      querySelectorAll: () => [],
      querySelector(selector) {
        if (bySelector.has(selector)) return bySelector.get(selector);
        const m = selector.match(/jaam_meta\[(_jaam_[a-z_]+)\]/);
        if (m) return fields[m[1]] ?? null;
        if (selector.includes('data-jaam-orb-preview')) return orb;
        return null;
      },
    };
    const win = { addEventListener() {} };
    initMetaboxes(doc, win);

    fields._jaam_short_name.listeners.input();
    expect(cardTitle.textContent).toBe('آیفون ۱۷');
    expect(cardCaption.textContent).toBe('توضیح کوتاه');
    expect(cardMode.textContent).toBe('استعلام از فروشگاه');

    fields._jaam_short_label.listeners.input();
    expect(orbSpan.textContent).toBe('موبایل');
    expect(orb.className).toBe('jaam-orb-preview jaam-orb--gold');
    expect(orbName.textContent).toBe('بدون تصویر');

    title.listeners.input();
    expect(articleTitle.textContent).toBe('مقاله تازه');
  });
});
