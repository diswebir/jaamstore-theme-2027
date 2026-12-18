#!/usr/bin/env node
// Theme release packager (00/02 §3, fix round 4): the ONLY way a valid
// theme package is built. It applies the theme-root .distignore
// (wp-content/themes/jaamstore/.distignore, which must carry the
// `/assets-src/` line), injects the built WebP derivatives under
// assets/images/, writes a deterministic stored ZIP, then re-reads the
// ZIP it just wrote and asserts the entry list:
//   - zero entries under assets-src/ (originals never ship),
//   - zero served_original=false originals anywhere in the package
//     (studio.webp + the 10 fallback originals, by exact basename AND
//     by content sha256 from the manifest, so a renamed copy of an
//     original under any name/path is a hard failure too; 00/01),
//   - every expected derivative from the assets manifest present
//     (10 fallbacks x 3 widths + studio x 4 widths = 34 WebP files).
// A missing derivative, a leaked original, a duplicate entry, or a
// .distignore without the /assets-src/ line is a hard failure and no
// package is left behind. Hand-zipping outside this script does not
// produce a valid package (00/02 §3).
// Usage: node scripts/package-theme.mjs
//          [--theme-root wp-content/themes/jaamstore]
//          [--derivatives-root assets/images]
//          [--manifest plan/00/assets-manifest.json]
//          [--out dist/jaamstore-theme.zip]
//          [--verify <existing.zip>]   (assert an existing package only)
import { createHash } from 'node:crypto';
import { deflateRawSync, inflateRawSync } from 'node:zlib';
import { mkdir, readFile, readdir, rm, stat, writeFile } from 'node:fs/promises';
import { basename, dirname, extname, join, relative, sep } from 'node:path';
import { fileURLToPath } from 'node:url';
import { assertJsParses, minifyJsChecked } from './js-minify-measure.mjs';
import { checkAssetVersion } from './sync-asset-version.mjs';

export const REQUIRED_DISTIGNORE_LINE = '/assets-src/';

// Phase-1 fix-round-1 integration: runtime files the theme cannot work
// without must be in the release package, asserted by name — a missing
// classic cart/checkout template, TinyMCE table plugin, languages dir
// or any route CSS bundle (both font variants + bundle manifest) is a
// hard package failure, not a silent omission.
export const REQUIRED_PACKAGE_ENTRIES = [
  // Entry/template shells (audit r4 architect #6): deleting one must
  // turn the package red, not ship a theme WordPress cannot load.
  'style.css',
  'functions.php',
  'index.php',
  'woo-classic.php',
  'sidebar-shop.php',
  'woocommerce/archive-product.php',
  'woocommerce/single-product.php',
  'assets/js/main.js',
  'assets/js/tinymce-table.js',
  // Phase 2: classic options panel script; deleting it must turn
  // the package red, not ship a panel with dead controls.
  'assets/js/admin-panel.js',
  // Phase-2 fix round 4 (C): lazy price/picker/tools chunks the
  // panel dynamic-imports; deleting any must turn the package
  // red, not ship a panel whose shop/tools tabs dead-end.
  'assets/js/admin-price.js',
  'assets/js/admin-picker.js',
  'assets/js/admin-tools.js',
  'assets/js/admin-apply.js',
  // Fix round 2 (B) split entries: panel/metabox import shared;
  // deleting any must turn the package red.
  'assets/js/admin-shared.js',
  'assets/js/admin-metabox.js',
  // Fix-round-2 integration verify: every module the entries
  // import must be required by name — main.js imports ui/* and
  // timings.js, admin-panel.js imports timings-admin.js; deleting any
  // must turn the package red, not ship a dead module graph.
  'assets/js/timings.js',
  'assets/js/timings-admin.js',
  'assets/js/ui/modal.js',
  'assets/js/ui/toast.js',
  'assets/js/ui/bars.js',
  'languages/README.md',
  // Search delivers the shop bundle (Enqueue::bundlePath alias,
  // fix round 2 seo-perf §9): bundle-search* is byte-identical to
  // bundle-shop* and is excluded below, not required.
  ...['home', 'shop', 'compare', 'content', 'orders', 'base',
    'admin', 'editor'].flatMap((route) => [
    `assets/css/bundles/bundle-${route}.css`,
    `assets/css/bundles/bundle-${route}-nofont.css`,
  ]),
  'assets/css/bundles/bundle-manifest.json',
  // Phase-1 closure (ADR-029): the single Vazirmatn Variable woff2 +
  // its OFL license; deleting either must turn the package red, not
  // ship a theme whose @font-face/preload 404 or whose font license
  // text is missing.
  'assets/fonts/vazirmatn/vazirmatn-variable.woff2',
  'assets/fonts/vazirmatn/OFL.txt',
];

