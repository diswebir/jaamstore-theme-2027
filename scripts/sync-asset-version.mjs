#!/usr/bin/env node
// Content-tied asset version (audit r3 SEO §3): ASSET_VERSION stayed
// 1.0.0 while the JS changed in fix round 2, so a returning visitor
// could keep stale cached modules behind an unchanged ?ver= URL (CSS
// already cache-busts by filemtime; module imports cannot, because the
// import specifier and the modulepreload URL must carry the identical
// version string).
//
// This script derives the version from content: sha256 over the shipped
// front JS graph (main.js + its static imports, in sorted path order,
// with the ?ver= values normalised out so the hash is not self-
// referential), truncated to 8 hex chars, appended to the semver base:
//   1.0.0 -> 1.0.0+<hash8>   (build metadata; WP treats it as a string)
// and writes that one value to every place that must agree:
//   - style.css            Version: header
//   - inc/Setup/Enqueue.php  ASSET_VERSION const
//   - EVERY file in the derived JS graph: every ?ver= import
//     specifier (phase-6 fix round 1 item 6: compare modules
//     carried stale ?ver= values the old main.js-only rewrite
//     never touched, so returning visitors kept cached code
//     and timings.js downloaded twice under two URLs)
// Run it in the same change as any front-JS edit: `npm run sync:version`.
// `--check` exits 1 when the tree version does not match the content
// hash; it is gated in the required CI job and the packager refuses a
// stale version (audit r4 QA/SEO/architect).
//
// Fix round 4: the graph is DERIVED, not hardcoded (audit r4 architect
// #8 / SEO #4). Seeds are the entry (assets/js/main.js) plus every
// Enqueue::MODULE_PRELOAD path parsed out of Enqueue.php; from each
// seed the static relative imports are followed recursively, so a new
// entry/import in phases 4-6 enters the hash automatically instead of
// silently shipping behind a stale ?ver=. The minifier source
// (scripts/js-minify-measure.mjs) is hashed too: changing the
// minifier changes the delivered bytes, so it must change the version.
import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { readFile, writeFile } from 'node:fs/promises';
import { dirname, join, posix } from 'node:path';
import { fileURLToPath } from 'node:url';

export const THEME_ROOT = 'wp-content/themes/jaamstore';
export const ENTRY_JS = 'assets/js/main.js';
export const MINIFIER_REL = 'scripts/js-minify-measure.mjs';
const scriptDir = dirname(fileURLToPath(import.meta.url));

/** Enqueue::MODULE_PRELOAD paths, parsed from the PHP source. */
export function parseModulePreload(enqueuePhp) {
  const block = enqueuePhp.match(/MODULE_PRELOAD\s*=\s*\[([\s\S]*?)\];/);
  if (!block) throw new Error('Enqueue.php MODULE_PRELOAD const not found');
  return [...block[1].matchAll(/'([^']+\.js)'/g)].map((m) => m[1]);
}

/** Enqueue::MODULE_ENTRIES paths (phase 5 route entries), parsed. */
export function parseModuleEntries(enqueuePhp) {
  const block = enqueuePhp.match(/MODULE_ENTRIES\s*=\s*\[([\s\S]*?)\];/);
  if (!block) throw new Error('Enqueue.php MODULE_ENTRIES const not found');
  return [...block[1].matchAll(/'([^']+\.js)'/g)].map((m) => m[1]);
}

