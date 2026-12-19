// Phase 4 fix round 2: audit-round-2 JS/SEO defects.
import { describe, expect, it } from 'vitest';
import { readFileSync } from 'node:fs';

const theme = new URL('../../wp-content/themes/jaamstore/', import.meta.url);
const read = (p) => readFileSync(new URL(p, theme), 'utf8');

describe('phase4 fix2 JS', () => {
  it('header-search lazy-loads on search intent; no eager import/preload', () => {
    const main = read('assets/js/main.js');
    expect(main).not.toMatch(/^import .*header-search\.js/m);
    expect(main).toContain("import('./header-search.js?ver=");
    expect(main).toContain('[data-jaam-search]');
    expect(main).toMatch(/focusin|pointerover/);
    const enqueue = read('inc/Setup/Enqueue.php');
    const preload = enqueue.slice(enqueue.indexOf('MODULE_PRELOAD'),
      enqueue.indexOf('];', enqueue.indexOf('MODULE_PRELOAD')));
    expect(preload).not.toContain("'assets/js/header-search.js'");
  });

  it('drawer title is not an h2; logo has no fetchpriority=high', () => {
    const drawer = read('template-parts/navigation/mobile-drawer.php');
    expect(drawer).not.toContain('<h2 id="jaam-drawer-title">');
    expect(drawer).toContain('id="jaam-drawer-title"');
    expect(read('inc/UI/Icons.php')).not.toContain('fetchpriority="high"');
  });
});
