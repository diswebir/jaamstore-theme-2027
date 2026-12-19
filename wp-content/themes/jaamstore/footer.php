<?php
/**
 * Site footer + mobile shell (JS-P4-T29/T30; plan 04/03 §3.5).
 * Four dynamic columns from the classic panel (tabs 1-2) and classic
 * menus (footer_quick / footer_service) with canonical-route
 * fallbacks — no hard-coded content and NO reference demo download
 * element. Empty columns are not rendered.
 *
 * Fragment contract: this file prints the <footer>, the mobile
 * drawer dialog and the bottom nav only. It does NOT call wp_footer()
 * or close </body></html> — page templates keep that tail and call
 * get_footer() right before wp_footer(), so no template double-closes.
 *
 * @param array{context?: array<string,mixed>} $args
 */

declare(strict_types=1);

use JaamStore\Navigation\ShellNav;
use JaamStore\UI\Icons;

if (!defined('ABSPATH')) {
    exit;
}

$jaam_ctx = is_array($args['context'] ?? null) ? $args['context'] : ShellNav::context();
$jaam_brand = trim((string) ($jaam_ctx['brand_name'] ?? ''));
$jaam_about = trim((string) ($jaam_ctx['about_text'] ?? ''));
$jaam_address = trim((string) ($jaam_ctx['address'] ?? ''));
$jaam_quick = (array) ($jaam_ctx['quick_links'] ?? []);
$jaam_service = (array) ($jaam_ctx['service_links'] ?? []);
$jaam_mobile = trim((string) ($jaam_ctx['consult_mobile'] ?? ''));
$jaam_landline = trim((string) ($jaam_ctx['landline_phone'] ?? ''));
$jaam_email = trim((string) ($jaam_ctx['contact_email'] ?? ''));
$jaam_socials = (array) ($jaam_ctx['socials'] ?? []);
$jaam_copyright = trim((string) ($jaam_ctx['copyright'] ?? ''));
$jaam_has_contact = '' !== $jaam_mobile || '' !== $jaam_landline
    || '' !== $jaam_email || [] !== $jaam_socials;
$jaam_cols = (('' !== $jaam_about || '' !== $jaam_address) ? 1 : 0)
    + ([] !== $jaam_quick ? 1 : 0) + ([] !== $jaam_service ? 1 : 0)
    + ($jaam_has_contact ? 1 : 0);