// CSS that must NOT ship (fix round 2, seo-perf §9): the duplicate
// search bundles (shop alias delivers the same bytes) and the
// source modules already concatenated into route bundles. Only
// fonts/tokens/editor-style source ships, for the ClassicMode
// editor fallback when the editor bundle is missing.
export const PACKAGE_EXCLUDED_CSS = [
  'assets/css/bundles/bundle-search.css',
  'assets/css/bundles/bundle-search-nofont.css',
  ...['admin-panel', 'compare', 'content', 'globals', 'navigation',
    'orders', 'reset', 'shop', 'storefront']
    .map((name) => `assets/css/${name}.css`),
];

// ---- .distignore -------------------------------------------------------
// Supported forms (one per line, # comments and blank lines ignored):
//   /assets-src/   anchored directory at the theme root
//   assets-src/    directory at any depth
//   *.map          basename glob (* and ? only)
//   /style.css.map anchored file
//   notes.txt      basename at any depth
export function parseDistignore(text) {
  const rules = [];
  for (const raw of text.split(/\r?\n/)) {
    const line = raw.trim();
    if (!line || line.startsWith('#')) continue;
    const anchored = line.startsWith('/');
    const body = anchored ? line.slice(1) : line;
    const dirOnly = body.endsWith('/');
    const pattern = dirOnly ? body.slice(0, -1) : body;
    if (!pattern) continue;
    rules.push({ raw: line, anchored, dirOnly, pattern });
  }
  return rules;
}

function globToRegExp(glob) {
  const escaped = glob.replace(/[.+^${}()|[\]\\]/g, '\\$&')
    .replace(/\*/g, '[^/]*').replace(/\?/g, '[^/]');
  return new RegExp(`^${escaped}$`);
}

export function isIgnored(relPath, isDir, rules) {
  const rel = relPath.split(sep).join('/');
  const parts = rel.split('/');
  for (const rule of rules) {
    if (rule.dirOnly && !isDir && !parts.slice(0, -1).length) continue;
    const re = globToRegExp(rule.pattern);
    if (rule.anchored) {
      // Anchored: match the full path, or (for a directory rule) any
      // path under the matched root directory.
      if (re.test(rel)) return true;
      if (rule.dirOnly && parts.length > 1 && re.test(parts[0])) return true;
      if (rule.pattern.includes('/') && rel.startsWith(`${rule.pattern}/`)) return true;
    } else if (rule.pattern.includes('/')) {
      if (re.test(rel) || rel.startsWith(`${rule.pattern}/`)) return true;
    } else {
      // Unanchored single segment: matches any path segment (a matched
      // directory segment excludes everything under it).
      const segments = rule.dirOnly ? parts.slice(0, -1).concat(isDir ? [parts.at(-1)] : []) : parts;
      if (segments.some((s) => re.test(s))) return true;
      if (isDir && re.test(parts.at(-1))) return true;
    }
  }
  return false;
}

