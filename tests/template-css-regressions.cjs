// Standalone regression checks for Template and CSS/RTL/A11y defects tracked in newbugs.md.
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const theme = path.join(__dirname, '../wp-content/themes/jaamstore');
const read = (rel) => fs.readFileSync(path.join(theme, rel), 'utf8');

let checks = 0;
const expect = (cond, msg) => {
  checks++;
  assert.ok(cond, `FAIL: ${msg}`);
};

// High #34: single-product.php validates $product instanceof \WC_Product before dereferencing.
const spPhp = read('woocommerce/single-product.php');
expect(
  spPhp.includes('instanceof \\WC_Product') && spPhp.includes('wc_get_product( get_the_ID() )'),
  'H34: single-product.php guards global $product with instanceof \\WC_Product'
);

console.log(`${checks} template/css regression checks passed`);
