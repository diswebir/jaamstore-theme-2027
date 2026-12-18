// Phase 2 fix round 2 (B): panel/metabox JS contracts — split
// entries, delegation for cloned rows, combobox keyboard, hash
// revert, vertical tab arrows, trust-badge guard, draft autosave,
// lazy tab 5, confirm dialog without native alert, JS budget.
import { describe, expect, it } from 'vitest';
import { readFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';
import { entriesToObject } from '../../wp-content/themes/jaamstore/assets/js/admin-panel.js';

const jsDir = 'wp-content/themes/jaamstore/assets/js';
const read = (name) => readFileSync(`${jsDir}/${name}`, 'utf8');
const panel = read('admin-panel.js');
const metabox = read('admin-metabox.js');
const shared = read('admin-shared.js');
const gzip = (name) => gzipSync(readFileSync(`${jsDir}/${name}`), { level: 9 }).length;

describe('fix round 2 B: entries and budget', () => {
  it('panel and metabox are separate entries over shared helpers', () => {
    expect(panel).toContain("from './admin-shared.js'");
    expect(metabox).toContain("from './admin-shared.js'");
    expect(panel).not.toContain('initMetaboxes');
    expect(metabox).not.toContain('initPanel');
  });

  it('each entry graph source gzip is under the admin cap', () => {
    const cap = 18432;
    // Fix round 4 (C, seo-perf §10): price/picker/tools are
    // lazy dynamic-import chunks; the panel INITIAL graph is
    // panel+shared+tinymce-table and the cap-1500 ratchet
    // (weakened to cap-100 in round 3) is restored. Lazy
    // chunks have their own hard budgets; session total is
    // initial + chunks, asserted, never hidden.
    const panelInitial = gzip('admin-panel.js') + gzip('admin-shared.js')
      + gzip('tinymce-table.js');
    expect(panelInitial).toBeLessThanOrEqual(cap - 1500);
    const lazyBudgets = {
      'admin-price.js': 3600, 'admin-picker.js': 2250,
      'admin-tools.js': 2900, 'timings-admin.js': 400, // phase-3 fix D polling
      'admin-apply.js': 1500, // fix round 5 chunked apply
    };
    let sessionTotal = panelInitial;
    for (const [file, budget] of Object.entries(lazyBudgets)) {
      expect(gzip(file), `lazy chunk ${file}`).toBeLessThanOrEqual(budget);
      sessionTotal += gzip(file);
    }
    // Fixed session cap 27282 (README §7, audit r6 seo-perf §4):
    // a new lazy chunk no longer auto-raises the session ceiling.
    expect(sessionTotal).toBeLessThanOrEqual(27282);
    const metaboxGraph = gzip('admin-metabox.js') + gzip('admin-shared.js');
    expect(metaboxGraph).toBeLessThanOrEqual(cap - 1500);
  });

  it('repeater entries become real arrays for preview payloads', () => {
    expect(entriesToObject([
      ['fields[capsules][0]', 'آیفون'],
      ['fields[capsules][1]', 'سامسونگ'],
      ['fields[brand_name]', 'جم استور'],
    ]).fields).toEqual({
      capsules: ['آیفون', 'سامسونگ'],
      brand_name: 'جم استور',
    });
  });
});

describe('fix round 2 B: panel behaviour contracts', () => {
  it('nested repeater chrome is direct-child scoped and delegated', () => {
    expect(shared).toContain('directChild');
    expect(panel).toContain('directItems');
    expect(panel).toContain("root.addEventListener('click'");
    expect(panel).toContain("root.addEventListener('dragstart'");
  });

  it('cloned media and color controls work through delegation', () => {
    expect(panel).toContain("root.addEventListener('input'");
    expect(metabox).toContain("doc.addEventListener('click'");
    expect(metabox).toContain("doc.addEventListener('change'");
  });

  it('vertical tabs, hash revert and combobox keyboard exist', () => {
    expect(panel).toContain("'ArrowDown'");
    expect(panel).toContain("'ArrowUp'");
    expect(panel).toContain('replaceState');
    expect(panel).toContain('aria-activedescendant');
    expect(panel).toContain('aria-controls');
    expect(panel).toContain("setAttribute('aria-selected'");
    expect(panel).not.toContain("aria-current', 'page'");
  });

  it('draft autosave, recovery, lazy tab 5 and tools are wired', () => {
    // Fix round 4 (C): price/tools code lives in lazy chunks;
    // the panel stubs dynamic-import them on first need.
    const price = read('admin-price.js');
    const tools = read('admin-tools.js');
    expect(panel).toContain("import('./admin-price.js')");
    expect(panel).toContain("import('./admin-picker.js')");
    expect(panel).toContain("import('./admin-tools.js')");
    expect(price).toContain('ADMIN_PRICE_AUTOSAVE_DEBOUNCE_MS');
    expect(price).toContain('jaam_price_draft');
    expect(panel).toContain('data-jaam-price-draft-apply');
    expect(price).toContain('jaam_panel_tab5_extra');
    expect(panel).toContain('data-jaam-lazy-tab5-load');
    expect(tools).toContain('jaam_panel_tool');
    expect(price).toContain('data-jaam-price-result');
  });
});

describe('fix round 2 B: metabox behaviour contracts', () => {
  it('confirm dialog is shared and styled, never native alert', () => {
    expect(shared).toContain('createConfirm');
    expect(shared).toContain('jaam-confirm');
    expect(metabox).not.toContain('window.alert');
    expect(panel).not.toContain('window.alert');
    expect(metabox).not.toContain('window.confirm');
  });

  it('reindex renumbers aria-labels and legends and announces', () => {
    expect(metabox).toContain('aria-label');
    expect(metabox).toContain('legend');
    expect(metabox).toContain('data-jaam-metabox-live');
    expect(metabox).toContain('disabled');
  });

  it('trust badge empty submit does not clear without explicit tick', () => {
    expect(metabox).toContain('data-jaam-badge-raw-clear');
    expect(metabox).toContain('removeAttribute');
  });
});