/** Static relative imports of one module, resolved theme-relative. */
export function parseStaticImports(source, fromRel) {
  const out = [];
  // Static + dynamic imports: dynamic modules are delivered
  // (minified) too, so the manifest/budget graph must carry
  // them or Enqueue charges raw gzip and route entries drop.
  const re = /(?:^|\n)\s*(?:import|export)\s+(?:[^'";]*?\sfrom\s*)?['"](\.[^'"]+)['"]|\bimport\s*\(\s*['"](\.[^'"]+)['"]\s*\)/g;
  for (const m of source.matchAll(re)) {
    const spec = (m[1] || m[2]).split(/[?#]/)[0];
    out.push(posix.normalize(posix.join(posix.dirname(fromRel), spec)));
  }
  return out;
}

/**
 * Derive the shipped front JS graph for a theme root.
 * readRel(rel) -> Promise<string> (theme-relative path).
 * Returns sorted theme-relative paths, entry included.
 */
export async function deriveJsGraph(themeRoot, readRel) {
  const read = readRel || ((rel) => readFile(join(themeRoot, rel), 'utf8'));
  const enqueuePhp = await read('inc/Setup/Enqueue.php');
  const seeds = [ENTRY_JS, ...parseModulePreload(enqueuePhp),
    ...parseModuleEntries(enqueuePhp)];
  const seen = new Set();
  const queue = [...seeds];
  while (queue.length) {
    const rel = queue.shift();
    if (seen.has(rel)) continue;
    seen.add(rel);
    const source = await read(rel);
    for (const dep of parseStaticImports(source, rel)) {
      if (!seen.has(dep)) queue.push(dep);
    }
  }
  return [...seen].sort();
}

function deriveJsGraphSync(themeRootAbs) {
  const read = (rel) => readFileSync(join(themeRootAbs, rel), 'utf8');
  const seeds = [ENTRY_JS, ...parseModulePreload(read('inc/Setup/Enqueue.php')),
    ...parseModuleEntries(read('inc/Setup/Enqueue.php'))];
  const seen = new Set();
  const queue = [...seeds];
  while (queue.length) {
    const rel = queue.shift();
    if (seen.has(rel)) continue;
    seen.add(rel);
    for (const dep of parseStaticImports(read(rel), rel)) {
      if (!seen.has(dep)) queue.push(dep);
    }
  }
  return [...seen].sort();
}

// Back-compat export for existing consumers/tests: derived at load
// from the real theme tree next to this script (never a hardcoded
// list). measureGraph()/main() derive per-root explicitly.
export const JS_GRAPH = (() => {
  try {
    return deriveJsGraphSync(join(scriptDir, '..', THEME_ROOT));
  } catch {
    return [];
  }
})();

export function contentVersion(baseVersion, graphTexts) {
  const hash = createHash('sha256');
  for (const [path, text] of graphTexts) {
    hash.update(path);
    hash.update('\0');
    // Normalise the version being replaced out of the hashed bytes.
    hash.update(text.replace(/\?ver=[^'")\s]+/g, '?ver='));
    hash.update('\0');
  }
  const base = String(baseVersion).split('+')[0];
  return `${base}+${hash.digest('hex').slice(0, 8)}`;
}

export function applyVersion(
  { styleCss, enqueuePhp, mainJs, graphTexts = [] }, version) {
  const nextStyle = styleCss.replace(/^Version:\s*\S+/m, `Version: ${version}`);
  const nextEnqueue = enqueuePhp.replace(
    /public const ASSET_VERSION = '[^']+';/,
    `public const ASSET_VERSION = '${version}';`);
  const nextMain = mainJs.replace(/\?ver=[^'")\s]+/g, `?ver=${version}`);
  const nextGraph = graphTexts.map(([rel, text]) => [
    rel, text.replace(/\?ver=[^'")\s]+/g, `?ver=${version}`)]);
  if (nextStyle === styleCss && !styleCss.includes(`Version: ${version}`)) {
    throw new Error('style.css Version header not found');
  }
  if (!nextEnqueue.includes(`ASSET_VERSION = '${version}'`)) {
    throw new Error('Enqueue.php ASSET_VERSION const not found');
  }
  return { styleCss: nextStyle, enqueuePhp: nextEnqueue,
    mainJs: nextMain, graphTexts: nextGraph };
}

/**
 * Read the tree and compute { current, version, graph } without
 * writing. Throws (loudly) on any missing marker/file. The packager
 * gates on this so a stale version can never ship.
 */
export async function checkAssetVersion(
  themeRoot = THEME_ROOT, { allowStaleGraphVers = false } = {}) {
  const [styleCss, enqueuePhp, mainJs] = await Promise.all([
    readFile(join(themeRoot, 'style.css'), 'utf8'),
    readFile(join(themeRoot, 'inc/Setup/Enqueue.php'), 'utf8'),
    readFile(join(themeRoot, ENTRY_JS), 'utf8'),
  ]);
  const current = styleCss.match(/^Version:\s*(\S+)/m)?.[1];
  if (!current) throw new Error('style.css Version header not found');
  const enqueueVersion = enqueuePhp.match(/ASSET_VERSION = '([^']+)'/)?.[1];
  if (!enqueueVersion) throw new Error('Enqueue.php ASSET_VERSION const not found');
  if (enqueueVersion !== current) {
    throw new Error(`asset version mismatch: style.css ${current} `
      + `!= Enqueue.php ${enqueueVersion} (run npm run sync:version)`);
  }
  const graph = await deriveJsGraph(themeRoot);
  const graphTexts = [];
  for (const rel of graph) {
    graphTexts.push([rel, await readFile(join(themeRoot, rel), 'utf8')]);
  }
  for (const [rel, text] of graphTexts) {
    for (const m of text.matchAll(/\?ver=([^'")\s]+)/g)) {
      if (m[1] !== current && !allowStaleGraphVers) {
        throw new Error(`asset version mismatch: ${rel} `
          + `?ver=${m[1]} != ${current} (run npm run sync:version)`);
      }
    }
  }
  // Delivered bytes also depend on the minifier (packager transform).
  graphTexts.push([MINIFIER_REL,
    await readFile(join(scriptDir, 'js-minify-measure.mjs'), 'utf8')]);
  const version = contentVersion(current, graphTexts);
  return { current, version, graph, styleCss, enqueuePhp,
    mainJs, graphTexts };
}

export async function main(argv = process.argv.slice(2), {
  themeRoot = THEME_ROOT,
  log = (line) => console.log(line),
  errorLog = (line) => console.error(line),
} = {}) {
  try {
    const { current, version, graph, styleCss, enqueuePhp,
      mainJs, graphTexts } = await checkAssetVersion(themeRoot,
      // Sync rewrites stale graph ?ver= values; --check and
      // the packager stay strict.
      { allowStaleGraphVers: !argv.includes('--check') });
    if (argv.includes('--check')) {
      if (current !== version) {
        errorLog(`FAIL asset version ${current} != content version ${version} `
          + '(run npm run sync:version)');
        return 1;
      }
      log(`asset version ${version} matches JS graph content `
        + `(${graph.length} derived files + minifier)`);
      return 0;
    }
    const next = applyVersion(
      { styleCss, enqueuePhp, mainJs, graphTexts }, version);
    await writeFile(join(themeRoot, 'style.css'), next.styleCss);
    await writeFile(join(themeRoot, 'inc/Setup/Enqueue.php'), next.enqueuePhp);
    for (const [rel, text] of next.graphTexts) {
      if (rel === MINIFIER_REL) continue; // hashed, not shipped
      await writeFile(join(themeRoot, rel), text);
    }
    log(`asset version ${current} -> ${version} `
      + `(style.css, Enqueue.php, ${graph.length} graph files)`);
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
