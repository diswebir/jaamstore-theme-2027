<?php
declare(strict_types=1);
/**
 * Desktop nav bar + megamenu panel (plan 04/02 JS-P4-T18, §3.5).
 * Renders ONLY the governing MegaMenuDTO (00/04 §4) handed in via
 * $args['megamenu'] (or MegaMenuCache when core is live) — no domain
 * query here, no hard-coded category/brand/link. Nav links, consult
 * phone and compare count arrive via $args (header owns them; the
 * compare badge is user data and never enters the cached DTO).
 * Closed panel is `hidden` (out of Tab order + screen readers);
 * assets/js/megamenu.js owns hover/keyboard behaviour. CSS is the
 * existing navigation.css (nav/mega/menu classes + z tokens).
 *
 * @var array $args megamenu, nav_links, consult{label,phone},
 *              all_categories_url, compare{label,url,count}
 */
if (!defined('ABSPATH') && !isset($args)) {
    exit;
}
$jaam_args = is_array($args ?? null) ? $args : [];
$jaam_dto = $jaam_args['megamenu'] ?? null;
if (!is_array($jaam_dto) && class_exists('JaamStoreCore\\Support\\MegaMenuCache')) {
    $jaam_dto = \JaamStoreCore\Support\MegaMenuCache::make()->dto();
}
$jaam_sections = is_array($jaam_dto['sections'] ?? null) ? $jaam_dto['sections'] : [];
$jaam_nav = is_array($jaam_args['nav_links'] ?? null) ? $jaam_args['nav_links'] : [];
// Classic-menu submenu children render at every level (fix round 2).
if (class_exists('JaamStore\\Navigation\\ShellNav')) {
    $jaam_nav = \JaamStore\Navigation\ShellNav::flattenLinks($jaam_nav);
}
$jaam_consult = is_array($jaam_args['consult'] ?? null) ? $jaam_args['consult'] : [];
$jaam_compare = is_array($jaam_args['compare'] ?? null) ? $jaam_args['compare'] : [];
$jaam_all_url = (string) ($jaam_args['all_categories_url']
    ?? (function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : ''));
