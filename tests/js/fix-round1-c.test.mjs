// Phase 2 fix round 1, agent C: metabox JS behaviour wiring —
// wp.media picker in metabox image fields, nested FAQ reindex,
// visual-only previews (no per-keystroke aria-live), studio preset
// preview. Static wiring assertions (DOM behaviour is exercised by
// phase2-panel-dom.test.mjs fake-DOM suite).
import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';

const root = new URL('../../', import.meta.url).pathname;
const metaboxJs = readFileSync(`${root}wp-content/themes/jaamstore/assets/js/admin-metabox.js`, 'utf8');

describe('fix round 1 C metabox JS', () => {
  it('binds a real wp.media picker to metabox image fields', () => {
    expect(metaboxJs).toContain(".jaam-metabox [data-jaam-image-field]");
    expect(metaboxJs).toContain('[data-jaam-media-pick]');
    expect(metaboxJs).toContain('[data-jaam-media-clear]');
    expect(metaboxJs).toContain('win.wp.media({');
    expect(metaboxJs).toContain('attachment.alt');
    expect(metaboxJs).toContain('[data-jaam-media-pick-row]'); // badge rows
  });

  it('reindexes nested repeaters (FAQ questions inside sections)', () => {
    expect(metaboxJs).toContain("row.querySelectorAll('[data-jaam-repeater]')");
    expect(metaboxJs).toContain('reindexSiblings(nested)');
  });

  it('previews are visual only, never aria-live per keystroke', () => {
    // aria-live exists only for row-move announcements, never on previews.
    expect(metaboxJs).toContain('data-jaam-metabox-live');
    expect(metaboxJs).not.toMatch(/preview[^\n]*aria-live/);
    expect(metaboxJs).toContain('aria-hidden in markup');
  });

  it('orb preview never shows a raw preset filename', () => {
    expect(metaboxJs).not.toContain("label || preset || 'گوی دسته'");
    expect(metaboxJs).toContain("[name=\"jaam_meta[_jaam_cat_art][preset]\"]");
  });
});