$jaam_has_grid = $jaam_cols > 0;
?>
<footer class="footer">
    <div class="wrap">
        <div class="footer-head">
            <a class="brand" href="<?php echo esc_url((string) ($jaam_ctx['home_url'] ?? '/')); ?>"
                aria-label="<?php echo esc_attr(sprintf(
                    /* translators: %s: brand name from the panel. */
                    __('%s — صفحه اصلی', 'jaamstore'),
                    '' !== $jaam_brand ? $jaam_brand : __('فروشگاه', 'jaamstore')
                )); ?>">
                <?php if ('' !== (string) ($jaam_ctx['logo_url'] ?? '')) : ?>
                    <img src="<?php echo esc_url((string) $jaam_ctx['logo_url']); ?>"
                        <?php if ('' !== (string) ($jaam_ctx['logo_srcset'] ?? '')) : ?>srcset="<?php echo esc_attr((string) $jaam_ctx['logo_srcset']); ?>" sizes="42px"<?php endif; ?>
                        alt="<?php echo esc_attr((string) ($jaam_ctx['logo_alt'] ?? '')); ?>"
                        width="42" height="42" loading="lazy" decoding="async">
                <?php else : ?>
                    <?php echo Icons::get('brand-mark', 42); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
                <?php endif; ?>
                <?php if ('' !== $jaam_brand) : ?>
                    <strong><?php echo esc_html($jaam_brand); ?></strong>
                <?php endif; ?>
            </a>
            <?php if (!empty($jaam_ctx['back_to_top'])) : ?>
                <button type="button" class="back-top" data-back-top
                    aria-label="<?php esc_attr_e('بازگشت به بالای صفحه', 'jaamstore'); ?>">
                    <?php esc_html_e('بازگشت به بالا', 'jaamstore'); ?>
                    <?php echo Icons::get('arrow-up', 16); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
                </button>
            <?php endif; ?>
        </div>

        <?php if ($jaam_has_grid) : ?>
            <div class="footer-grid" data-cols="<?php echo (int) $jaam_cols; ?>">
                <?php if ('' !== $jaam_about || '' !== $jaam_address) : ?>
                    <div>
                        <p class="shell-title"><?php
                            echo esc_html(sprintf(
                                /* translators: %s: brand name from the panel. */
                                __('درباره %s', 'jaamstore'),
                                '' !== $jaam_brand ? $jaam_brand : __('فروشگاه', 'jaamstore')
                            ));
                        ?></p>
                        <?php if ('' !== $jaam_about) : ?>
                            <p><?php echo esc_html($jaam_about); ?></p>
                        <?php endif; ?>
                        <?php if ('' !== $jaam_address) : ?>
                            <a class="foot-address"
                                href="<?php echo esc_url((string) ($jaam_ctx['contact_url'] ?? '')); ?>">
                                <?php echo Icons::get('map-pin', 18); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
                                <span><?php echo esc_html($jaam_address); ?></span>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if ([] !== $jaam_quick) : ?>
                    <nav aria-label="<?php esc_attr_e('دسترسی سریع', 'jaamstore'); ?>">
                        <p class="shell-title"><?php esc_html_e('دسترسی سریع', 'jaamstore'); ?></p>
                        <?php foreach (ShellNav::flattenLinks($jaam_quick) as $jaam_link) : ?>
                            <a href="<?php echo esc_url((string) $jaam_link['url']); ?>"
                                <?php if ('_blank' === ($jaam_link['target'] ?? '')) : ?>target="_blank" rel="noopener noreferrer"<?php endif; ?>
                                <?php if ('' !== (string) ($jaam_link['class'] ?? '')) : ?>class="<?php echo esc_attr((string) $jaam_link['class']); ?>"<?php endif; ?>
                                <?php if ((int) ($jaam_link['depth'] ?? 0) > 0) : ?>style="padding-inline-start:<?php echo (int) $jaam_link['depth'] * 16; ?>px"<?php endif; ?>><?php echo esc_html((string) $jaam_link['label']); ?></a>
                        <?php endforeach; ?>
                    </nav>
                <?php endif; ?>

                <?php if ([] !== $jaam_service) : ?>
                    <nav aria-label="<?php esc_attr_e('خدمات مشتریان', 'jaamstore'); ?>">
                        <p class="shell-title"><?php esc_html_e('خدمات مشتریان', 'jaamstore'); ?></p>
                        <?php foreach (ShellNav::flattenLinks($jaam_service) as $jaam_link) : ?>
                            <a href="<?php echo esc_url((string) $jaam_link['url']); ?>"
                                <?php if ('_blank' === ($jaam_link['target'] ?? '')) : ?>target="_blank" rel="noopener noreferrer"<?php endif; ?>
                                <?php if ('' !== (string) ($jaam_link['class'] ?? '')) : ?>class="<?php echo esc_attr((string) $jaam_link['class']); ?>"<?php endif; ?>
                                <?php if ((int) ($jaam_link['depth'] ?? 0) > 0) : ?>style="padding-inline-start:<?php echo (int) $jaam_link['depth'] * 16; ?>px"<?php endif; ?>><?php echo esc_html((string) $jaam_link['label']); ?></a>
                        <?php endforeach; ?>
                    </nav>
                <?php endif; ?>

                <?php if ($jaam_has_contact) : ?>
                    <div>
                        <p class="shell-title"><?php esc_html_e('پشتیبانی و مشاوره', 'jaamstore'); ?></p>
                        <?php if ('' !== $jaam_mobile && '' !== ShellNav::telHref($jaam_mobile)) : ?>
                            <a href="<?php echo esc_url(ShellNav::telHref($jaam_mobile)); ?>">
                                <?php echo Icons::get('smartphone', 18); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
                                <span><?php esc_html_e('موبایل پشتیبانی', 'jaamstore'); ?></span>
                                <b dir="ltr"><?php echo esc_html(ShellNav::faDigits($jaam_mobile)); ?></b>
                            </a>
                        <?php endif; ?>
                        <?php if ('' !== $jaam_landline && '' !== ShellNav::telHref($jaam_landline)) : ?>
                            <a href="<?php echo esc_url(ShellNav::telHref($jaam_landline)); ?>">
                                <?php echo Icons::get('phone', 18); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
                                <span><?php esc_html_e('تلفن ثابت', 'jaamstore'); ?></span>
                                <b dir="ltr"><?php echo esc_html(ShellNav::faDigits($jaam_landline)); ?></b>
                            </a>
                        <?php endif; ?>
                        <?php if ('' !== $jaam_email) : ?>
                            <a href="<?php echo esc_url('mailto:' . $jaam_email); ?>">
                                <?php echo Icons::get('mail', 18); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
                                <span dir="ltr"><?php echo esc_html($jaam_email); ?></span>
                            </a>
                        <?php endif; ?>
                        <?php foreach ($jaam_socials as $jaam_social) : ?>
                            <a href="<?php echo esc_url((string) $jaam_social['url']); ?>"
                                target="_blank" rel="noopener noreferrer">
                                <span><?php echo esc_html((string) $jaam_social['label']); ?></span>
                                <?php echo Icons::get('external-link', 14); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ('' !== $jaam_copyright) : ?>
            <div class="footer-end"><?php echo esc_html($jaam_copyright); ?></div>
        <?php endif; ?>
    </div>
</footer>
<?php
get_template_part('template-parts/navigation/mobile-drawer', null, ['context' => $jaam_ctx]);
get_template_part('template-parts/navigation/mobile-bottom', null, ['context' => $jaam_ctx]);
// Floating compare tray (plan 06/02 §2.1; fix round 1 item
// 1/4): hidden shell filled by compare-tray.js from the
// Store, ONLY on tray routes (home/shop/categories/
// wishlist/daily) — never cart/checkout/account/content/
// single/search/compare.
if (class_exists('JaamStore\\Setup\\ClientConfig')
    && \JaamStore\Setup\ClientConfig::isTrayRoute()) {
    get_template_part('template-parts/navigation/compare-tray', null, [
        'compare_url' => ShellNav::pageUrl('compare'),
        'rest_base' => function_exists('rest_url')
            ? rest_url('jaamstore/v1') : '',
    ]);
}
