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
  pcPhp.includes("function_exists( 'wc_get_product' )") && pcPhp.includes("class_exists( 'WC_AJAX' )") && pcPhp.includes('$cart_attrs') && pcPhp.includes(": sprintf( ' data-product_id=\"%d\"', (int) \$product->get_id() );"),
  'H36: product-card.php guards WooCommerce calls, limits cart-api to buyable simple products, and retains data-product_id for inquiry cards'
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

// High #40: focus indicators on light surfaces must achieve >= 3:1 contrast (#936d00 instead of #ffda20/#d8b300/#eab308).
const smsAuthCss = read('assets/css/sms-auth.css');
const shopCss = read('assets/css/shop.css');
expect(
  smsAuthCss.includes('border-color: #936d00') && !/\.is-island\s+\.jo-input:focus\s*\{[^}]*var\(--jo-gold\)/.test(smsAuthCss),
  'H40: sms-auth.css light focus rings use #936d00 (>=3:1 contrast)'
);
expect(
  !ordersCss.includes('border-color: #d8b300;') && !ordersCss.includes('border-color:#d8b300;'),
  'H40: orders.css focus borders use #936d00 instead of low-contrast #d8b300'
);
expect(
  !shopCss.includes('.qty:focus-visible{outline:2px solid var(--yellow);'),
  'H40: shop.css quantity focus-visible outline uses #936d00 (>=3:1 contrast)'
);

// High #41: static JaamLalezar font must declare single weight 400 (not 400 900).
const fontsCss = read('assets/css/fonts.css');
expect(
  fontsCss.includes('font-family: JaamLalezar; font-display: swap; font-weight: 400;'),
  'H41: fonts.css declares JaamLalezar as static font-weight: 400'
);

// Medium #31 (templates): customer.php & otp-login.php widen maxlength for formatted paste (mobile 20, national code 14).
const custPhp = read('template-parts/service/customer.php');
const otpPhp = read('template-parts/auth/otp-login.php');
expect(
  custPhp.includes('name="national_code" maxlength="14"') && custPhp.includes('name="mobile" maxlength="20"') && otpPhp.includes('maxlength="20"') && otpPhp.includes('name="national_code" inputmode="numeric" dir="ltr" maxlength="14"'),
  'M31: customer.php and otp-login.php widen maxlength for pasted phone/national-code formatting'
);

// Medium #32: shared Shell::tel_href() normalizes Persian digits/punctuation across templates, and empty/'/' paths are not excluded.
const shellPhp = read('inc/Navigation/Shell.php');
const fsPhp = read('inc/UI/FooterSupport.php');
const contactPhp = read('template-parts/service/contact.php');
const channelsPhp = read('template-parts/service/channels.php');
const dmmPhp = read('inc/Navigation/DefaultMegaMenu.php');
const psPhp = read('template-parts/ui/product-summary.php');
const svcPagePhp = read('template-parts/service/page.php');
expect(
  shellPhp.includes('function tel_href(') && shellPhp.includes("'' !== \$blog_path && '/' !== \$blog_path") && fsPhp.includes('Shell::tel_href(') && contactPhp.includes('Shell::tel_href(') && channelsPhp.includes('Shell::tel_href(') && dmmPhp.includes('Shell::tel_href(') && psPhp.includes('Shell::tel_href(') && svcPagePhp.includes('Shell::tel_href('),
  'M32: all tel: links use Shell::tel_href() and Shell skips empty or root blog/contact path exclusions'
);

// Medium #33: terms.php uses the_content + entity decode, archive.php uses array_merge, columns.php compares PHP_URL_HOST + noreferrer, MegaMenuResolver skips empty journal col, Icons casts (string).
const termsPhp = read('template-parts/service/terms.php');
const colsPhp = read('template-parts/navigation/columns.php');
const mmrPhp = read('inc/Navigation/MegaMenuResolver.php');
const iconsPhp = read('inc/UI/Icons.php');
expect(
  termsPhp.includes("apply_filters( 'the_content'") && termsPhp.includes('html_entity_decode(') && magArch.includes('array_merge( $listing->query_vars') && colsPhp.includes('PHP_URL_HOST') && colsPhp.includes('noopener noreferrer') && mmrPhp.includes('if ( $posts )') && iconsPhp.includes('esc_attr( (string) $value )'),
  'M33: fixes terms the_content/entities, journal pagination array_merge, external host check, empty journal col, and Icons string cast'
);

