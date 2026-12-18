// Phase 2 fix round 10 (B): conflict applied-target lines,
// labelled deadline, abandon styling and queue render bound
// are server-rendered + CSS only, so no JS grows — graph
// budgets hold exactly: apply chunk 1498/1500 (headroom 2),
// initial 16857 (headroom 75), session 26900.
import { describe, expect, it } from 'vitest';
import { readFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';

describe('fix round 10 B: graph budgets unchanged (no JS growth)', () => {
  it('initial, picker, apply and session exact', () => {
    const js = 'wp-content/themes/jaamstore/assets/js';
    const gzip = (f) => gzipSync(readFileSync(`${js}/${f}`), { level: 9 }).length;
    const initial = gzip('admin-panel.js') + gzip('admin-shared.js')
      + gzip('tinymce-table.js');
    expect(initial).toBe(16857);
    expect(16932 - initial).toBe(75);
    expect(gzip('admin-picker.js')).toBe(2195);
    expect(gzip('admin-picker.js')).toBeLessThanOrEqual(2250);
    expect(gzip('admin-apply.js')).toBe(1498);
    expect(1500 - gzip('admin-apply.js')).toBe(2);
    const session = initial + gzip('admin-price.js') + gzip('admin-picker.js')
      + gzip('admin-tools.js') + gzip('timings-admin.js')
      + gzip('admin-apply.js');
    expect(session).toBe(27147); // phase-3 fix round 2 integration: health fragment swap, trimmed under prior exact
    expect(session).toBeLessThanOrEqual(27282);
  });

  it('abandon reason styling ships in admin bundle', () => {
    const css = readFileSync(
      'wp-content/themes/jaamstore/assets/css/admin-panel.css', 'utf8');
    expect(css).toContain(".jaam-price-editor input[type='text']");
    expect(css).toContain('.jaam-abandon-reason');
    const bundle = readFileSync(
      'wp-content/themes/jaamstore/assets/css/bundles/bundle-admin.css',
      'utf8');
    expect(bundle).toContain('jaam-abandon-reason');
    expect(bundle).toContain('jaam-conflict-list');
  });
});
