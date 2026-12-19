<?php
/**
 * JS-P5-T04 — shop-by-brand tiles (plan 05/01 §2.1). DTO tiles come
 * from HomepageQueryService::brandTiles (brand facet/panel brand_key
 * only, count = visible+catalog, url = shop ?brand={key}); this part
 * never derives a brand from a category. Empty = no markup.
 *
 * @param array{title?:string,items?:list<array{key:string,label:string,count:int,url:string}>} $args
 */
declare(strict_types=1);
if (!defined('ABSPATH')) {
    exit;
}
$jaam_items = is_array($args['items'] ?? null) ? array_slice(array_values($args['items']), 0, 8) : [];
$jaam_items = array_filter($jaam_items, static fn ($i): bool => is_array($i) && esc_url((string) ($i['url'] ?? '')) !== '');
if ($jaam_items === []) {
    return;
}
?>
<section class="brand-choices" aria-label="<?php esc_attr_e('خرید بر اساس برند', 'jaamstore'); ?>">
    <?php get_template_part('template-parts/ui/section-title', null, ['title' => (string) ($args['title'] ?? __('خرید بر اساس برند', 'jaamstore'))]); ?>
    <div>
        <?php foreach ($jaam_items as $jaam_item) : ?>
            <a href="<?php echo esc_url((string) $jaam_item['url']); ?>" data-brand-key="<?php echo esc_attr((string) $jaam_item['key']); ?>">
                <?php if ('' !== (string) ($jaam_item['image'] ?? '')) : ?>
                    <img src="<?php echo esc_url((string) $jaam_item['image']); ?>"
                         alt="<?php echo esc_attr((string) $jaam_item['label']); ?>"
                         width="96" height="48" loading="lazy" decoding="async">
                <?php endif; ?>
                <b><?php echo esc_html((string) $jaam_item['label']); ?></b>
                <span><?php echo esc_html(sprintf(_n('%s محصول', '%s محصول', (int) $jaam_item['count'], 'jaamstore'), number_format_i18n((int) $jaam_item['count']))); ?></span>
            </a>
        <?php endforeach; ?>
    </div>
</section>
