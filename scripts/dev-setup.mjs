#!/usr/bin/env node
// Dev-clone setup (audit r3 SEO §5): the 34 WebP derivatives are build
// output. The governing contract (00/02 §3) keeps them out of git: they
// are built into repo-root assets/images/ (gitignored) and the release
// packager injects them into the package. That left a fresh clone / the
// symlinked test-WordPress theme with 404s on the §8 contract markup
// (assets/images/store/studio-1280.webp, fallbacks/hero-phones-*.webp).
//
// `npm run setup:dev` closes that without committing binaries:
//   1. builds the derivatives (scripts/build-image-derivatives.mjs,
//      pinned sharp, manifest hashes, LCP cap from README §7), then
//   2. copies them into the theme tree at the exact contract paths
//      wp-content/themes/jaamstore/assets/images/{store,fallbacks}/,
//      which .gitignore covers (fallbacks/ + store/studio-*.webp), so
//      `git status` stays clean and no binary is ever committed, and
//   3. asserts every contract path exists after the copy.
// The packager treats these dev copies as build output, not as a second
// source: collectPackageFiles() skips theme-tree copies of expected
// derivatives and injects the freshly built ones, so packaging from a
// dev clone produces the identical package (no duplicates).
import { copyFile, mkdir, readFile } from 'node:fs/promises';
import { existsSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { buildDerivatives, parseLcpCapBytes } from './build-image-derivatives.mjs';
import { expectedPackageAssets } from './package-theme.mjs';

export const THEME_ROOT = 'wp-content/themes/jaamstore';
export const DERIVATIVES_ROOT = 'assets/images';

/** §8 contract markup paths (01/02 §8 examples) that must resolve in dev. */
export const CONTRACT_PATHS = [
  'assets/images/store/studio-640.webp',
  'assets/images/store/studio-960.webp',
  'assets/images/store/studio-1280.webp',
  'assets/images/store/studio-1920.webp',
  'assets/images/fallbacks/hero-phones-320.webp',
  'assets/images/fallbacks/hero-phones-640.webp',
  'assets/images/fallbacks/hero-phones-960.webp',
];

export async function syncDerivativesToTheme({
  derivativesRoot = DERIVATIVES_ROOT,
  themeRoot = THEME_ROOT,
  manifest,
} = {}) {
  const { derivatives } = expectedPackageAssets(manifest);
  for (const rel of derivatives) {
    const from = join(derivativesRoot, rel.replace(/^assets\/images\//, ''));
    const to = join(themeRoot, rel);
    if (!existsSync(from)) {
      throw new Error(`derivative not built: ${from} (run npm run setup:dev)`);
    }
    await mkdir(dirname(to), { recursive: true });
    await copyFile(from, to);
  }
  const missing = CONTRACT_PATHS.filter((rel) => !existsSync(join(themeRoot, rel)));
  if (missing.length) {
    throw new Error(`contract paths still missing after dev sync: ${missing.join(', ')}`);
  }
  return { synced: derivatives.length, contractPaths: CONTRACT_PATHS.length };
}

export async function main(argv = process.argv.slice(2), {
  log = (line) => console.log(line),
  errorLog = (line) => console.error(line),
  buildImpl = null,
} = {}) {
  const opt = (name, dflt) => {
    const i = argv.indexOf(name);
    return i >= 0 ? argv[i + 1] : dflt;
  };
  try {
    const manifest = JSON.parse(await readFile(
      opt('--manifest', 'plan/00/assets-manifest.json'), 'utf8'));
    const derivativesRoot = opt('--derivatives-root', DERIVATIVES_ROOT);
    const themeRoot = opt('--theme-root', THEME_ROOT);
    if (!argv.includes('--skip-build')) {
      const cap = parseLcpCapBytes(await readFile('plan/README.md', 'utf8'));
      const build = buildImpl ?? buildDerivatives;
      await build({ outRoot: derivativesRoot, manifest, cap, log });
    }
    const { synced, contractPaths } = await syncDerivativesToTheme({
      derivativesRoot, themeRoot, manifest,
    });
    log(`dev setup: ${synced} derivatives synced into ${themeRoot}/assets/images/ `
      + `(gitignored, never committed); ${contractPaths} contract paths verified`);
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
