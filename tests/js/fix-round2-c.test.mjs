// Phase 2 fix round 2, agent C (perf): release package drops the
// byte-identical search bundles + bundled source CSS and deflates
// entries (seo-perf §9); panel JS defers preview src, caches/caps
// picker search, and keeps preset-vs-attachment mutually exclusive.
import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
import {
  assertPackageEntries,
  buildZip,
  PACKAGE_EXCLUDED_CSS,
  readZipFiles,
  REQUIRED_PACKAGE_ENTRIES,
} from '../../scripts/package-theme.mjs';

const panelJs = readFileSync(
  new URL('../../wp-content/themes/jaamstore/assets/js/admin-panel.js', import.meta.url),
  'utf8',
);
// Fix round 4 C: picker moved to lazy admin-picker.js chunk.
const pickerJs = readFileSync(
  new URL('../../wp-content/themes/jaamstore/assets/js/admin-picker.js', import.meta.url),
  'utf8',
);
const metaboxJs = readFileSync(
  new URL('../../wp-content/themes/jaamstore/assets/js/admin-metabox.js', import.meta.url),
  'utf8',
);

describe('package duplicate bundles (seo-perf §9)', () => {
  it('required entries no longer demand the search bundles', () => {
    expect(REQUIRED_PACKAGE_ENTRIES).not.toContain(
      'assets/css/bundles/bundle-search.css');
    expect(REQUIRED_PACKAGE_ENTRIES).not.toContain(
      'assets/css/bundles/bundle-search-nofont.css');
    expect(REQUIRED_PACKAGE_ENTRIES).toContain(
      'assets/css/bundles/bundle-shop.css');
  });

  it('excluded CSS is asserted out of the package', () => {
    expect(PACKAGE_EXCLUDED_CSS).toContain('assets/css/bundles/bundle-search.css');
    expect(PACKAGE_EXCLUDED_CSS).toContain('assets/css/shop.css');
    // Editor fallback sources stay shipped.
    expect(PACKAGE_EXCLUDED_CSS).not.toContain('assets/css/editor-style.css');
    expect(PACKAGE_EXCLUDED_CSS).not.toContain('assets/css/tokens.css');
    const manifest = JSON.parse(readFileSync(
      new URL('../../plan/00/assets-manifest.json', import.meta.url), 'utf8'));
    const entries = [...REQUIRED_PACKAGE_ENTRIES, 'assets/css/shop.css'];
    expect(() => assertPackageEntries(entries, manifest))
      .toThrow(/duplicate\/source CSS/);
  });

  it('deflates compressible entries and round-trips', () => {
    const big = Buffer.from('گوشی '.repeat(4000), 'utf8');
    const zip = buildZip([{ name: 'a.txt', data: big }]);
    expect(zip.length).toBeLessThan(big.length / 4);
    const files = readZipFiles(zip);
    expect(files).toHaveLength(1);
    expect(files[0].data.equals(big)).toBe(true);
  });

  it('still reads old stored-method packages', () => {
    // Hand-build a stored (method 0) entry the pre-round-2 way.
    const data = Buffer.from('stored-bytes', 'utf8');
    const name = Buffer.from('old.txt', 'utf8');
    const local = Buffer.alloc(30);
    local.writeUInt32LE(0x04034b50, 0);
    local.writeUInt16LE(20, 4);
    local.writeUInt16LE(0, 8); // stored
    local.writeUInt32LE(data.length, 18);
    local.writeUInt32LE(data.length, 22);
    local.writeUInt16LE(name.length, 26);
    // CRC via buildZip round-trip is overkill: readZipFiles
    // verifies CRC, so compute with the exported crc32.
    return import('../../scripts/package-theme.mjs').then(({ crc32 }) => {
      local.writeUInt32LE(crc32(data), 14);
      const central = Buffer.alloc(46);
      central.writeUInt32LE(0x02014b50, 0);
      central.writeUInt16LE(20, 4);
      central.writeUInt16LE(20, 6);
      central.writeUInt16LE(0, 10);
      central.writeUInt32LE(crc32(data), 16);
      central.writeUInt32LE(data.length, 20);
      central.writeUInt32LE(data.length, 24);
      central.writeUInt16LE(name.length, 28);
      const localPart = Buffer.concat([local, name, data]);
      const centralPart = Buffer.concat([central, name]);
      const end = Buffer.alloc(22);
      end.writeUInt32LE(0x06054b50, 0);
      end.writeUInt16LE(1, 8);
      end.writeUInt16LE(1, 10);
      end.writeUInt32LE(centralPart.length, 12);
      end.writeUInt32LE(localPart.length, 16);
      const files = readZipFiles(Buffer.concat([localPart, centralPart, end]));
      expect(files[0].data.toString()).toBe('stored-bytes');
    });
  });
});

describe('panel JS perf contracts (seo-perf §3/§7, ux §2)', () => {
  it('preview iframe src is deferred until tab activation', () => {
    expect(panelJs).toContain("getAttribute('data-jaam-preview-src')");
    expect(panelJs).toContain('ensureSrc()');
  });

  it('picker search is capped, cached and stale-guarded', () => {
    expect(pickerJs).toContain('.slice(0, 64)');
    expect(pickerJs).toContain('searchCache');
    expect(pickerJs).toContain('seq !== searchSeq');
    expect(panelJs).toContain("import('./admin-picker.js')");
  });

  it('panel preset and attachment clear each other', () => {
    expect(panelJs).toContain('[data-jaam-preset]');
    expect(panelJs).toContain("el.checked = el.value === ''");
  });

  it('metabox clear-image confirms before clearing', () => {
    expect(metaboxJs).toContain('confirmMetabox(');
    expect(metaboxJs).not.toContain('window.confirm');
  });
});