// ---- manifest expectations ---------------------------------------------
export function expectedPackageAssets(manifest) {
  const originals = manifest.assets.filter((a) => a.delivery?.served_original === false);
  if (originals.length !== 11) {
    throw new Error(`expected 11 served_original=false assets (10 fallback + studio), manifest has ${originals.length}`);
  }
  const originalNames = [];
  const originalHashes = new Map();
  const derivatives = [];
  for (const asset of originals) {
    const file = basename(asset.path);
    originalNames.push(file);
    if (!/^[0-9a-f]{64}$/.test(asset.sha256 ?? '')) {
      throw new Error(`manifest original ${file} has no sha256; renamed-original hash assert cannot run`);
    }
    originalHashes.set(asset.sha256, file);
    const stem = basename(file, extname(file));
    const group = asset.path.includes('/store/') ? 'store' : 'fallbacks';
    for (const width of asset.delivery.derivative_widths) {
      derivatives.push(`assets/images/${group}/${stem}-${width}.webp`);
    }
  }
  return { originalNames, originalHashes, derivatives };
}

export function assertPackageContents(files, manifest) {
  // Content-hash layer (00/01, fix round 5): a renamed original is the
  // same bytes under a new name; name checks alone cannot see it.
  const { originalHashes } = expectedPackageAssets(manifest);
  const failures = [];
  for (const { name, data } of files) {
    const hash = createHash('sha256').update(data).digest('hex');
    if (originalHashes.has(hash)) {
      failures.push(`renamed served_original=false original in package: ${name} `
        + `(content sha256 of ${originalHashes.get(hash)})`);
    }
  }
  if (failures.length) {
    throw new Error(`package assertion failed:\n${failures.join('\n')}`);
  }
  return { hashed: files.length };
}

export function assertPackageEntries(entries, manifest) {
  const { originalNames, derivatives } = expectedPackageAssets(manifest);
  const failures = [];
  const seen = new Set();
  for (const entry of entries) {
    if (seen.has(entry)) failures.push(`duplicate package entry: ${entry}`);
    seen.add(entry);
    if (entry === 'assets-src' || entry.startsWith('assets-src/')
        || entry.includes('/assets-src/')) {
      failures.push(`assets-src entry in package: ${entry}`);
    }
    if (originalNames.includes(basename(entry))) {
      failures.push(`served_original=false original in package: ${entry}`);
    }
    if (PACKAGE_EXCLUDED_CSS.includes(entry)) {
      failures.push(`duplicate/source CSS in package: ${entry}`);
    }
  }
  for (const derivative of derivatives) {
    if (!seen.has(derivative)) failures.push(`derivative missing from package: ${derivative}`);
  }
  for (const required of REQUIRED_PACKAGE_ENTRIES) {
    if (!seen.has(required)) failures.push(`required runtime entry missing from package: ${required}`);
  }
  if (failures.length) {
    throw new Error(`package assertion failed:\n${failures.join('\n')}`);
  }
  return { entries: entries.length, derivatives: derivatives.length,
    required: REQUIRED_PACKAGE_ENTRIES.length };
}

// ---- deterministic stored ZIP (no external dependency) ------------------
const CRC_TABLE = (() => {
  const table = new Int32Array(256);
  for (let n = 0; n < 256; n += 1) {
    let c = n;
    for (let k = 0; k < 8; k += 1) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
    table[n] = c;
  }
  return table;
})();

export function crc32(buf) {
  let crc = 0xffffffff;
  for (const byte of buf) crc = CRC_TABLE[(crc ^ byte) & 0xff] ^ (crc >>> 8);
  return (crc ^ 0xffffffff) >>> 0;
}

// Fixed DOS timestamp (1980-01-01) so the same tree packs byte-identically.
const DOS_TIME = 0;
const DOS_DATE = 0x21; // 1980-01-01

