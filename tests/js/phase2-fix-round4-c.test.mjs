// Phase 2 fix round 4, agent C (perf/QA/tooling):
//  - check:css-bundles is wired into the required CI job
//    (audit r4 QA: bundle drift was gated nowhere; removing
//    the step must turn this suite red).
//  - check-woo-template-versions CLI + edges (thin coverage
//    floor margin 71.05/70 in audit r4 QA): subprocess green
//    on the real theme, red with named failures on a drifted
//    temp theme, nested override discovery, missing pinned
//    file, parse edges.
//  - dev-setup main() build path via buildImpl seam + loud
//    failure path (floor margin 75.75/75): the build branch
//    and error branch were the uncovered lines.
import { describe, expect, it } from 'vitest';
import { spawnSync } from 'node:child_process';
import {
  existsSync, mkdirSync, mkdtempSync, readFileSync, writeFileSync,
} from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import {
  PINNED_WOO_TEMPLATE_VERSIONS, checkWooTemplateVersions,
  main as wooVersionsMain, parseTemplateVersion,
} from '../../scripts/check-woo-template-versions.mjs';
import { main as devSetupMain } from '../../scripts/dev-setup.mjs';
import { expectedPackageAssets } from '../../scripts/package-theme.mjs';

const root = process.cwd();
const theme = join(root, 'wp-content/themes/jaamstore');
const tmp = () => mkdtempSync(join(tmpdir(), 'jaam-r4c-'));
const manifest = JSON.parse(
  readFileSync(join(root, 'plan/00/assets-manifest.json'), 'utf8'));

describe('fix round 4 C: CI bundle-drift gate', () => {
  it('required job runs check:css-bundles after npm ci', () => {
    const workflow = readFileSync(
      join(root, '.github/workflows/plan-consistency.yml'), 'utf8');
    expect(workflow).toContain('npm run check:css-bundles');
    expect(workflow.indexOf('npm run check:css-bundles'))
      .toBeGreaterThan(workflow.indexOf('npm ci'));
    // The script the step runs really is the bundle checker.
    const pkg = JSON.parse(readFileSync(join(root, 'package.json'), 'utf8'));
    expect(pkg.scripts['check:css-bundles'])
      .toBe('node scripts/build-css-bundles.mjs --check');
  });
});

describe('fix round 4 C: woo template version gate edges', () => {
  it('parseTemplateVersion reads headers and rejects absence', () => {
    expect(parseTemplateVersion('<?php\n/**\n * @version 8.6.0\n */')).toBe('8.6.0');
    expect(parseTemplateVersion('@version 1.6.4-beta')).toBe('1.6.4-beta');
    expect(parseTemplateVersion('no header here')).toBeNull();
    expect(parseTemplateVersion('@version')).toBeNull();
  });

  it('missing pinned override and nested unrecorded override fail', () => {
    const dir = tmp();
    mkdirSync(join(dir, 'woocommerce/cart'), { recursive: true });
    writeFileSync(join(dir, 'woocommerce/cart/proceed-to-checkout-button.php'),
      '<?php // nested\n');
    const failures = checkWooTemplateVersions(dir);
    expect(failures.join('\n')).toContain(
      'woocommerce/archive-product.php: pinned override missing');
    expect(failures.join('\n')).toContain(
      'woocommerce/single-product.php: pinned override missing');
    expect(failures.join('\n')).toContain(
      'woocommerce/cart/proceed-to-checkout-button.php: override has no pinned upstream');
  });

  it('theme without a woocommerce dir still reports pinned missing', () => {
    const failures = checkWooTemplateVersions(tmp());
    expect(failures).toHaveLength(
      Object.keys(PINNED_WOO_TEMPLATE_VERSIONS).length);
  });

  it('CLI exits 0 green on the real theme, 1 red on drift', () => {
    const script = join(root, 'scripts/check-woo-template-versions.mjs');
    const green = spawnSync(process.execPath, [script], { encoding: 'utf8' });
    expect(green.status).toBe(0);
    expect(green.stdout).toContain('woo template @version check green');
    expect(green.stdout).toContain('archive-product.php @version 8.6.0');

    const dir = tmp();
    mkdirSync(join(dir, 'woocommerce'), { recursive: true });
    for (const rel of Object.keys(PINNED_WOO_TEMPLATE_VERSIONS)) {
      mkdirSync(join(dir, dirname(rel)), { recursive: true });
      writeFileSync(join(dir, rel), readFileSync(join(theme, rel), 'utf8'));
    }
    writeFileSync(join(dir, 'woocommerce/single-product.php'),
      readFileSync(join(theme, 'woocommerce/single-product.php'), 'utf8')
        .replace('@version 1.6.4', '@version 1.6.3'));
    const red = spawnSync(process.execPath, [script, dir], { encoding: 'utf8' });
    expect(red.status).toBe(1);
    expect(red.stderr).toContain('check FAILED');
    expect(red.stderr).toContain('1.6.3 != pinned WooCommerce 11.3.2 1.6.4');
  });

  it('main() in-process: default theme green, drifted theme 1', () => {
    const logs = [];
    const errors = [];
    const io = {
      log: (line) => logs.push(line),
      errorLog: (line) => errors.push(line),
    };
    expect(wooVersionsMain([], io)).toBe(0);
    expect(logs.join('\n')).toContain('@version check green');
    expect(wooVersionsMain([tmp()], io)).toBe(1);
    expect(errors.join('\n')).toContain('pinned override missing');
  });
});

describe('fix round 4 C: dev-setup main build + failure paths', () => {
  it('build path: buildImpl seeds derivatives, sync verifies contract', async () => {
    const dir = tmp();
    const derivativesRoot = join(dir, 'assets/images');
    const themeRoot = join(dir, 'theme');
    const logs = [];
    let buildArgs = null;
    const code = await devSetupMain(
      ['--derivatives-root', derivativesRoot, '--theme-root', themeRoot],
      {
        log: (line) => logs.push(line),
        errorLog: (line) => logs.push(line),
        buildImpl: async (args) => {
          buildArgs = args;
          for (const rel of expectedPackageAssets(args.manifest).derivatives) {
            const path = join(args.outRoot,
              rel.replace(/^assets\/images\//, ''));
            mkdirSync(dirname(path), { recursive: true });
            writeFileSync(path, 'webp-bytes');
          }
        },
      });
    expect(code).toBe(0);
    expect(buildArgs.outRoot).toBe(derivativesRoot);
    expect(buildArgs.cap).toBeGreaterThan(0);
    expect(logs.join('\n')).toContain('34 derivatives synced');
    expect(existsSync(join(themeRoot,
      'assets/images/store/studio-1280.webp'))).toBe(true);
  });

  it('missing manifest is a loud 1, never a silent green', async () => {
    const errors = [];
    const code = await devSetupMain(
      ['--skip-build', '--manifest', join(tmp(), 'nope.json')],
      { log: () => {}, errorLog: (line) => errors.push(line) });
    expect(code).toBe(1);
    expect(errors.join('\n')).toContain('FAIL');
  });

  it('build failure propagates as 1 with the reason', async () => {
    const errors = [];
    const code = await devSetupMain([], {
      log: () => {},
      errorLog: (line) => errors.push(line),
      buildImpl: async () => { throw new Error('sharp exploded'); },
    });
    expect(code).toBe(1);
    expect(errors.join('\n')).toContain('sharp exploded');
    // The real manifest was read for the default path.
    expect(manifest.assets.length).toBeGreaterThan(0);
  });
});
