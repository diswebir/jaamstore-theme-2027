<?php
/**
 * Mobile drawer (JS-P4-T23/T24; plan 04/03 §3.1). Native <dialog>
 * opened with showModal() by ui/modal.js ([data-modal-open] opener in
 * the header / bottom nav): focus trap, Escape/backdrop close, focus
 * return and scroll lock come from that primitive; assets/js/
 * navigation.js adds the single-open accordion, aria-expanded sync
 * and clean close when the viewport crosses to desktop (>=960px).
 * Content is the governing megamenu DTO shape via ShellNav::context()
 * — no second data source, no query here.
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
$jaam_shortcuts = (array) ($jaam_ctx['shortcuts'] ?? []);
$jaam_groups = (array) ($jaam_ctx['groups'] ?? []);
$jaam_service = (array) ($jaam_ctx['service_links'] ?? []);
$jaam_mobile = trim((string) ($jaam_ctx['consult_mobile'] ?? ''));
?>
<dialog class="modal phone-drawer" id="jaam-mobile-drawer" aria-labelledby="jaam-drawer-title">
    <div class="modal-inside">
        <div class="modal-title">
            <p class="drawer-title" id="jaam-drawer-title"><?php
                echo esc_html(sprintf(
                    /* translators: %s: brand name from the panel. */
                    __('منوی %s', 'jaamstore'),
                    '' !== $jaam_brand ? $jaam_brand : __('فروشگاه', 'jaamstore')
                ));
            ?></p>
            <button type="button" class="icon-button modal-close" data-modal-close
                aria-label="<?php esc_attr_e('بستن منو', 'jaamstore'); ?>">
                <?php echo Icons::get('x', 22); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
            </button>
        </div>
        <div class="drawer-body">
            <?php if ([] !== $jaam_shortcuts) : ?>
                <nav class="drawer-shortcuts" aria-label="<?php esc_attr_e('میانبرهای سریع', 'jaamstore'); ?>">
                    <?php foreach (ShellNav::flattenLinks($jaam_shortcuts) as $jaam_link) : ?>
                        <a href="<?php echo esc_url((string) $jaam_link['url']); ?>"
                            <?php if ('_blank' === ($jaam_link['target'] ?? '')) : ?>target="_blank" rel="noopener noreferrer"<?php endif; ?>
                            <?php if ('' !== (string) ($jaam_link['class'] ?? '')) : ?>class="<?php echo esc_attr((string) $jaam_link['class']); ?>"<?php endif; ?>
                            <?php if ((int) ($jaam_link['depth'] ?? 0) > 0) : ?>style="padding-inline-start:<?php echo (int) $jaam_link['depth'] * 16; ?>px"<?php endif; ?>>
                            <?php if ('' !== (string) ($jaam_link['icon'] ?? '')) : ?>
                                <?php echo Icons::get((string) $jaam_link['icon'], 18); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG; unknown name renders empty. ?>
                            <?php endif; ?>
                            <span><?php echo esc_html((string) $jaam_link['label']); ?></span>
                        </a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>

            <?php if ([] !== $jaam_groups) : ?>
                <p class="shell-title"><?php esc_html_e('دسته‌بندی‌ها', 'jaamstore'); ?></p>
                <?php foreach ($jaam_groups as $jaam_i => $jaam_group) : ?>
                    <div class="drawer-group">
                        <button type="button" data-drawer-accordion
                            aria-expanded="false"
                            aria-controls="jaam-drawer-group-<?php echo (int) $jaam_i; ?>">
                            <?php if (null !== ($jaam_group['icon'] ?? null)) : ?>
                                <?php echo Icons::get((string) $jaam_group['icon'], 20); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
                            <?php endif; ?>
                            <span><?php echo esc_html((string) $jaam_group['title']); ?></span>
                            <?php if (null !== ($jaam_group['count'] ?? null) && 0 === (int) $jaam_group['count']) : ?>
                                <small><?php esc_html_e('بدون محصول', 'jaamstore'); ?></small>
                            <?php endif; ?>
                            <?php echo Icons::get('chevron-down', 18); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
                        </button>
                        <div class="drawer-child" id="jaam-drawer-group-<?php echo (int) $jaam_i; ?>" hidden>
                            <?php if ('' !== (string) ($jaam_group['url'] ?? '')) : ?>
                                <a href="<?php echo esc_url((string) $jaam_group['url']); ?>">
                                    <?php esc_html_e('همه محصولات این دسته', 'jaamstore'); ?>
                                    <?php echo Icons::get('arrow-left', 16); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
                                </a>
                            <?php endif; ?>
                            <?php foreach ((array) ($jaam_group['children'] ?? []) as $jaam_child) : ?>
                                <a href="<?php echo esc_url((string) $jaam_child['url']); ?>">
                                    <span><?php echo esc_html((string) $jaam_child['label']); ?></span>
                                    <?php if (null !== ($jaam_child['count'] ?? null)) : ?>
                                        <small><?php echo 0 === (int) $jaam_child['count']
                                            ? esc_html__('بدون محصول', 'jaamstore')
                                            : esc_html(ShellNav::faDigits((string) (int) $jaam_child['count'])); ?></small>
                                    <?php endif; ?>
                                </a>
                            <?php endforeach; ?>
                            <?php if (is_array($jaam_group['featured'] ?? null)) : ?>
                                <a href="<?php echo esc_url((string) $jaam_group['featured']['url']); ?>">
                                    <span><?php echo esc_html((string) $jaam_group['featured']['title']); ?></span>
                                </a>
                            <?php endif; ?>
                            <?php if ([] !== (array) ($jaam_group['columns'] ?? [])) : ?>
                                <div class="menu-cols">
                                    <?php foreach ((array) $jaam_group['columns'] as $jaam_column) : ?>
                                        <div class="menu-column">
                                            <?php if ('' !== (string) ($jaam_column['title'] ?? '')) : ?>
                                                <p class="shell-title"><?php echo esc_html((string) $jaam_column['title']); ?></p>
                                            <?php endif; ?>
                                            <?php foreach ((array) $jaam_column['links'] as $jaam_link) : ?>
                                                <a href="<?php echo esc_url((string) $jaam_link['url']); ?>">
                                                    <span><?php echo esc_html((string) $jaam_link['label']); ?></span>
                                                    <?php if ('' !== (string) ($jaam_link['badge'] ?? '')) : ?>
                                                        <small><?php echo esc_html((string) $jaam_link['badge']); ?></small>
                                                    <?php endif; ?>
                                                </a>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if ([] !== $jaam_service) : ?>
                <p class="shell-title"><?php esc_html_e('خدمات مشتریان', 'jaamstore'); ?></p>
                <nav aria-label="<?php esc_attr_e('خدمات مشتریان', 'jaamstore'); ?>">
                    <?php foreach (ShellNav::flattenLinks($jaam_service) as $jaam_link) : ?>
                        <a class="drawer-info<?php echo '' !== (string) ($jaam_link['class'] ?? '') ? ' ' . esc_attr((string) $jaam_link['class']) : ''; ?>"
                            href="<?php echo esc_url((string) $jaam_link['url']); ?>"
                            <?php if ('_blank' === ($jaam_link['target'] ?? '')) : ?>target="_blank" rel="noopener noreferrer"<?php endif; ?>
                            <?php if ((int) ($jaam_link['depth'] ?? 0) > 0) : ?>style="padding-inline-start:<?php echo (int) $jaam_link['depth'] * 16; ?>px"<?php endif; ?>>
                            <span><?php echo esc_html((string) $jaam_link['label']); ?></span>
                            <?php echo Icons::get('chevron-left', 16); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
                        </a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>

            <?php if ('' !== $jaam_mobile && '' !== ShellNav::telHref($jaam_mobile)) : ?>
                <a class="drawer-call" href="<?php echo esc_url(ShellNav::telHref($jaam_mobile)); ?>">
                    <?php echo Icons::get('headset', 20); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
                    <span><?php esc_html_e('مشاوره خرید', 'jaamstore'); ?></span>
                    <b dir="ltr"><?php echo esc_html(ShellNav::faDigits($jaam_mobile)); ?></b>
                </a>
            <?php endif; ?>
        </div>
    </div>
</dialog>