$jaam_e = static fn (string $s): string => function_exists('esc_html')
    ? esc_html($s) : htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$jaam_u = static fn (string $s): string => function_exists('esc_url')
    ? esc_url($s) : htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$jaam_icon = static function (?string $name, int $size = 20): string {
    if (null === $name || '' === $name || !class_exists('JaamStore\\UI\\Icons')) {
        return '';
    }
    return \JaamStore\UI\Icons::get($name, $size);
};
$jaam_t = static fn (string $s): string => function_exists('__') ? __($s, 'jaamstore') : $s;
$jaam_phone = trim((string) ($jaam_consult['phone'] ?? ''));
?>
<div class="desktop-nav" data-jaam-megamenu>
    <div class="nav-inner">
        <nav class="nav-row" aria-label="<?php echo $jaam_e($jaam_t('ناوبری اصلی')); ?>">
            <?php if ([] !== $jaam_sections) : ?>
            <button type="button" class="nav-choice category-trigger"
                aria-haspopup="true" aria-expanded="false" aria-controls="mega-menu">
                <?php echo $jaam_icon('menu', 20); // phpcs:ignore -- trusted inline SVG ?>
                <span><?php echo $jaam_e($jaam_t('دسته‌بندی کالاها')); ?></span>
                <?php echo $jaam_icon('chevron-down', 18); // phpcs:ignore ?>
            </button>
            <?php endif; ?>
            <?php foreach ($jaam_nav as $jaam_link) : ?>
                <?php if (is_array($jaam_link) && '' !== trim((string) ($jaam_link['label'] ?? ''))
                    && '' !== trim((string) ($jaam_link['url'] ?? ''))) : ?>
            <a href="<?php echo $jaam_u((string) $jaam_link['url']); ?>"
                <?php if ('_blank' === ($jaam_link['target'] ?? '')) : ?>target="_blank" rel="noopener noreferrer"<?php endif; ?>
                <?php $jaam_cls = trim((string) ($jaam_link['class'] ?? '')
                    . ((int) ($jaam_link['depth'] ?? 0) > 0 ? ' is-submenu' : '')); ?>
                <?php if ('' !== $jaam_cls) : ?>class="<?php echo $jaam_e($jaam_cls); ?>"<?php endif; ?>
                <?php if ((int) ($jaam_link['depth'] ?? 0) > 0) : ?>data-jaam-depth="<?php echo (int) $jaam_link['depth']; ?>"<?php endif; ?>><?php
                echo $jaam_e((string) $jaam_link['label']); ?></a>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php if ('' !== trim((string) ($jaam_compare['url'] ?? ''))) : ?>
            <a class="compare-nav" href="<?php echo $jaam_u((string) $jaam_compare['url']); ?>">
                <span><?php echo $jaam_e((string) ($jaam_compare['label'] ?? $jaam_t('مقایسه'))); ?></span>
                <?php if ((int) ($jaam_compare['count'] ?? 0) > 0) : ?>
                <b data-jaam-compare-count><?php echo $jaam_e(strtr((string) (int) $jaam_compare['count'], ['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹'])); ?></b>
                <?php endif; ?>
            </a>
            <?php endif; ?>
        </nav>
        <?php if ('' !== $jaam_phone) : ?>
        <a class="support" href="tel:<?php echo $jaam_e(preg_replace('/[^0-9+]/', '', $jaam_phone) ?? ''); ?>">
            <?php echo $jaam_icon('headset', 22); // phpcs:ignore ?>
            <span><?php echo $jaam_e((string) ($jaam_consult['label'] ?? $jaam_t('مشاوره خرید'))); ?></span>
            <b dir="ltr"><?php echo $jaam_e($jaam_phone); ?></b>
        </a>
        <?php endif; ?>
    </div>
    <?php if ([] !== $jaam_sections) : ?>
    <div class="mega-shade" data-mega-shade hidden></div>
    <div class="mega-container">
        <div id="mega-menu" class="mega-menu" hidden>
            <div class="mega-rail" role="list">
                <?php foreach ($jaam_sections as $jaam_i => $jaam_section) : ?>
                <button type="button" data-mega-group="<?php echo (int) $jaam_i; ?>"
                    class="<?php echo 0 === $jaam_i ? 'chosen' : ''; ?>"
                    <?php echo 0 === $jaam_i ? 'aria-current="true"' : ''; ?>>
                    <?php echo $jaam_icon($jaam_section['icon'] ?? null, 20); // phpcs:ignore ?>
                    <span><?php echo $jaam_e((string) $jaam_section['label']); ?></span>
                    <?php echo $jaam_icon('chevron-left', 18); // phpcs:ignore ?>
                </button>
                <?php endforeach; ?>
                <?php if ('' !== $jaam_all_url) : ?>
                <a class="mega-all" href="<?php echo $jaam_u($jaam_all_url); ?>"><?php
                    echo $jaam_e($jaam_t('همه دسته‌بندی‌ها')); ?></a>
                <?php endif; ?>
            </div>
            <?php foreach ($jaam_sections as $jaam_i => $jaam_section) : ?>
            <section class="mega-content" data-mega-content="<?php echo (int) $jaam_i; ?>"
                aria-label="<?php echo $jaam_e((string) $jaam_section['label']); ?>"
                <?php echo 0 === $jaam_i ? '' : 'hidden'; ?>>
                <div class="mega-heading">
                    <a href="<?php echo $jaam_u((string) $jaam_section['url']); ?>"><?php
                        echo $jaam_e(sprintf($jaam_t('مشاهده همه %s'), (string) $jaam_section['label'])); ?></a>
                    <button type="button" data-mega-close
                        aria-label="<?php echo $jaam_e($jaam_t('بستن منو')); ?>"><?php
                        echo $jaam_icon('x', 20); // phpcs:ignore ?></button>
                </div>
                <div class="menu-cols">
                    <?php foreach ((array) $jaam_section['columns'] as $jaam_col) : ?>
                    <div class="menu-column">
                        <p class="shell-title"><a href="<?php echo $jaam_u((string) $jaam_col['url']); ?>"><?php
                            echo $jaam_e((string) $jaam_col['title']); ?></a></p>
                        <?php foreach ((array) $jaam_col['links'] as $jaam_link) : ?>
                        <a href="<?php echo $jaam_u((string) $jaam_link['url']); ?>"><?php
                            echo $jaam_e((string) $jaam_link['label']);
                            if (!empty($jaam_link['badge'])) {
                                echo ' <small>' . $jaam_e((string) $jaam_link['badge']) . '</small>';
                            } ?></a>
                        <?php endforeach; ?>
                    </div>
                    <?php endforeach; ?>
                    <?php $jaam_promo = $jaam_section['featured'] ?? null; ?>
                    <?php if (is_array($jaam_promo)) : ?>
                    <a class="menu-promo" href="<?php echo $jaam_u((string) $jaam_promo['url']); ?>">
                        <?php if (!empty($jaam_promo['label'])) : ?>
                        <span><?php echo $jaam_e((string) $jaam_promo['label']); ?></span>
                        <?php endif; ?>
                        <b><?php echo $jaam_e((string) $jaam_promo['title']); ?></b>
                        <?php if (!empty($jaam_promo['subtitle'])) : ?>
                        <span><?php echo $jaam_e((string) $jaam_promo['subtitle']); ?></span>
                        <?php endif; ?>
                        <?php if ('' !== (string) ($jaam_promo['image']['src'] ?? '')) : ?>
                        <img src="<?php echo $jaam_u((string) $jaam_promo['image']['src']); ?>"
                            <?php if ('' !== (string) ($jaam_promo['image']['srcset'] ?? '')) : ?>
                            srcset="<?php echo $jaam_u((string) $jaam_promo['image']['srcset']); ?>"
                            <?php endif; ?>
                            alt="<?php echo $jaam_e((string) ($jaam_promo['image']['alt'] ?? '')); ?>"
                            width="240" height="120" loading="lazy" decoding="async">
                        <?php endif; ?>
                    </a>
                    <?php endif; ?>
                </div>
            </section>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
</div>
