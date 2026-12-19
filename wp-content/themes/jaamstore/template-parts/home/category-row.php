<?php
/**
 * JS-P5-T03 — category orbs (plan 05/01 §2.1). DTO only; empty = no
 * markup. «همه دسته‌ها» links to the resolved system page URL passed
 * in $args (never a hard-coded slug); omitted when unresolved.
 *
 * @param array{items?:list<array{label:string,url:string,image:string}>,all_url?:string} $args
 */
declare(strict_types=1);
if (!defined('ABSPATH')) {
    exit;
}
$jaam_items = is_array($args['items'] ?? null) ? array_slice(array_values($args['items']), 0, 12) : [];
if ($jaam_items === []) {
    return;
}
$jaam_all = esc_url((string) ($args['all_url'] ?? ''));
?>
<nav class="quick-categories" aria-label="<?php esc_attr_e('دسته‌بندی‌های فروشگاه', 'jaamstore'); ?>">
    <?php foreach ($jaam_items as $jaam_item) :
        $jaam_url = esc_url((string) ($jaam_item['url'] ?? ''));
        if ($jaam_url === '' || trim((string) ($jaam_item['label'] ?? '')) === '') {
            continue;
        } ?>
        <a href="<?php echo $jaam_url; ?>">
            <span class="category-orb">
                <?php if (($jaam_item['image'] ?? '') !== '') : ?>
                    <img src="<?php echo esc_url((string) $jaam_item['image']); ?>" alt="<?php echo esc_attr((string) $jaam_item['label']); ?>" width="108" height="108" loading="lazy" decoding="async">
                <?php endif; ?>
            </span>
            <b><?php echo esc_html((string) $jaam_item['label']); ?></b>
        </a>
    <?php endforeach; ?>
    <?php if ($jaam_all !== '') : ?>
        <a class="all-cats" href="<?php echo $jaam_all; ?>">
            <span class="category-orb" aria-hidden="true"></span>
            <b><?php esc_html_e('همه دسته‌ها', 'jaamstore'); ?></b>
        </a>
    <?php endif; ?>
</nav>
