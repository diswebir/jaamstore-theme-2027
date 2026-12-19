<?php
/**
 * Floating compare tray shell (JS-P6-T15; plan 06/02 §2.1).
 * Rendered hidden on shop/home/categories/wishlist/daily-price
 * pages (never on the compare page); compare-tray.js fills it
 * from the phase-6 Store and unhides it at >=1 product. Stacking
 * above mobile nav + sticky buy is the phase-1 bars contract:
 * data-jaam-bar="tray" + .compare-tray CSS in navigation.css.
 *
 * @param array{compare_url?: string, rest_base?: string} $args
 */

declare(strict_types=1);

use JaamStore\UI\Icons;

if (!defined('ABSPATH')) {
    exit;
}

$jaam_compare_url = (string) ($args['compare_url'] ?? '');
$jaam_rest_base = (string) ($args['rest_base'] ?? '');
if ('' === $jaam_compare_url) {
    return;
}
?>
<section class="compare-tray" id="jaam-compare-tray" data-compare-tray
    data-jaam-bar="tray" data-rest-base="<?php echo esc_url($jaam_rest_base); ?>"
    aria-label="<?php esc_attr_e('نوار مقایسه', 'jaamstore'); ?>" hidden>
    <div class="wrap tray-inner">
        <strong data-tray-counter aria-live="polite"></strong>
        <div class="tray-products" data-tray-products></div>
        <button type="button" class="tray-remove" data-tray-clear>
            <?php esc_html_e('پاک کردن', 'jaamstore'); ?>
        </button>
        <a class="button" href="<?php echo esc_url($jaam_compare_url); ?>">
            <?php echo Icons::get('arrow-right-left', 18); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
            <?php esc_html_e('مقایسه محصولات', 'jaamstore'); ?>
        </a>
        <button type="button" class="icon-button tray-toggle" data-tray-toggle
            aria-controls="jaam-compare-tray" aria-expanded="true"
            aria-label="<?php esc_attr_e('کوچک کردن نوار مقایسه', 'jaamstore'); ?>">
            <?php echo Icons::get('chevron-down', 18); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
        </button>
    </div>
</section>
