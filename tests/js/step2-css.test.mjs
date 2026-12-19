// Phase-1 step-2 static gates (JS-P1-T15..T27, T41 font delivery).
// No live WP here (builder A owns the live marker); these are unit/static.
import { describe, it, expect } from 'vitest';
import { readFileSync, existsSync, readdirSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { gzipSync } from 'node:zlib';
import { join } from 'node:path';

const root = process.cwd();
const cssDir = join(root, 'wp-content/themes/jaamstore/assets/css');
const read = (p) => readFileSync(join(root, p), 'utf8');
const modules = ['fonts', 'tokens', 'reset', 'globals', 'navigation',
  'storefront', 'shop', 'compare', 'content', 'orders', 'admin-panel', 'editor-style'];
const css = Object.fromEntries(modules.map((m) => [m, readFileSync(join(cssDir, `${m}.css`), 'utf8')]));
const nonToken = modules.filter((m) => m !== 'tokens').map((m) => css[m]).join('\n');

describe('demo removal + breakpoint canon (T19/T21)', () => {
  it('no demo selectors, no telegram, no max-width:960px', () => {
    expect(nonToken).not.toMatch(/download-bar|footer-download|telegram/);
    expect(nonToken).not.toMatch(/max-width:\s*960px/);
    expect(nonToken).toMatch(/max-width:\s*959px/);
    expect(nonToken).toMatch(/min-width:\s*960px/);
  });
  it('every canon breakpoint width is present in its module set', () => {
    for (const w of [1330,1300,1180,1160,1159,1080,1050,1040,959,835,775,740,
      735,730,720,651,650,460,425,388,380,374,372,370,364,354,346]) {
      expect(nonToken, `breakpoint ${w}`).toMatch(new RegExp(`(max|min)-width:\\s*${w}px`));
    }
  });
});

describe('tokenization (T16)', () => {
  it('no hardcoded hex color outside tokens.css', () => {
    expect(nonToken).not.toMatch(/#[0-9a-fA-F]{3,8}\b/);
  });
  it('no raw z-index, no banned aliases, canon z table present', () => {
    expect(nonToken).not.toMatch(/z-index:\s*-?\d/);
    expect(css.tokens + nonToken).not.toMatch(/--z-(content|shade|skip-link|sticky)(?![-\w])/);
    for (const [tok, val] of [['--z-below',-1],['--z-base',1],['--z-raised',5],
      ['--z-sticky-buy',40],['--z-bottom-nav',60],['--z-tray',70],['--z-header',80],
      ['--z-scrim',90],['--z-megamenu',100],['--z-search',110],['--z-drawer',120],
      ['--z-modal',130],['--z-gallery',135],['--z-toast',140],['--z-skip',150]]) {
      expect(css.tokens).toContain(`${tok}: ${val};`);
    }
  });
  it('no raw duration/easing in transition/animation; motion canon present', () => {
    for (const m of nonToken.matchAll(/\b(?:transition|animation)(?:-duration|-delay)?:\s*([^;]+);/g)) {
      expect(m[1].replace('0.01ms', ''), m[0]).not.toMatch(/\d+(?:\.\d+)?(?:ms|s)\b/); // 0.01ms = canon reduced-motion
      // banner-ease is a keyframe name, not a raw easing (fix round 2 A).
      expect(m[1].replace(/var\(--[\w-]+\)/g, '').replace(/\bbanner-ease\b/g, ''), m[0])
        .not.toMatch(/\b(ease|ease-out|linear)\b/);
    }
    for (const t of ['--motion-fast: 180ms','--motion-accordion: 200ms','--motion-base: 250ms',
      '--motion-slow: 350ms','--motion-hero: 400ms','--ease-standard: ease',
      '--ease-out: ease-out','--ease-linear: linear']) expect(css.tokens).toContain(t);
  });
  it('scroll padding tokens + html wiring (WCAG 2.4.11)', () => {
    expect(css.tokens).toContain('--scroll-pad-top: calc(var(--jaam-header-h) + 16px)');
    expect(css.tokens).toMatch(/--scroll-pad-bottom: calc\(var\(--jaam-bottom-nav-h\)/);
    expect(css.globals).toContain('scroll-padding-top: var(--scroll-pad-top)');
    expect(css.globals).toContain('scroll-padding-bottom: var(--scroll-pad-bottom)');
  });
});

function lum(hex) {
  let h = hex.slice(1);
  if (h.length <= 4) h = [...h.slice(0, 3)].map((c) => c + c).join('');
  const [r, g, b] = [0, 2, 4].map((i) => {
    const c = parseInt(h.slice(i, i + 2), 16) / 255;
    return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
  });
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}
const ratio = (a, b) => {
  const [la, lb] = [lum(a), lum(b)];
  return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
};
const tokenVal = (name) => css.tokens.match(new RegExp(`${name}:\\s*(#[0-9a-fA-F]+);`))[1];

describe('contrast gate (T17, 01/02 §4.2)', () => {
  it('focus ring >=3:1 on every allowed background', () => {
    for (const bg of ['#ffffff', '--yellow', '--yellow-hover', '--cream', '--lemon', '--light']) {
      const v = bg.startsWith('#') ? bg : tokenVal(bg);
      expect(ratio(tokenVal('--focus'), v), bg).toBeGreaterThanOrEqual(3);
    }
  });
  it('normal text pairs >=4.5:1; gray/placeholder fixes applied', () => {
    for (const [fg, bg] of [['--ink','#ffffff'],['--text','#ffffff'],['--secondary','#ffffff'],
      ['--secondary','--light'],['--secondary','--cream'],['--secondary','--lemon'],
      ['--ink','--yellow'],['--text','--yellow'],['--green','#ffffff'],['--alert','#ffffff'],
      ['--gold-text','#ffffff'],['--gold-text','--cream'],['--gold-text','--lemon']]) {
      const b = bg.startsWith('#') ? bg : tokenVal(bg);
      expect(ratio(tokenVal(fg), b), `${fg}/${bg}`).toBeGreaterThanOrEqual(4.5);
    }
    expect(ratio(tokenVal('--gray'), '#ffffff')).toBeLessThan(4.5); // why gray text is banned
    expect(nonToken).not.toMatch(/(?<!-)color:\s*var\(--gray\)/);
    expect(nonToken).not.toContain('#828793');
    expect(css.globals + css.reset).toMatch(/::placeholder\s*\{[^}]*color: var\(--secondary\)/s);
  });
  it('focus visible 3px + reduced motion + 44px targets present', () => {
    expect(css.globals).toMatch(/:focus-visible\s*\{[^}]*outline: 3px solid var\(--focus\);[^}]*outline-offset: 3px;/s);
    expect(css.globals).toContain('@media (prefers-reduced-motion: reduce)');
    expect(css.globals).toMatch(/\.button,\s*\n\.icon-button,[\s\S]*?min-height: 44px;/);
  });
});

describe('font strategy (T15/T41)', () => {
  it('exactly one @font-face, variable 400 900, swap, locked unicode-range', () => {
    expect(css.fonts.match(/@font-face \{/g)).toHaveLength(1);
    expect(css.fonts).toContain('font-weight: 400 900;');
    expect(css.fonts).toContain('font-display: swap;');
    expect(css.fonts).toContain('unicode-range: U+0000-00FF, U+0600-06FF, U+200C-200F, U+2010-2027, U+2030, U+2039-203A, U+2044, U+2190-2199, U+2212;');
    expect(nonToken).not.toMatch(/font-weight:\s*950/);
  });
  it('delivered font: present, under README §7 cap, sha matches record, OFL ships (T41/ADR-029)', () => {
    const fontFile = join(root, 'wp-content/themes/jaamstore/assets/fonts/vazirmatn/vazirmatn-variable.woff2');
    const readme = read('wp-content/themes/jaamstore/assets/fonts/vazirmatn/README');
    expect(readme).toContain('94');
    expect(readme).toContain('34');
    expect(readme).toContain('5.3.1');
    expect(existsSync(fontFile)).toBe(true);
    const data = readFileSync(fontFile);
    expect(data.subarray(0, 4).toString('latin1')).toBe('wOF2');
    // README §7 font cap locked by ADR-029: 128KB, 1024 reading.
    expect(data.length).toBeLessThanOrEqual(128 * 1024);
    const sha = createHash('sha256').update(data).digest('hex');
    expect(readme).toContain(`shipped sha256: ${sha}`);
    expect(readme).not.toContain('BLOCKER');
    const ofl = read('wp-content/themes/jaamstore/assets/fonts/vazirmatn/OFL.txt');
    expect(ofl).toContain('SIL Open Font License');
    // Exactly one font file ships (no static weights, plan 01/02 §3).
    const fontDir = readdirSync(join(root, 'wp-content/themes/jaamstore/assets/fonts/vazirmatn'));
    expect(fontDir.filter((f) => /\.(woff2?|ttf|otf)$/.test(f)))
      .toEqual(['vazirmatn-variable.woff2']);
  });
});

describe('line-clamp contract (T24, §7)', () => {
  it('card 2 / list 4 / compare 2 / article 2+3 / megamenu 2', () => {
    expect(css.globals).toMatch(/\.card-data h3\s*\{[^}]*-webkit-line-clamp: 2;/s);
    expect(css.shop).toMatch(/-webkit-line-clamp: 4;/);
    expect(css.compare).toMatch(/-webkit-line-clamp: 2;/);
    expect(css.content).toMatch(/-webkit-line-clamp: 2;/);
    expect(css.content).toMatch(/-webkit-line-clamp: 3;/);
    expect(css.navigation).toMatch(/-webkit-line-clamp: 2;/);
  });
  it('card style in base globals, not storefront (route matrix)', () => {
    expect(css.globals).toContain('.product-card {');
    expect(css.storefront).not.toMatch(/^\.product-card \{/m);
  });
});

describe('route gzip budgets (T23, README §7 caps, 1024 reading)', () => {
  // Fix round 1: measure the ACTUAL delivered bundle file per route
  // (scripts/build-css-bundles.mjs), both font variants — never a
  // hypothetical concatenation of separate module files.
  const bundleGz = (route, font) => gzipSync(readFileSync(join(cssDir, 'bundles',
    `bundle-${route}${font ? '' : '-nofont'}.css`)), { level: 9 }).length;
  it.each([['home', 19], ['shop', 17], ['search', 17], ['compare', 15],
    ['content', 15], ['orders', 15], ['base', 15]])(
    '%s delivered bundle <= %iKB gzip (both font variants)', (route, capKb) => {
      expect(bundleGz(route, true)).toBeLessThanOrEqual(capKb * 1024);
      expect(bundleGz(route, false)).toBeLessThanOrEqual(capKb * 1024);
    });
  it('admin bundle <= 10KB; allocations fonts/tokens/card/reset asserted', () => {
    expect(bundleGz('admin', true)).toBeLessThanOrEqual(10 * 1024);
    expect(bundleGz('admin', false)).toBeLessThanOrEqual(10 * 1024);
    const gz = (name) => gzipSync(Buffer.from(css[name]), { level: 9 }).length;
    expect(gz('fonts')).toBeLessThanOrEqual(320);
    expect(gz('tokens')).toBeLessThanOrEqual(2600); // ADR-026 allocation
    expect(gz('reset')).toBeLessThanOrEqual(1792);
    const globals = css.globals;
    const card = globals.slice(globals.indexOf('/* Product card'),
      globals.indexOf('/* Accessibility'));
    expect(gzipSync(Buffer.from(card), { level: 9 }).length)
      .toBeLessThanOrEqual(1024); // card allocation, marker-slice method
  });
});

describe('Enqueue matrix wiring (T22)', () => {
  const php = read('wp-content/themes/jaamstore/inc/Setup/Enqueue.php');
  it('base + one page module; storefront only on home; admin own screens; preload guarded', () => {
    // Phase 5 E: product-card rides home/shop bundles.
    expect(php).toContain("'home' => ['storefront', 'product-card']");
    expect(php).toContain("'shop' => ['shop', 'product-card']");
    expect(php).toContain("private const BASE_CSS = ['fonts', 'tokens', 'reset', 'globals', 'navigation']");
    expect(php).toContain('jaamstore_is_own_admin_screen');
    // Fix round 2 (A): admin delivery is bundle-only; the module list
    // lives in the bundle builder, not an over-cap PHP fallback.
    expect(php).toContain("bundlePath('admin')");
    expect(php).toContain('jaamstore_missing_css_bundle');
    expect(php).toMatch(/fontPreload[\s\S]*is_readable/);
    expect(php).toContain("'strategy' => 'defer'");
  });
});

describe('UI graphics (T27)', () => {
  it('22 served originals hash-equal; 34 derivatives; no served_original=false original in theme', () => {
    const manifest = JSON.parse(read('plan/00/assets-manifest.json'));
    let served = 0;
    for (const a of manifest.assets) {
      const inTheme = join(root, 'wp-content/themes/jaamstore', a.destination);
      if (a.delivery.served_original) {
        served++;
        expect(existsSync(inTheme), a.destination).toBe(true);
        expect(createHash('sha256').update(readFileSync(inTheme)).digest('hex')).toBe(a.sha256);
      } else {
        expect(existsSync(inTheme), a.destination).toBe(false);
      }
    }
    expect(served).toBe(22);
    const store = readdirSync(join(root, 'wp-content/themes/jaamstore/assets/images/store'));
    const fallbacks = readdirSync(join(root, 'assets/images/fallbacks'));
    // Derivatives are build output at repo-root assets/images/ (packager
    // injects them); the theme tree carries only the 22 served originals
    // plus, after `npm run setup:dev`, gitignored dev copies of the
    // studio derivatives (fix round 3) — never a committed derivative.
    const devCopies = store.filter((f) => /-\d+\.webp$/.test(f));
    expect(devCopies.every((f) => /^studio-\d+\.webp$/.test(f))).toBe(true);
    expect([0, 4]).toContain(devCopies.length);
    expect(readdirSync(join(root, 'assets/images/store'))).toHaveLength(4); // studio derivatives
    expect(fallbacks).toHaveLength(30);
  });
});
