// G0 tool-lock smoke test: proves the locked Vitest + pixelmatch run with the
// exact visual-diff options of README §2.1 (threshold=0.1, includeAA=false).
// Real JS unit suites land with the phase-1 test skeleton (JS-P0-T49).
import { describe, expect, it } from 'vitest';
import pixelmatch from 'pixelmatch';

describe('tool lock smoke', () => {
  it('pixelmatch reports zero diff for identical buffers', () => {
    const img = new Uint8Array([255, 255, 255, 255]);
    const diff = new Uint8Array(4);
    const mismatched = pixelmatch(img, img, diff, 1, 1, {
      threshold: 0.1,
      includeAA: false,
    });
    expect(mismatched).toBe(0);
  });

  it('pixelmatch reports a diff for opposite buffers', () => {
    const a = new Uint8Array([0, 0, 0, 255]);
    const b = new Uint8Array([255, 255, 255, 255]);
    const diff = new Uint8Array(4);
    const mismatched = pixelmatch(a, b, diff, 1, 1, {
      threshold: 0.1,
      includeAA: false,
    });
    expect(mismatched).toBe(1);
  });
});

// axe + Lighthouse are locked tools too (00/06 §7): prove they load at the
// pinned versions, not only that they sit in the lockfile. Real a11y/budget
// runs land with JS-P0-T49/T53 against the WP fixture.
import axe from 'axe-core';
import lighthouse from 'lighthouse';

describe('axe/lighthouse lock smoke', () => {
  it('axe-core loads at the pinned version with WCAG 2.2 AA tags', () => {
    expect(axe.version).toBe('4.14.1');
    const tags = new Set(axe.getRules(['wcag22aa']).flatMap((r) => r.tags));
    expect(tags.has('wcag22aa')).toBe(true);
  });

  it('lighthouse loads as a callable runner', () => {
    expect(typeof lighthouse).toBe('function');
  });
});
