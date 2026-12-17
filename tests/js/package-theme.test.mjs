// Package-theme tests (fix round 4): .distignore is applied, originals
// and assets-src never ship, every manifest derivative must be present,
// and the written ZIP is re-read and asserted — the "outside the
// package" claim is proven on a real package, not on a missing folder.
import { createHash } from 'node:crypto';
import { mkdtemp, mkdir, readFile, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';
import {
  assertPackageEntries,
  buildZip,
  collectPackageFiles,
  crc32,
  expectedPackageAssets,
  isIgnored,
  main,
  packageTheme,
  parseDistignore,
  readZipEntries,
  verifyPackage,
} from '../../scripts/package-theme.mjs';

const sha256 = (text) => createHash('sha256').update(text).digest('hex');

function manifestFixture() {
  const assets = [];
  for (let i = 0; i < 10; i += 1) {
    assets.push({
      path: `refrence/public/images/f${i}.png`,
      sha256: sha256(`original-bytes-f${i}`),
      delivery: { served_original: false, derivative_widths: [320, 640, 960] },
    });
  }
  assets.push({
    path: 'refrence/public/store/studio.webp',
    sha256: sha256('original-bytes-studio'),
    delivery: { served_original: false, derivative_widths: [640, 960, 1280, 1920] },
  });
  assets.push({ path: 'refrence/public/store/a57.webp', delivery: { served_original: true } });
  return { assets };
}

async function seedTree({ distignore = '/assets-src/\n*.map\n', withDerivatives = true } = {}) {
  const root = await mkdtemp(join(tmpdir(), 'jaam-package-'));
  const themeRoot = join(root, 'jaamstore');
  const derivativesRoot = join(root, 'derivatives');
  await mkdir(join(themeRoot, 'assets/js'), { recursive: true });
  await mkdir(join(themeRoot, 'assets-src/fallbacks'), { recursive: true });
  await writeFile(join(themeRoot, '.distignore'), distignore);
  await writeFile(join(themeRoot, 'style.css'), '/* theme */');
  await writeFile(join(themeRoot, 'assets/js/main.js'), 'export {};');
  await writeFile(join(themeRoot, 'assets/js/main.js.map'), '{}');
  // An original that leaked into the theme tree under assets-src/:
  await writeFile(join(themeRoot, 'assets-src/fallbacks/f0.png'), 'original');
  const manifest = manifestFixture();
  if (withDerivatives) {
    for (const derivative of expectedPackageAssets(manifest).derivatives) {
      const rel = derivative.replace(/^assets\/images\//, '');
      await mkdir(join(derivativesRoot, rel, '..'), { recursive: true });
      await writeFile(join(derivativesRoot, rel), `webp:${rel}`);
    }
  }
  return { root, themeRoot, derivativesRoot, manifest, outPath: join(root, 'dist/pkg.zip') };
}

describe('parseDistignore / isIgnored', () => {
  it('parses anchored dirs, globs and comments', () => {
    const rules = parseDistignore('# c\n\n/assets-src/\n*.map\nnotes.txt\n/deep/file.txt\n');
    expect(rules).toHaveLength(4);
    expect(isIgnored('assets-src/f0.png', false, rules)).toBe(true);
    expect(isIgnored('assets-src', true, rules)).toBe(true);
    expect(isIgnored('assets/js/main.js.map', false, rules)).toBe(true);
    expect(isIgnored('assets/js/main.js', false, rules)).toBe(false);
    expect(isIgnored('docs/notes.txt', false, rules)).toBe(true);
    expect(isIgnored('deep/file.txt', false, rules)).toBe(true);
    expect(isIgnored('other/deep/file.txt', false, rules)).toBe(false);
  });
  it('unanchored directory rule matches at any depth', () => {
    const rules = parseDistignore('cache/\n');
    expect(isIgnored('a/cache/x.txt', false, rules)).toBe(true);
    expect(isIgnored('cache', true, rules)).toBe(true);
    expect(isIgnored('a/cached/x.txt', false, rules)).toBe(false);
  });
});

describe('expectedPackageAssets / assertPackageEntries', () => {
  it('expects 11 originals and 34 derivatives', () => {
    const { originalNames, derivatives } = expectedPackageAssets(manifestFixture());
    expect(originalNames).toHaveLength(11);
    expect(derivatives).toHaveLength(34);
    expect(derivatives).toContain('assets/images/store/studio-1920.webp');
    expect(derivatives).toContain('assets/images/fallbacks/f0-320.webp');
  });
  it('rejects a manifest without 11 derivative assets', () => {
    expect(() => expectedPackageAssets({ assets: [] })).toThrow(/expected 11/);
  });
  it('fails on assets-src entries, originals, duplicates and missing derivatives', () => {
    const manifest = manifestFixture();
    const { derivatives } = expectedPackageAssets(manifest);
    expect(assertPackageEntries(['style.css', ...derivatives], manifest).derivatives).toBe(34);
    expect(() => assertPackageEntries([...derivatives, 'assets-src/fallbacks/f0.png'], manifest))
      .toThrow(/assets-src entry/);
    expect(() => assertPackageEntries([...derivatives, 'assets/images/store/studio.webp'], manifest))
      .toThrow(/original in package/);
    expect(() => assertPackageEntries([...derivatives, derivatives[0]], manifest))
      .toThrow(/duplicate/);
    expect(() => assertPackageEntries(derivatives.slice(1), manifest))
      .toThrow(/derivative missing/);
  });
});

describe('zip round-trip', () => {
  it('builds a deterministic zip and re-reads its entries', () => {
    const files = [{ name: 'a.txt', data: Buffer.from('hello') },
      { name: 'b/c.txt', data: Buffer.from('world') }];
    const zip = buildZip(files);
    expect(buildZip(files).equals(zip)).toBe(true);
    expect(readZipEntries(zip)).toEqual(['a.txt', 'b/c.txt']);
    expect(crc32(Buffer.from('hello'))).toBe(0x3610a686);
  });
  it('rejects corrupt and non-zip payloads', () => {
    const zip = Buffer.from(buildZip([{ name: 'a.txt', data: Buffer.from('hello') }]));
    zip[zip.length - 30] ^= 0xff; // flip a payload/central byte region
    const payload = Buffer.from(buildZip([{ name: 'a.txt', data: Buffer.from('hello') }]));
    payload[35] ^= 0xff; // inside stored payload
    expect(() => readZipEntries(payload)).toThrow(/CRC/);
    expect(() => readZipEntries(Buffer.from('not a zip'))).toThrow(/no entries/);
    expect(zip.length).toBeGreaterThan(0);
  });
});

describe('packageTheme', () => {
  it('packs the theme, applies .distignore and injects all 34 derivatives', async () => {
    const { themeRoot, derivativesRoot, manifest, outPath } = await seedTree();
    const logs = [];
    const result = await packageTheme({
      themeRoot, derivativesRoot, manifest, outPath, log: (l) => logs.push(l),
    });
    expect(result.entries).toContain('style.css');
    expect(result.entries).toContain('assets/js/main.js');
    expect(result.entries).not.toContain('assets/js/main.js.map');
    expect(result.entries).not.toContain('.distignore');
    expect(result.entries.some((e) => e.includes('assets-src'))).toBe(false);
    expect(result.entries.filter((e) => e.endsWith('.webp'))).toHaveLength(34);
    expect(logs.join('\n')).toMatch(/0 served_original=false originals/);
    const verified = await verifyPackage({ zipPath: outPath, manifest });
    expect(verified.entries).toEqual(result.entries);
  });

  it('fails when a derivative was not built', async () => {
    const { themeRoot, derivativesRoot, manifest, outPath } = await seedTree({ withDerivatives: false });
    await expect(packageTheme({ themeRoot, derivativesRoot, manifest, outPath }))
      .rejects.toThrow(/derivative not built/);
  });

  it('fails without .distignore or without the /assets-src/ line', async () => {
    const a = await seedTree({ distignore: '*.map\n' });
    await expect(collectPackageFiles(a)).rejects.toThrow(/exact line \/assets-src\//);
    const b = await seedTree();
    const { rm } = await import('node:fs/promises');
    await rm(join(b.themeRoot, '.distignore'));
    await expect(collectPackageFiles(b)).rejects.toThrow(/\.distignore not found/);
  });

  it('fails when an original sits in the theme tree outside assets-src', async () => {
    const { themeRoot, derivativesRoot, manifest, outPath } = await seedTree();
    await mkdir(join(themeRoot, 'assets/images/store'), { recursive: true });
    await writeFile(join(themeRoot, 'assets/images/store/studio.webp'), 'original');
    await expect(packageTheme({ themeRoot, derivativesRoot, manifest, outPath }))
      .rejects.toThrow(/original in package/);
  });

  it('fails when a renamed original sits in the theme tree (content hash)', async () => {
    const { themeRoot, derivativesRoot, manifest, outPath } = await seedTree();
    await mkdir(join(themeRoot, 'assets/images'), { recursive: true });
    // Same bytes as original f3, innocent name and path:
    await writeFile(join(themeRoot, 'assets/images/hero-banner.webp'), 'original-bytes-f3');
    await expect(packageTheme({ themeRoot, derivativesRoot, manifest, outPath }))
      .rejects.toThrow(/renamed served_original=false original/);
  });

  it('fails when a derivative already sits in the theme tree', async () => {
    const { themeRoot, derivativesRoot, manifest, outPath } = await seedTree();
    await mkdir(join(themeRoot, 'assets/images/fallbacks'), { recursive: true });
    await writeFile(join(themeRoot, 'assets/images/fallbacks/f0-320.webp'), 'stale');
    await expect(packageTheme({ themeRoot, derivativesRoot, manifest, outPath }))
      .rejects.toThrow(/already in theme tree/);
  });
});

describe('main', () => {
  it('packages and verifies via CLI args, and reports failures as exit 1', async () => {
    const { root, themeRoot, derivativesRoot, manifest, outPath } = await seedTree();
    const manifestPath = join(root, 'manifest.json');
    await writeFile(manifestPath, JSON.stringify(manifest));
    const logs = [];
    const errors = [];
    const io = { log: (l) => logs.push(l), errorLog: (l) => errors.push(l) };
    expect(await main(['--theme-root', themeRoot, '--derivatives-root', derivativesRoot,
      '--manifest', manifestPath, '--out', outPath], io)).toBe(0);
    expect(await main(['--verify', outPath, '--manifest', manifestPath], io)).toBe(0);
    expect(await main(['--verify', join(root, 'missing.zip'), '--manifest', manifestPath], io)).toBe(1);
    expect(errors.join('\n')).toMatch(/FAIL/);
    expect((await readFile(outPath)).length).toBeGreaterThan(0);
  });
});