export function buildZip(files) {
  // files: [{ name, data: Buffer }] — deflate (method 8) when it
  // shrinks the entry, stored (method 0) otherwise; UTF-8 names.
  // Fix round 2 (seo-perf §9): the stored-only package was 2.27MB
  // of mostly compressible text. zlib output is deterministic for
  // a pinned Node, so the same tree still packs byte-identically.
  const localParts = [];
  const centralParts = [];
  let offset = 0;
  for (const { name, data } of files) {
    const nameBuf = Buffer.from(name, 'utf8');
    const crc = crc32(data);
    const deflated = deflateRawSync(data, { level: 9 });
    const method = deflated.length < data.length ? 8 : 0;
    const payload = method === 8 ? deflated : data;
    const local = Buffer.alloc(30);
    local.writeUInt32LE(0x04034b50, 0);
    local.writeUInt16LE(20, 4); // version needed
    local.writeUInt16LE(0x800, 6); // UTF-8 filename flag
    local.writeUInt16LE(method, 8);
    local.writeUInt16LE(DOS_TIME, 10);
    local.writeUInt16LE(DOS_DATE, 12);
    local.writeUInt32LE(crc, 14);
    local.writeUInt32LE(payload.length, 18); // compressed size
    local.writeUInt32LE(data.length, 22); // uncompressed size
    local.writeUInt16LE(nameBuf.length, 26);
    local.writeUInt16LE(0, 28); // extra length
    localParts.push(local, nameBuf, payload);

    const central = Buffer.alloc(46);
    central.writeUInt32LE(0x02014b50, 0);
    central.writeUInt16LE(20, 4); // version made by
    central.writeUInt16LE(20, 6); // version needed
    central.writeUInt16LE(0x800, 8);
    central.writeUInt16LE(method, 10);
    central.writeUInt16LE(DOS_TIME, 12);
    central.writeUInt16LE(DOS_DATE, 14);
    central.writeUInt32LE(crc, 16);
    central.writeUInt32LE(payload.length, 20);
    central.writeUInt32LE(data.length, 24);
    central.writeUInt16LE(nameBuf.length, 28);
    central.writeUInt32LE(offset, 42);
    centralParts.push(central, nameBuf);
    offset += local.length + nameBuf.length + payload.length;
  }
  const centralSize = centralParts.reduce((n, b) => n + b.length, 0);
  const end = Buffer.alloc(22);
  end.writeUInt32LE(0x06054b50, 0);
  end.writeUInt16LE(files.length, 8);
  end.writeUInt16LE(files.length, 10);
  end.writeUInt32LE(centralSize, 12);
  end.writeUInt32LE(offset, 16);
  return Buffer.concat([...localParts, ...centralParts, end]);
}

export function readZipFiles(buf) {
  // Walk local file headers; verify each payload's CRC (after
  // inflating method-8 entries; method-0 packages built before
  // fix round 2 still verify) so a truncated or hand-edited
  // package cannot pass the entry assertion.
  const entries = [];
  let pos = 0;
  while (pos + 30 <= buf.length && buf.readUInt32LE(pos) === 0x04034b50) {
    const method = buf.readUInt16LE(pos + 8);
    const crc = buf.readUInt32LE(pos + 14);
    const size = buf.readUInt32LE(pos + 18); // compressed size
    const rawSize = buf.readUInt32LE(pos + 22);
    const nameLen = buf.readUInt16LE(pos + 26);
    const extraLen = buf.readUInt16LE(pos + 28);
    const name = buf.toString('utf8', pos + 30, pos + 30 + nameLen);
    const dataStart = pos + 30 + nameLen + extraLen;
    const payload = buf.subarray(dataStart, dataStart + size);
    if (payload.length !== size) {
      throw new Error(`package entry ${name}: CRC/size mismatch (corrupt package)`);
    }
    let data;
    if (method === 0) {
      data = payload;
    } else if (method === 8) {
      try {
        data = inflateRawSync(payload);
      } catch {
        throw new Error(`package entry ${name}: CRC/size mismatch (corrupt package)`);
      }
    } else {
      throw new Error(`package entry ${name}: unsupported compression method ${method}`);
    }
    if (data.length !== rawSize || crc32(data) !== crc) {
      throw new Error(`package entry ${name}: CRC/size mismatch (corrupt package)`);
    }
    entries.push({ name, data: Buffer.from(data) });
    pos = dataStart + size;
  }
  if (!entries.length) throw new Error('package has no entries (not a zip built by package-theme.mjs)');
  return entries;
}

export function readZipEntries(buf) {
  return readZipFiles(buf).map((f) => f.name);
}

