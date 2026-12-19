// Phase 4 fix round 1: audit-round-1 JS defects.
import { describe, expect, it } from 'vitest';
import { readFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';
import { collectPackageFiles } from '../../scripts/package-theme.mjs';
import { safeSearchUrl } from '../../wp-content/themes/jaamstore/assets/js/header-search.js';

const theme = new URL('../../wp-content/themes/jaamstore/', import.meta.url);
const read = (p) => readFileSync(new URL(p, theme), 'utf8');

describe('phase4 fix1 JS', () => {
  it('safeSearchUrl rejects backslash/control open-redirect shapes', () => {
    expect(safeSearchUrl('/\\evil.example/x')).toBe('');
    expect(safeSearchUrl('/\t/evil.example')).toBe('');
    expect(safeSearchUrl('//evil.example')).toBe('');
    expect(safeSearchUrl('javascript:alert(1)')).toBe('');
    expect(safeSearchUrl('/shop/?s=x')).toBe('/shop/?s=x');
    expect(safeSearchUrl('https://shop.test/p/')).toBe('https://shop.test/p/');
  });

  it('megamenu focusables include close + all-categories, Tab refocuses trigger, one keydown listener', () => {
    const src = read('assets/js/megamenu.js');
    expect(src).toContain("querySelectorAll('[data-mega-close]')");
    expect(src).toContain('mega-all');
    expect(src).toMatch(/Tab[\s\S]{0,200}preventDefault\(\)[\s\S]{0,120}close\(\{ refocus: true \}\)/);
    expect(src).not.toContain("trigger.addEventListener('keydown'");
  });

  it('main.js lazy-loads desktop megamenu only on desktop with trigger; no eager import/preload', () => {
    const main = read('assets/js/main.js');
    expect(main).not.toMatch(/^import .*megamenu\.js/m);
    expect(main).toContain("import('./megamenu.js?ver=");
    expect(main).toContain('matchMedia');
    expect(main).toContain('960');
    const enqueue = read('inc/Setup/Enqueue.php');
    const preload = enqueue.slice(enqueue.indexOf('MODULE_PRELOAD'),
      enqueue.indexOf('];', enqueue.indexOf('MODULE_PRELOAD')));
    expect(preload).not.toContain("'assets/js/megamenu.js'");
  });

  it('release package ships minified JS inside the §7 cap (QA audit 3)', async () => {
    const root = new URL('../../', import.meta.url).pathname;
    const manifest = JSON.parse(readFileSync(
      `${root}plan/00/assets-manifest.json`, 'utf8'));
    const files = await collectPackageFiles({
      themeRoot: `${root}wp-content/themes/jaamstore`,
      derivativesRoot: `${root}assets/images`,
      manifest,
    });
    const graph = ['main.js', 'timings.js', 'ui/modal.js', 'ui/toast.js',
      'ui/bars.js', 'header-search.js', 'navigation.js', 'megamenu.js'];
    let gzip = 0;
    for (const rel of graph) {
      const entry = files.find((f) => f.name === `assets/js/${rel}`);
      expect(entry, rel).toBeTruthy();
      const source = readFileSync(
        `${root}wp-content/themes/jaamstore/assets/js/${rel}`);
      // Delivered bytes are the minified ones, never the source.
      expect(entry.data.length, rel).toBeLessThan(source.length);
      gzip += gzipSync(entry.data, { level: 9 }).length;
    }
    expect(gzip).toBeLessThanOrEqual(17408);
  });
});
