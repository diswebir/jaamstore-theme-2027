#!/usr/bin/env node
// Derivative builder for every manifest asset with served_original=false
// (00/01 §1 ADR: the 10 fallback originals + the 2090px studio hero).
// Encoder pin: sharp 0.35.6 (package-lock.json; libvips 8.18.8, libwebp
// 1.6.0 — all three asserted, fix round 3), WebP effort 6, metadata
// stripped (sharp default), no upscale.
// Quality ladder (manifest delivery.quality_ladder): start 82; if ANY
// derivative width (not only the largest/LCP width) exceeds the cap,
// retry 76/70/64/58 at the same width and record the chosen quality;
// still over at 58 = failure, never serve the original, never quality
// < 58. Nothing is written unless every derivative of every asset
// passes: an over-cap file never lands on disk (fix round 3).
// The LCP byte cap is NOT hardcoded here: it is parsed from the single
// governing budget table (plan/README.md §7, "تصویر LCP هر مسیر ≤ …KB").
// Originals live ONLY under assets-src/ (outside the shipped theme
// package) and their sha256 must equal the manifest hash. There is NO
// fallback to refrence/public/: a missing original is a hard failure
// (fix round 3), so "outside the package" is a checked fact, not a
// silent substitution. Only {stem}-{width}.webp derivatives are served
// from assets/images/… .
// Usage: node scripts/build-image-derivatives.mjs
//          [--src-root <dir with fallbacks/ and store/>]   (default assets-src)
//          [--out-root <dir>]                              (default assets/images)
//          [--manifest <assets-manifest.json>]
// Exit 1 on missing/hash-mismatched original, upscale, encoder drift,
// or cap breach at any width.
import { createHash } from 'node:crypto';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import { basename, dirname, extname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import sharp from 'sharp';

export const ENCODER = {
  name: 'sharp', version: '0.35.6', libvips: '8.18.8', libwebp: '1.6.0',
  format: 'webp', effort: 6, qualityLadder: [82, 76, 70, 64, 58],
};

const FA = '۰۱۲۳۴۵۶۷۸۹';
const fa2en = (s) => [...s].map((c) => (FA.includes(c) ? FA.indexOf(c) : c)).join('');

export function parseLcpCapBytes(readmeText) {
  const m = readmeText.match(/تصویر LCP هر مسیر ≤\s*([0-9۰-۹]+)\s*KB/);
  if (!m) throw new Error('LCP image cap not found in plan/README.md §7 (single source)');
  return Number(fa2en(m[1])) * 1024;
}

export function assertEncoderVersions(versions) {
  const checks = [
    ['sharp', versions?.sharp, ENCODER.version],
    ['libvips (vips)', versions?.vips, ENCODER.libvips],
    ['libwebp (webp)', versions?.webp, ENCODER.libwebp],
  ];
  for (const [name, got, want] of checks) {
    if (got !== want) {
      throw new Error(`${name} ${got} != pinned ${want} (npm ci from lockfile)`);
    }
  }
}

export function planAssets(manifest) {
  const originals = manifest.assets.filter((a) => a.delivery?.served_original === false);
  if (originals.length !== 11) {
    throw new Error(`expected 11 served_original=false assets (10 fallback + studio), manifest has ${originals.length}`);
  }
  return originals.map((asset) => {
    const file = basename(asset.path);
    return {
      asset,
      file,
      stem: basename(file, extname(file)),
      group: asset.path.includes('/store/') ? 'store' : 'fallbacks',
      widths: asset.delivery.derivative_widths,
    };
  });
}

export async function buildDerivatives({
  srcRoot = 'assets-src',
  outRoot = 'assets/images',
  manifest,
  cap,
  sharpImpl = sharp,
  log = () => {},
} = {}) {
  const planned = planAssets(manifest);
  const rows = [];
  const pendingWrites = [];
  const failures = [];
  for (const { asset, file, stem, group, widths } of planned) {
    const srcPath = join(srcRoot, group, file);
    let srcBytes;
    try {
      srcBytes = await readFile(srcPath);
    } catch {
      failures.push(`${file}: original not found at ${srcPath} (no refrence/ fallback)`);
      continue;
    }
    const digest = createHash('sha256').update(srcBytes).digest('hex');
    if (asset.sha256 && digest !== asset.sha256) {
      failures.push(`${file}: sha256 ${digest} != manifest ${asset.sha256}`);
      continue;
    }
    const meta = await sharpImpl(srcPath).metadata();
    for (const width of widths) {
      if (width > meta.width) {
        failures.push(`${file}: derivative ${width} would upscale original width ${meta.width}`);
        continue;
      }
      let chosen = null;
      for (const quality of ENCODER.qualityLadder) {
        const buf = await sharpImpl(srcPath)
          .resize({ width, withoutEnlargement: true })
          .webp({ quality, effort: ENCODER.effort })
          .toBuffer();
        chosen = { quality, bytes: buf.length, buf };
        if (buf.length <= cap) break;
      }
      const over = chosen.bytes > cap;
      const outPath = join(outRoot, group, `${stem}-${width}.webp`);
      rows.push({
        original: file, originalBytes: asset.bytes, width,
        derivative: outPath, bytes: chosen.bytes, quality: chosen.quality,
        overCap: over,
      });
      log(`${outPath}\t${chosen.bytes} bytes\tq${chosen.quality}${over ? `\tOVER cap ${cap}` : ''}`);
      if (over) {
        failures.push(`${file} width ${width}: ${chosen.bytes} bytes over cap ${cap} at quality ${chosen.quality}`);
      } else {
        pendingWrites.push({ outPath, buf: chosen.buf });
      }
    }
  }
  if (failures.length) {
    throw new Error(`derivative build failed, nothing written:\n${failures.join('\n')}`);
  }
  for (const { outPath, buf } of pendingWrites) {
    await mkdir(dirname(outPath), { recursive: true });
    await writeFile(outPath, buf);
  }
  return rows;
}

export async function main(argv = process.argv.slice(2), {
  sharpImpl = sharp,
  readmePath = 'plan/README.md',
  log = (line) => console.log(line),
  errorLog = (line) => console.error(line),
} = {}) {
  const opt = (name, dflt) => {
    const i = argv.indexOf(name);
    return i >= 0 ? argv[i + 1] : dflt;
  };
  try {
    assertEncoderVersions(sharpImpl.versions);
    const cap = parseLcpCapBytes(await readFile(readmePath, 'utf8'));
    const manifest = JSON.parse(
      await readFile(opt('--manifest', 'plan/00/assets-manifest.json'), 'utf8'));
    const rows = await buildDerivatives({
      srcRoot: opt('--src-root', 'assets-src'),
      outRoot: opt('--out-root', 'assets/images'),
      manifest,
      cap,
      sharpImpl,
      log,
    });
    log(JSON.stringify({ encoder: ENCODER, lcpCapBytes: cap, rows }, null, 1));
    return 0;
  } catch (e) {
    errorLog(`FAIL ${e.message}`);
    return 1;
  }
}

/* v8 ignore next 3 -- CLI entry guard; main() itself is unit-tested */
if (process.argv[1] === fileURLToPath(import.meta.url)) {
  process.exitCode = await main();
}
