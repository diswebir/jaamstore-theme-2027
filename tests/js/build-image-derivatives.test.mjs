// Derivative builder unit tests (fix round 3): all widths are cap-asserted,
// nothing is written on failure, there is no refrence/ fallback, originals
// are hash-tied to the manifest, and sharp/libvips/libwebp pins all assert.
import { createHash } from 'node:crypto';
import { mkdtemp, mkdir, readdir, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';
import {
  ENCODER,
  assertEncoderVersions,
  buildDerivatives,
  main as derivativesMain,
  parseLcpCapBytes,
  planAssets,
} from '../../scripts/build-image-derivatives.mjs';
import {
  evaluateJsSummary,
  evaluatePhpClover,
  main as coverageMain,
  parseArgs,
} from '../../scripts/check-coverage.mjs';

const sha = (buf) => createHash('sha256').update(buf).digest('hex');

function manifestWith(assets) {
  return { assets };
}

function asset(path, bytes, widths) {
  return {
    path,
    sha256: sha(bytes),
    bytes: bytes.length,
    delivery: { served_original: false, derivative_widths: widths },
  };
}

// 11 assets: 10 fallbacks + studio, each with a tiny fake original.
function fullFixture(widths = [320, 640]) {
  const assets = [];
  const files = new Map();
  for (let i = 0; i < 10; i += 1) {
    const bytes = Buffer.from(`fallback-${i}`);
    assets.push(asset(`refrence/public/images/f${i}.png`, bytes, widths));
    files.set(`fallbacks/f${i}.png`, bytes);
  }
  const studio = Buffer.from('studio-original');
  assets.push(asset('refrence/public/store/studio.webp', studio, [640, 960]));
  files.set('store/studio.webp', studio);
  return { manifest: manifestWith(assets), files };
}

async function seedSrc(files) {
  const root = await mkdtemp(join(tmpdir(), 'jaam-derivatives-'));
  const srcRoot = join(root, 'assets-src');
  for (const [rel, bytes] of files) {
    await mkdir(join(srcRoot, rel, '..'), { recursive: true });
    await writeFile(join(srcRoot, rel), bytes);
  }
  return { root, srcRoot, outRoot: join(root, 'assets/images') };
}

// Fake sharp: derivative size = width * quality / 10, so the ladder and
// the cap interact predictably at every width.
function fakeSharp(originalWidth = 2000, sizeFn = (width, quality) => Math.round((Math.min(width, 640) * quality) / 10)) {
  return () => ({
    metadata: async () => ({ width: originalWidth }),
    resize: ({ width }) => ({
      webp: ({ quality }) => ({
        toBuffer: async () => Buffer.alloc(sizeFn(width, quality)),
      }),
    }),
  });
}

describe('parseLcpCapBytes', () => {
  it('parses the governing cap with Latin and Persian digits', () => {
    expect(parseLcpCapBytes('تصویر LCP هر مسیر ≤ 200KB')).toBe(200 * 1024);
    expect(parseLcpCapBytes('تصویر LCP هر مسیر ≤ ۲۰۰KB')).toBe(200 * 1024);
  });
  it('throws when the governing row is missing', () => {
    expect(() => parseLcpCapBytes('no budget here')).toThrow(/not found/);
  });
});

describe('assertEncoderVersions', () => {
  it('accepts the pinned sharp/libvips/libwebp triple', () => {
    expect(() => assertEncoderVersions({
      sharp: ENCODER.version, vips: ENCODER.libvips, webp: ENCODER.libwebp,
    })).not.toThrow();
  });
  it.each([
    [{ sharp: '0.0.0', vips: ENCODER.libvips, webp: ENCODER.libwebp }, /sharp/],
    [{ sharp: ENCODER.version, vips: '0.0.0', webp: ENCODER.libwebp }, /libvips/],
    [{ sharp: ENCODER.version, vips: ENCODER.libvips, webp: '0.0.0' }, /libwebp/],
    [{}, /sharp/],
  ])('rejects drift %o', (versions, pattern) => {
    expect(() => assertEncoderVersions(versions)).toThrow(pattern);
  });
});

describe('planAssets', () => {
  it('plans exactly the 11 served_original=false assets', () => {
    const { manifest } = fullFixture();
    manifest.assets.push({ path: 'x.webp', delivery: { served_original: true } });
    const planned = planAssets(manifest);
    expect(planned).toHaveLength(11);
    expect(planned.at(-1).group).toBe('store');
    expect(planned[0].group).toBe('fallbacks');
  });
  it('rejects a manifest without 11 derivative assets', () => {
    expect(() => planAssets(manifestWith([]))).toThrow(/expected 11/);
  });
});

describe('buildDerivatives', () => {
  it('builds every width and walks the ladder at small widths too', async () => {
    const { manifest, files } = fullFixture();
    const { srcRoot, outRoot } = await seedSrc(files);
    // cap 4000: width 640 at q82 = 5248 (over), q64 = 4096 (over), q58 = 3712 (ok)
    const rows = await buildDerivatives({
      srcRoot, outRoot, manifest, cap: 4000, sharpImpl: fakeSharp(),
    });
    expect(rows).toHaveLength(22);
    expect(rows.every((r) => !r.overCap && r.bytes <= 4000)).toBe(true);
    const small = rows.find((r) => r.width === 640 && r.original === 'f0.png');
    expect(small.quality).toBe(58);
    const written = await readdir(join(outRoot, 'fallbacks'));
    expect(written).toHaveLength(20);
  });

  it('fails and writes nothing when any width stays over cap at quality 58', async () => {
    const { manifest, files } = fullFixture();
    const { srcRoot, outRoot } = await seedSrc(files);
    await expect(buildDerivatives({
      srcRoot, outRoot, manifest, cap: 100, sharpImpl: fakeSharp(),
    })).rejects.toThrow(/nothing written/);
    await expect(readdir(outRoot)).rejects.toThrow();
  });

  it('has no refrence/ fallback: a missing original is a hard failure', async () => {
    const { manifest, files } = fullFixture();
    files.delete('fallbacks/f0.png');
    const { root, srcRoot, outRoot } = await seedSrc(files);
    // Even with the file present under a refrence-like tree it must fail.
    await mkdir(join(root, 'refrence/public/images'), { recursive: true });
    await writeFile(join(root, 'refrence/public/images/f0.png'), Buffer.from('fallback-0'));
    await expect(buildDerivatives({
      srcRoot, outRoot, manifest, cap: 100000, sharpImpl: fakeSharp(),
    })).rejects.toThrow(/no refrence\/ fallback/);
  });

  it('rejects an original whose sha256 differs from the manifest', async () => {
    const { manifest, files } = fullFixture();
    files.set('fallbacks/f0.png', Buffer.from('tampered'));
    const { srcRoot, outRoot } = await seedSrc(files);
    await expect(buildDerivatives({
      srcRoot, outRoot, manifest, cap: 100000, sharpImpl: fakeSharp(),
    })).rejects.toThrow(/sha256/);
  });

  it('rejects upscaling beyond the original width', async () => {
    const { manifest, files } = fullFixture();
    const { srcRoot, outRoot } = await seedSrc(files);
    await expect(buildDerivatives({
      srcRoot, outRoot, manifest, cap: 100000, sharpImpl: fakeSharp(500),
    })).rejects.toThrow(/upscale/);
  });
});

describe('check-coverage', () => {
  it('fails JS coverage on an empty denominator', () => {
    expect(evaluateJsSummary({ total: { lines: { total: 0, pct: 0 }, branches: { total: 0, pct: 0 } } }))
      .toHaveLength(2);
    expect(evaluateJsSummary({})).toHaveLength(1);
  });
  it('passes JS coverage at the governing thresholds and fails below', () => {
    const ok = { total: { lines: { total: 100, pct: 80 }, branches: { total: 50, pct: 70 } } };
    expect(evaluateJsSummary(ok)).toEqual([]);
    const low = { total: { lines: { total: 100, pct: 79 }, branches: { total: 50, pct: 69 } } };
    expect(evaluateJsSummary(low)).toHaveLength(2);
  });
  it('fails PHP coverage on an empty denominator', () => {
    const clover = '<coverage><project><metrics statements="0" coveredstatements="0" conditionals="0" coveredconditionals="0"/></project></coverage>';
    // Lines + branches denominators both empty (fix round 3: a
    // conditionals=0 report is red, not silently green).
    expect(evaluatePhpClover(clover)).toHaveLength(2);
    expect(evaluatePhpClover('<coverage/>')).toHaveLength(1);
  });
  it('passes PHP coverage at thresholds and fails below', () => {
    const ok = '<coverage><project><metrics statements="100" coveredstatements="90" conditionals="10" coveredconditionals="8"/></project></coverage>';
    expect(evaluatePhpClover(ok)).toEqual([]);
    const low = '<coverage><project><metrics statements="100" coveredstatements="50" conditionals="10" coveredconditionals="5"/></project></coverage>';
    expect(evaluatePhpClover(low)).toHaveLength(2);
  });
  it('parses --js/--php args', () => {
    expect(parseArgs(['--js', 'a.json', '--php', 'b.xml'])).toEqual({ js: 'a.json', php: 'b.xml' });
    expect(parseArgs([])).toEqual({});
  });

  it('main() exits 0 at thresholds, 1 below, 1 on empty denominator and 1 on usage', async () => {
    const ok = JSON.stringify({ total: { lines: { total: 100, pct: 90 }, branches: { total: 50, pct: 80 } } });
    const empty = JSON.stringify({ total: { lines: { total: 0, pct: 0 }, branches: { total: 0, pct: 0 } } });
    const cloverOk = '<coverage><project><metrics statements="100" coveredstatements="90" conditionals="10" coveredconditionals="8"/></project></coverage>';
    const files = { 'ok.json': ok, 'empty.json': empty, 'ok.xml': cloverOk };
    const io = {
      readFileImpl: async (p) => {
        if (!(p in files)) throw new Error(`ENOENT ${p}`);
        return files[p];
      },
      log: () => {},
      errorLog: () => {},
    };
    expect(await coverageMain(['--js', 'ok.json', '--php', 'ok.xml'], io)).toBe(0);
    expect(await coverageMain(['--js', 'empty.json'], io)).toBe(1);
    expect(await coverageMain(['--js', 'missing.json'], io)).toBe(1);
    expect(await coverageMain([], io)).toBe(1);
  });
});

describe('derivative builder main()', () => {
  it('builds from CLI args and reports encoder drift / missing files as exit 1', async () => {
    const { manifest, files } = fullFixture();
    const { root, srcRoot, outRoot } = await seedSrc(files);
    const readmePath = join(root, 'README.md');
    const manifestPath = join(root, 'manifest.json');
    await writeFile(readmePath, 'تصویر LCP هر مسیر ≤ 200KB');
    await writeFile(manifestPath, JSON.stringify(manifest));
    const sharpImpl = fakeSharp();
    sharpImpl.versions = { sharp: ENCODER.version, vips: ENCODER.libvips, webp: ENCODER.libwebp };
    const logs = [];
    const errors = [];
    const io = { sharpImpl, readmePath, log: (l) => logs.push(l), errorLog: (l) => errors.push(l) };
    expect(await derivativesMain(
      ['--src-root', srcRoot, '--out-root', outRoot, '--manifest', manifestPath], io)).toBe(0);
    expect(logs.join('\n')).toMatch(/lcpCapBytes/);
    const drifted = fakeSharp();
    drifted.versions = { sharp: '0.0.0', vips: ENCODER.libvips, webp: ENCODER.libwebp };
    expect(await derivativesMain(['--manifest', manifestPath],
      { ...io, sharpImpl: drifted })).toBe(1);
    expect(await derivativesMain(['--manifest', join(root, 'missing.json')], io)).toBe(1);
    expect(errors.join('\n')).toMatch(/FAIL/);
  });
});