// Medium #34: single <h1> on showcase, mobile-drawer button type & no aria-current, desktop-nav aria-label, daily-price search aria-label, compare-tray on product/search, money.php handles IRR/IRHR/IRHT via Wallet::toman_from_wc().
const scPhp = read('template-parts/catalog/showcase.php');
const mdPhp = read('template-parts/navigation/mobile-drawer.php');
const dmPhp = read('template-parts/navigation/desktop-megamenu.php');
const dpPhp = read('page-templates/template-daily-price.php');
const ctPhp = read('template-parts/navigation/compare-tray.php');
const moneyPhp = read('template-parts/ui/money.php');
expect(
  scPhp.includes("0 === \$i ? 'h1' : 'h2'") && mdPhp.includes('<button type="button" data-modal-open="phone-menu"') && mdPhp.includes("! \$button && \$active") && dmPhp.includes('aria-label=') && dpPhp.includes('aria-label="<?php esc_attr_e( \'جستجوی مدل\'') && ctPhp.includes('is_product() || is_search()') && moneyPhp.includes('toman_from_wc('),
  'M34: single H1 in showcase, valid button semantics, nav/search aria-labels, compare tray on PDP/search, and unified money conversion'
);

// Medium #35: CSS layout, hit-area, tooltip z-index, logical RTL properties, and AA contrast fixes across orders/shop/navigation/storefront CSS.
const navCss = read('assets/css/navigation.css');
const sfCss = read('assets/css/storefront.css');
expect(
  !ordersCss.includes('grid-row: 1 / span 3;') && !shopCss.includes('margin: 0 16px;') && shopCss.includes('min-height: 36px;') && shopCss.includes('z-index:35') && !sfCss.includes('inset: auto auto auto 5%;') && navCss.includes('margin-inline-start: auto;'),
  'M35: fixes checkout grid span, tablet spec-row margin, daily compare hit-area, swatch tooltip z-index, logical RTL props'
);
expect(
  !navCss.includes('color: #8a8f9a;') && !navCss.includes('color: #9095a1;') && !ordersCss.includes('color: #8c919d;'),
  'M35: darkens low-contrast gray text colors in navigation.css and orders.css to AA'
);

// Low #3 (Templates & Navigation): single-product printf/swatch/img guards, archive-product esc_attr__, crumbs is_shop, special-offers date round-trip & uncapped hours.
const apPhp = read('woocommerce/archive-product.php');
const crumbsPhp = read('template-parts/ui/crumbs.php');
expect(
  spPhp.includes("esc_attr__( 'انتخاب تصویر'") && spPhp.includes('if ( $hex_swatch )') && spPhp.includes("! \$images && \$product_card['image']") && apPhp.includes("esc_attr__( 'فهرست'") && crumbsPhp.includes('is_shop()') && soPhp.includes('$parsed->format( $fmt )') && !soPhp.includes('min( 99, intdiv( $diff, 3600 ) )'),
  'L3: fixes single-product printf/swatch/img guards, archive aria-label escaping, shop crumb title, and offer countdown validation'
);

// Low #5 (CSS polish): dvh in admin modals/panels, no redundant left/right beside inset-inline-end in orders.css, standard 100-step font weights across theme CSS.
const adminPanelCss = read('assets/css/admin-panel.css');
const agCss = read('assets/css/attribute-groups.css');
const waCss = read('assets/css/wallet-admin.css');
expect(
  adminPanelCss.includes('78dvh') && agCss.includes('58dvh') && waCss.includes('70dvh') && !/inset-inline-end:\s*8px;\s*left:\s*8px;/.test(ordersCss),
  'L5: uses dvh in admin panels and removes redundant physical left/right in orders.css'
);
for (const file of ['admin-panel.css','compare.css','content.css','editor-style.css','globals.css','navigation.css','orders.css','shop.css','sms-auth.css','storefront.css','wallet.css']) {
  expect(
    !/font-weight:\s*(450|550|650|750|850|950)\b/.test(read(`assets/css/${file}`)),
    `L5: ${file} uses standard 100-step font-weight values`
  );
}

console.log(`${checks} template/css regression checks passed`);
