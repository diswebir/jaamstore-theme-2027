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

// High #35: magazine archive & card guard featured post with instanceof \WP_Post.
const magArch = read('template-parts/magazine/archive.php');
const magCard = read('template-parts/magazine/card.php');
expect(
  magArch.includes('instanceof \\WP_Post') && magCard.includes('instanceof \\WP_Post'),
  'H35: magazine/archive.php and magazine/card.php guard WP_Post before dereferencing'
);

// High #36: product-card and special-offers guard wc_get_product/WC_AJAX and emit cart attrs only when $buy is true.
const pcPhp = read('template-parts/catalog/product-card.php');
const soPhp = read('template-parts/catalog/special-offers.php');
expect(
  pcPhp.includes("function_exists( 'wc_get_product' )") && pcPhp.includes("class_exists( 'WC_AJAX' )") && pcPhp.includes('$cart_attrs'),
  'H36: product-card.php guards WooCommerce calls and limits cart data attrs to buyable simple products'
);
expect(
  soPhp.includes("function_exists( 'wc_get_product' )") && soPhp.includes("class_exists( 'WC_AJAX' )") && soPhp.includes('$cart_attrs'),
  'H36: special-offers.php guards WooCommerce calls and limits cart data attrs to buyable simple products'
);

// High #37: single.php restricts iframe embeds to an HTTPS host allowlist with sandbox & referrerpolicy.
const singlePhp = read('single.php');
expect(
  singlePhp.includes('WP_HTML_Tag_Processor') && singlePhp.includes('sandbox') && singlePhp.includes('no-referrer'),
  'H37: single.php filters iframe embeds to allowlisted HTTPS hosts with sandbox and referrerpolicy'
);

// High #38: reset.css and base.min.css must not contain uncompiled Tailwind v4 --theme() syntax.
const resetCss = read('assets/css/reset.css');
const baseMin = read('assets/css/base.min.css');
expect(
  !resetCss.includes('--theme(') && !baseMin.includes('--theme('),
  'H38: reset.css and base.min.css have no invalid --theme() syntax'
);

// High #39: orders.css must not forcibly hide WooCommerce .show-password-input button.
const ordersCss = read('assets/css/orders.css');
expect(
  !/\.account-woo\s+\.show-password-input\s*\{\s*display:\s*none;?\s*\}/.test(ordersCss),
  'H39: orders.css does not override .account-woo .show-password-input with display: none'
);

console.log(`${checks} template/css regression checks passed`);
