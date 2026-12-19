<?php
declare(strict_types=1);

/**
 * Template Name: همه دسته‌بندی‌ها
 * Template Post Type: page
 *
 * All-categories page (phase 5 doc 03 §2.1, JS-P5-T16): real
 * top-level WooCommerce categories as family cards — parent name,
 * visible+catalog total of itself + descendants (search-only
 * products never count), category image, subcategory list with
 * Persian counts («بدون محصول» for zero). Empty default category
 * and empty parents without product-bearing children are hidden;
 * at most 24 families. Counts come from the typed index in one
 * aggregate (ArchiveQueryService), never a postmeta scan.
 *
 * @package JaamStore
 */

use JaamStoreCore\Catalog\ArchiveQueryService;

if (!defined('ABSPATH')) {
    exit;
}

$jaam_fa = static fn (int $n): string => strtr(number_format($n), [
    '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
    '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
]);
$jaam_count_label = static function (int $count) use ($jaam_fa): string {
    return 0 === $count
        ? __('بدون محصول', 'jaamstore')
        : sprintf(
            /* translators: %s: product count */
            __('%s محصول', 'jaamstore'), $jaam_fa($count));
};

$jaam_terms = [];
if (function_exists('get_terms')) {
    $jaam_found = get_terms([
        'taxonomy' => 'product_cat', 'hide_empty' => false,
        'orderby' => 'menu_order', 'order' => 'ASC',
    ]);
    if (is_array($jaam_found)) {
        foreach ($jaam_found as $jaam_term) {
            $jaam_image = null;
            $jaam_thumb = function_exists('get_term_meta')
                ? (int) get_term_meta(
                    (int) $jaam_term->term_id, 'thumbnail_id', true) : 0;
            if ($jaam_thumb > 0 && function_exists('wp_get_attachment_image_url')) {
                $jaam_url = wp_get_attachment_image_url($jaam_thumb, 'medium');
                $jaam_image = is_string($jaam_url) && '' !== $jaam_url
                    ? $jaam_url : null;
            }
            $jaam_link = function_exists('get_term_link')
                ? get_term_link($jaam_term) : '';
            $jaam_terms[] = [
                'id' => (int) $jaam_term->term_id,
                'slug' => (string) $jaam_term->slug,
                'name' => (string) $jaam_term->name,
                'parent' => (int) $jaam_term->parent,
                'url' => is_string($jaam_link) ? $jaam_link : '',
                'image' => $jaam_image,
            ];
        }
    }
}
$jaam_counts = class_exists(ArchiveQueryService::class)
    ? ArchiveQueryService::categoryCounts() : [];
$jaam_default_id = (int) get_option('default_product_cat', 0);
$jaam_families = class_exists(ArchiveQueryService::class)
    ? ArchiveQueryService::categoryFamilies(
        $jaam_terms, $jaam_counts, $jaam_default_id, 24)
    : [];

get_header();
?>
<main id="main" class="site-main" tabindex="-1">
<div class="wrap">
    <?php
    get_template_part('template-parts/ui/crumbs', null, ['items' => [
        ['label' => __('همه دسته‌بندی‌ها', 'jaamstore'), 'url' => ''],
    ]]);
    ?>
    <div class="page-head"><div class="page-head-text">
        <h1><?php echo esc_html(get_the_title()
            ?: __('همه دسته‌بندی‌ها', 'jaamstore')); ?></h1>
    </div></div>
    <?php if ([] === $jaam_families) : ?>
        <?php get_template_part('template-parts/ui/empty-state', null, [
            'icon' => 'layers',
            'title' => __('هنوز دسته‌بندی محصول‌داری وجود ندارد.', 'jaamstore'),
            'action_label' => __('رفتن به فروشگاه', 'jaamstore'),
            'action_url' => function_exists('wc_get_page_permalink')
                ? (string) wc_get_page_permalink('shop') : home_url('/shop/'),
        ]); ?>
    <?php else : ?>
    <div class="category-families">
        <?php foreach ($jaam_families as $jaam_family) : ?>
        <section class="category-family">
            <a class="category-family-head"
               href="<?php echo esc_url($jaam_family['url']); ?>">
                <?php if (!empty($jaam_family['image'])) : ?>
                <img src="<?php echo esc_url((string) $jaam_family['image']); ?>"
                     alt="<?php echo esc_attr($jaam_family['name']); ?>"
                     loading="lazy" width="160" height="160">
                <?php endif; ?>
                <span class="category-family-name">
                    <?php echo esc_html($jaam_family['name']); ?></span>
                <span class="category-family-count">
                    <?php echo esc_html(
                        $jaam_count_label((int) $jaam_family['count'])); ?></span>
            </a>
            <?php if ([] !== $jaam_family['children']) : ?>
            <ul class="category-family-children">
                <?php foreach ($jaam_family['children'] as $jaam_child) : ?>
                <li>
                    <a href="<?php echo esc_url($jaam_child['url']); ?>">
                        <?php echo esc_html($jaam_child['name']); ?></a>
                    <span><?php echo esc_html(
                        $jaam_count_label((int) $jaam_child['count'])); ?></span>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </section>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>
</main>
<?php get_footer(); ?>
<?php wp_footer(); ?>
</body>
</html>