// ---- collect + pack ------------------------------------------------------
async function walk(root, rules, base = root, out = []) {
  const dirents = await readdir(root, { withFileTypes: true });
  for (const dirent of dirents.sort((a, b) => a.name.localeCompare(b.name))) {
    const abs = join(root, dirent.name);
    const rel = relative(base, abs);
    if (dirent.isSymbolicLink()) {
      throw new Error(`symlink in theme tree is not packable: ${rel}`);
    }
    if (dirent.isDirectory()) {
      if (!isIgnored(rel, true, rules)) await walk(abs, rules, base, out);
    } else if (dirent.isFile()) {
      if (rel === '.distignore') continue; // build config, not shipped
      if (!isIgnored(rel, false, rules)) out.push({ name: rel.split(sep).join('/'), abs });
    }
  }
  return out;
}

export async function collectPackageFiles({ themeRoot, derivativesRoot, manifest }) {
  const distignorePath = join(themeRoot, '.distignore');
  let distignoreText;
  try {
    distignoreText = await readFile(distignorePath, 'utf8');
  } catch {
    throw new Error(`.distignore not found at ${distignorePath} (00/02 §3 mechanism)`);
  }
  const rules = parseDistignore(distignoreText);
  if (!rules.some((r) => r.raw === REQUIRED_DISTIGNORE_LINE)) {
    throw new Error(`.distignore must carry the exact line ${REQUIRED_DISTIGNORE_LINE} (00/02 §3)`);
  }
  const themeFiles = await walk(themeRoot, rules);
  const { derivatives } = expectedPackageAssets(manifest);
  const derivativeSet = new Set(derivatives);
  const files = [];
  for (const { name, abs } of themeFiles) {
    // Dev-clone copies of derivatives (npm run setup:dev, gitignored)
    // are build output sitting in the theme tree so contract markup
    // resolves in dev; they are never a second source — the freshly
    // built derivative injected below is the only packaged copy, so a
    // dev clone packages identically to a clean clone (no duplicates).
    if (derivativeSet.has(name)) continue;
    // Duplicate search bundles + bundled source CSS never ship.
    if (PACKAGE_EXCLUDED_CSS.includes(name)) continue;
    let data = await readFile(abs);
    // Shipped JS is minified (audit r3 SEO §3; conservative transform,
    // see scripts/js-minify-measure.mjs). Source stays readable in dev.
    // Parse gate (audit r4 architect #2): every minified file must
    // parse under node --check before it enters the package — corrupt
    // JS fails the build loudly, never ships silently.
    if (name.startsWith('assets/js/') && name.endsWith('.js')) {
      data = Buffer.from(minifyJsChecked(data.toString('utf8'), name));
    }
    files.push({ name, data });
  }
  for (const derivative of derivatives) {
    const rel = derivative.replace(/^assets\/images\//, '');
    const abs = join(derivativesRoot, rel);
    let data;
    try {
      data = await readFile(abs);
    } catch {
      throw new Error(`derivative not built: ${abs} (run scripts/build-image-derivatives.mjs first)`);
    }
    files.push({ name: derivative, data });
  }
  files.sort((a, b) => a.name.localeCompare(b.name));
  return files;
}

/**
 * Packaged-version consistency: style.css Version, Enqueue
 * ASSET_VERSION and every main.js ?ver= inside the ZIP must agree.
 * (Freshness against source content is checked pre-pack by
 * checkAssetVersion; packaged JS is minified, so its content hash
 * intentionally differs from the source graph hash.)
 */
export function assertPackageVersionConsistent(files) {
  const byName = new Map(files.map((f) => [f.name, f.data.toString('utf8')]));
  const style = byName.get('style.css');
  const enqueue = byName.get('inc/Setup/Enqueue.php');
  const mainJs = byName.get('assets/js/main.js');
  if (!style || !enqueue || !mainJs) {
    throw new Error('package version check: style.css, inc/Setup/Enqueue.php '
      + 'and assets/js/main.js must all be present');
  }
  const version = style.match(/^Version:\s*(\S+)/m)?.[1];
  if (!version) throw new Error('package version check: style.css Version header missing');
  const enqueueVersion = enqueue.match(/ASSET_VERSION = '([^']+)'/)?.[1];
  if (enqueueVersion !== version) {
    throw new Error(`package version mismatch: style.css ${version} `
      + `!= Enqueue.php ${enqueueVersion || '(missing)'}`);
  }
  for (const m of mainJs.matchAll(/\?ver=([^'")\s]+)/g)) {
    if (m[1] !== version) {
      throw new Error(`package version mismatch: main.js ?ver=${m[1]} != ${version}`);
    }
  }
  return { version };
}

/** Every shipped JS file in a package must parse (verify gate). */
export function assertPackageJsParses(files) {
  let checked = 0;
  for (const { name, data } of files) {
    if (name.startsWith('assets/js/') && name.endsWith('.js')) {
      assertJsParses(data.toString('utf8'), name);
      checked++;
    }
  }
  return { checked };
}

export async function packageTheme({
  themeRoot = 'wp-content/themes/jaamstore',
  derivativesRoot = 'assets/images',
  manifest,
  outPath = 'dist/jaamstore-theme.zip',
  log = () => {},
} = {}) {
  // Stale-version refusal (audit r4 QA/SEO): packaging a tree whose
  // ?ver= does not match its JS graph content (+ minifier) would ship
  // stale cached modules to returning visitors. Fail before zipping.
  const { current, version } = await checkAssetVersion(themeRoot);
  if (current !== version) {
    throw new Error(`stale asset version ${current} != content version ${version} `
      + '(run npm run sync:version before packaging)');
  }
  const files = await collectPackageFiles({ themeRoot, derivativesRoot, manifest });
  assertPackageEntries(files.map((f) => f.name), manifest);
  assertPackageContents(files, manifest);
  const zip = buildZip(files);
  await mkdir(dirname(outPath), { recursive: true });
  await writeFile(outPath, zip);
  try {
    // Assert what actually landed on disk, not only what we meant to write.
    const zipFiles = readZipFiles(await readFile(outPath));
    const entries = zipFiles.map((f) => f.name);
    const summary = assertPackageEntries(entries, manifest);
    assertPackageContents(zipFiles, manifest);
    assertPackageVersionConsistent(zipFiles);
    assertPackageJsParses(zipFiles);
    log(`package ${outPath}: ${summary.entries} entries, ${summary.derivatives} derivatives, ${summary.required} required runtime entries, `
      + '0 assets-src entries, 0 served_original=false originals (name + content sha256)');
    return { outPath, entries, bytes: zip.length };
  } catch (e) {
    await rm(outPath, { force: true });
    throw e;
  }
}

export async function verifyPackage({ zipPath, manifest, log = () => {} }) {
  const info = await stat(zipPath);
  const zipFiles = readZipFiles(await readFile(zipPath));
  const entries = zipFiles.map((f) => f.name);
  const summary = assertPackageEntries(entries, manifest);
  assertPackageContents(zipFiles, manifest);
  assertPackageVersionConsistent(zipFiles);
  assertPackageJsParses(zipFiles);
  log(`verify ${zipPath} (${info.size} bytes): ${summary.entries} entries, `
    + `${summary.derivatives} derivatives, 0 assets-src, 0 originals`);
  return { entries };
}

export async function main(argv = process.argv.slice(2), {
  log = (line) => console.log(line),
  errorLog = (line) => console.error(line),
} = {}) {
  const opt = (name, dflt) => {
    const i = argv.indexOf(name);
    return i >= 0 ? argv[i + 1] : dflt;
  };
  try {
    const manifest = JSON.parse(
      await readFile(opt('--manifest', 'plan/00/assets-manifest.json'), 'utf8'));
    const verify = opt('--verify', null);
    if (verify) {
      await verifyPackage({ zipPath: verify, manifest, log });
    } else {
      await packageTheme({
        themeRoot: opt('--theme-root', 'wp-content/themes/jaamstore'),
        derivativesRoot: opt('--derivatives-root', 'assets/images'),
        manifest,
        outPath: opt('--out', 'dist/jaamstore-theme.zip'),
        log,
      });
    }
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
