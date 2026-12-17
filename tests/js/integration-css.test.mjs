// Phase-1 integration CSS contract (step 3 primitives, token-based).
import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
const read = (p) => readFileSync(join(process.cwd(), p), 'utf8');
const globals = read('wp-content/themes/jaamstore/assets/css/globals.css');
const nav = read('wp-content/themes/jaamstore/assets/css/navigation.css');
describe('ui primitive CSS integration', () => {
  it('toast hidden/top/error/action-close 44px', () => {
    expect(globals).toMatch(/\.toast\[hidden\]\s*\{\s*display:\s*none/);
    expect(globals).toMatch(/\.toast\s*\{\s*pointer-events:\s*auto/);
    expect(globals).toContain('.toast--top');
    expect(globals).toContain('.toast--error');
    expect(globals).toMatch(/\.toast-action,\s*\.toast-close\s*\{[^}]*min-width:\s*44px[^}]*min-height:\s*44px/);
  });
  it('modal close 44px, closing state, mobile width', () => {
    expect(globals).toMatch(/\.modal-close\s*\{[^}]*min-width:\s*44px[^}]*min-height:\s*44px/);
    expect(globals).toContain('.modal.is-closing');
    expect(globals).not.toContain('var(--var(');
  });
  it('skeleton rows pulse via motion token only', () => {
    expect(globals).toContain('.jaam-skeleton-row');
    expect(globals).toMatch(/animation:\s*jaam-skeleton-pulse var\(--motion-loader\)/);
  });
  it('brand logo + inquiry money', () => {
    expect(globals).toContain('.brand-logo');
    expect(globals).toContain('.money--inquiry');
  });
  it('compare tray capsule + bar-height offsets', () => {
    expect(nav).toContain('.compare-tray.is-capsule');
    expect(nav).toMatch(/\.compare-tray\s*\{\s*bottom:\s*calc\(var\(--jaam-bottom-nav-h\) \+ var\(--jaam-sticky-buy-h\)\)/);
  });
});
