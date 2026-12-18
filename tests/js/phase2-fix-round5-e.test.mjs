// Phase 2 fix round 5, integration E:
//  - GW9 growth-cap gate (ADR-027): baseline file + checker +
//    required CI step, locked so removing any piece turns red.
//  - Panel initial graph ratchet: exact measured size and the
//    124-byte headroom under cap-1500 after B's round-5 UX work
//    (was 1141 at audit r5); the next panel feature must split
//    or trim, never silently eat the ratchet.
//  - Package counts: 41 required runtime entries (incl.
//    admin-apply.js) and 34 derivatives; full 132-entry package
//    is asserted by the packager CLI in integration evidence.
import { describe, expect, it } from 'vitest';
import {
  mkdirSync, mkdtempSync, readFileSync, writeFileSync,
} from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { gzipSync } from 'node:zlib';
import {
  checkGrowthCap, countLines, main as growthCapMain,
} from '../../scripts/check-growth-cap.mjs';
import {
  REQUIRED_PACKAGE_ENTRIES, expectedPackageAssets,
} from '../../scripts/package-theme.mjs';

const root = process.cwd();

describe('fix round 5 E: GW9 growth-cap gate', () => {
  it('baseline is the GW8+GW21 phase-3-entry recount + entry-audit fix (Panel 1550, PanelOnboarding 207, PanelSearch 168, PriceEditor 1900 capped; RestDispatchGuard 505 after dead-facade removal + five seam classes at split size; PricingHooks/MetaCapGuard unchanged) and tree is inside cap', () => {
    const baseline = JSON.parse(readFileSync(
      join(root, 'scripts/growth-cap-baseline.json'), 'utf8'));
    expect(baseline.maxNetGrowthLines).toBe(50);
    expect(baseline.files).toMatchObject({
      'wp-content/themes/jaamstore/inc/Admin/Panel.php': 1550,
      'wp-content/plugins/jaamstore-core/src/Pricing/PricingHooks.php': 2252,
      'wp-content/plugins/jaamstore-core/src/Roles/MetaCapGuard.php': 2967,
      'wp-content/plugins/jaamstore-core/src/Pricing/RestDispatchGuard.php': 505,
      'wp-content/themes/jaamstore/inc/Admin/PanelOnboarding.php': 207,
      'wp-content/themes/jaamstore/inc/Admin/PanelSearch.php': 168,
      'wp-content/themes/jaamstore/inc/Admin/PriceEditor.php': 1900,
      'wp-content/plugins/jaamstore-core/src/Pricing/TypeClearSync.php': 450,
      'wp-content/plugins/jaamstore-core/src/Pricing/PostSavePriceReview.php': 375,
      'wp-content/plugins/jaamstore-core/src/Pricing/GroupedChildSync.php': 439,
      'wp-content/plugins/jaamstore-core/src/Pricing/ParentPriceSync.php': 338,
      'wp-content/plugins/jaamstore-core/src/Pricing/ProductTypeSlug.php': 84,
    });
    // Phase-3 integration E: 58 new Catalog/Security/Migration
    // files capped at integration size (guard 1449 included).
    expect(Object.keys(baseline.files)).toHaveLength(70);
    expect(baseline.files[
      'wp-content/plugins/jaamstore-core/src/Security/StoreApiPriceGuard.php'
    ]).toBe(1449);
    expect(Object.keys(baseline.files).filter((f) => f.includes(
      '/src/Catalog/') || f.includes('/src/Security/')
      || f.includes('/src/Migration/'))).toHaveLength(58);
    const { rows, failures } = checkGrowthCap(root);
    expect(failures).toEqual([]);
    expect(rows).toHaveLength(70);
    for (const row of rows) expect(row.delta).toBeLessThanOrEqual(50);
  });

  it('growth over baseline+50 fails with a named failure', () => {
    const dir = mkdtempSync(join(tmpdir(), 'jaam-growth-'));
    mkdirSync(join(dir, 'scripts'), { recursive: true });
    writeFileSync(join(dir, 'scripts/growth-cap-baseline.json'),
      JSON.stringify({
        maxNetGrowthLines: 50,
        files: { 'Big.php': 100 },
      }));
    writeFileSync(join(dir, 'Big.php'), 'x\n'.repeat(151));
    const { failures } = checkGrowthCap(dir);
    expect(failures).toHaveLength(1);
    expect(failures[0]).toContain('Big.php');
    expect(failures[0]).toContain('ADR-027');
    writeFileSync(join(dir, 'Big.php'), 'x\n'.repeat(150));
    expect(checkGrowthCap(dir).failures).toEqual([]);
    expect(countLines('')).toBe(0);
    expect(countLines('a')).toBe(1);
    expect(countLines('a\n')).toBe(1);
    expect(growthCapMain()).toBe(0);
  });

  it('required CI job runs check:growth-cap after npm ci', () => {
    const workflow = readFileSync(
      join(root, '.github/workflows/plan-consistency.yml'), 'utf8');
    // Exact-line lock (audit r6 QA: substring lock let a
    // check:growth-cap-mut rename stay green, same as check:font).
    const runLines = workflow.split('\n').map((l) => l.trim());
    expect(runLines.filter((l) => /^(run: )?npm run check:growth-cap$/.test(l)))
      .toHaveLength(1);
    expect(workflow).not.toMatch(/check:growth-cap-/);
    expect(workflow.indexOf('npm run check:growth-cap'))
      .toBeGreaterThan(workflow.indexOf('npm ci'));
    const pkg = JSON.parse(
      readFileSync(join(root, 'package.json'), 'utf8'));
    expect(pkg.scripts['check:growth-cap'])
      .toBe('node scripts/check-growth-cap.mjs');
  });
});

describe('fix round 5 E: panel graph ratchet + package counts', () => {
  it('panel initial graph is 16623 gzip, 309 under cap-1500 (r7 B)', () => {
    const js = join(root, 'wp-content/themes/jaamstore/assets/js');
    const gzipOf = (f) => gzipSync(
      readFileSync(join(js, f)), { level: 9 }).length;
    // Static initial graph only: panel + shared + tinymce-table.
    // Lazy chunks (price/picker/tools/apply/timings) carry their
    // own budgets in fix-round2-a.
    const initial = gzipOf('admin-panel.js')
      + gzipOf('admin-shared.js') + gzipOf('tinymce-table.js');
    expect(initial).toBe(16623);
    expect(16932 - initial).toBe(309); // cap 18432 - 1500 ratchet
  });

  it('package counts: 41 required entries, 34 derivatives', () => {
    expect(REQUIRED_PACKAGE_ENTRIES).toHaveLength(41);
    expect(REQUIRED_PACKAGE_ENTRIES).toContain('assets/js/admin-apply.js');
    const manifest = JSON.parse(readFileSync(
      join(root, 'plan/00/assets-manifest.json'), 'utf8'));
    expect(expectedPackageAssets(manifest).derivatives).toHaveLength(34);
  });
});
