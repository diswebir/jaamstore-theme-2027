#!/usr/bin/env node
// WooCommerce template @version gate (audit r4 WP-woo #2, plan 01/01
// §5.3): every theme override under woocommerce/ must carry an
// @version header exactly equal to the pinned WooCommerce 11.3.2
// template it overrides, so a Woo update that bumps a template
// version turns CI red instead of silently drifting. Pinned values
// were read from the installed WooCommerce 11.3.2 templates
// (archive-product.php 8.6.0, single-product.php 1.6.4). Adding a
// new override requires recording its pinned upstream version here
// in the same change; an unrecorded override fails closed.
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { dirname, join, relative } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

export const PINNED_WOO_TEMPLATE_VERSIONS = {
  'woocommerce/archive-product.php': '8.6.0',
  'woocommerce/single-product.php': '1.6.4',
  // Phase 6 doc 03 (builder C), read from WooCommerce 11.3.2.
  'woocommerce/cart/cart.php': '11.3.0',
  'woocommerce/cart/cart-empty.php': '7.0.1',
  'woocommerce/checkout/form-checkout.php': '9.4.0',
  'woocommerce/checkout/form-pay.php': '10.9.0',
  'woocommerce/checkout/thankyou.php': '11.2.0',
  'woocommerce/myaccount/my-account.php': '3.5.0',
  'woocommerce/myaccount/dashboard.php': '4.4.0',
  'woocommerce/myaccount/orders.php': '9.5.0',
  'woocommerce/myaccount/view-order.php': '10.6.0',
  'woocommerce/myaccount/downloads.php': '7.8.0',
  'woocommerce/myaccount/form-edit-account.php': '11.0.0',
  'woocommerce/myaccount/form-edit-address.php': '9.3.0',
  'woocommerce/myaccount/form-login.php': '9.9.0',
  'woocommerce/myaccount/form-lost-password.php': '9.2.0',
  'woocommerce/myaccount/payment-methods.php': '11.3.0',
  'woocommerce/myaccount/form-add-payment-method.php': '10.9.0',
};

export function parseTemplateVersion(source) {
  const match = source.match(/@version\s+([0-9][^\s*]*)/);
  return match ? match[1] : null;
}

function listPhpFiles(dir, root) {
  const out = [];
  for (const entry of readdirSync(dir, { withFileTypes: true })) {
    const full = join(dir, entry.name);
    if (entry.isDirectory()) out.push(...listPhpFiles(full, root));
    else if (entry.name.endsWith('.php')) {
      out.push(relative(root, full).split('\\').join('/'));
    }
  }
  return out;
}

/**
 * Compare every woocommerce/*.php override in the theme against the
 * pinned map. Returns a list of failure strings (empty = green):
 * missing pinned file, missing @version, unequal @version, or an
 * override with no pinned upstream version recorded.
 */
export function checkWooTemplateVersions(
  themeDir,
  pinned = PINNED_WOO_TEMPLATE_VERSIONS,
) {
  const failures = [];
  const wooDir = join(themeDir, 'woocommerce');
  const overrides = existsSync(wooDir)
    ? listPhpFiles(wooDir, themeDir)
    : [];
  for (const [rel, expected] of Object.entries(pinned)) {
    const full = join(themeDir, rel);
    if (!existsSync(full)) {
      failures.push(`${rel}: pinned override missing from theme`);
      continue;
    }
    const actual = parseTemplateVersion(readFileSync(full, 'utf8'));
    if (null === actual) {
      failures.push(`${rel}: @version header missing (pinned ${expected})`);
    } else if (actual !== expected) {
      failures.push(
        `${rel}: @version ${actual} != pinned WooCommerce 11.3.2 ${expected}`,
      );
    }
  }
  for (const rel of overrides) {
    if (!(rel in pinned)) {
      failures.push(
        `${rel}: override has no pinned upstream @version recorded `
        + 'in scripts/check-woo-template-versions.mjs',
      );
    }
  }
  return failures;
}

/**
 * CLI entry as an exported main() (fix round 4, QA thin-floor):
 * same stdout/stderr/exit contract, unit-testable in-process
 * like dev-setup's main instead of subprocess-only coverage.
 */
export function main(argv = process.argv.slice(2), {
  log = (line) => console.log(line),
  errorLog = (line) => console.error(line),
} = {}) {
  const themeDir = argv[0]
    ?? join(dirname(fileURLToPath(import.meta.url)), '..',
      'wp-content', 'themes', 'jaamstore');
  const failures = checkWooTemplateVersions(themeDir);
  if (failures.length) {
    errorLog('woo template @version check FAILED:');
    for (const failure of failures) errorLog(`- ${failure}`);
    return 1;
  }
  const summary = Object.entries(PINNED_WOO_TEMPLATE_VERSIONS)
    .map(([rel, version]) => `${rel} @version ${version}`)
    .join(', ');
  log(`woo template @version check green: ${summary}`);
  return 0;
}

const isMain = process.argv[1]
  && import.meta.url === pathToFileURL(process.argv[1]).href;
/* v8 ignore next 3 -- CLI entry guard; main() itself is unit-tested */
if (isMain) {
  process.exitCode = main();
}
