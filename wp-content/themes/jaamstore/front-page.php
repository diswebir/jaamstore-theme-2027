<?php
/**
 * JS-P5-T03/T04 — dynamic homepage (plan 05/01). All content comes
 * from the classic panel (tab 4) via core HomepageSettings and real
 * WP/Woo data via HomepageQueryService; nothing is hard-coded and an
 * empty/disabled section renders no markup. Card DTOs and brand
 * facet DTOs are supplied by core through filters (phase 5 E
 * wiring); without core rails/brands are omitted rather than
 * rendered by a fallback card or faked from categories. Route
 * JS/CSS is Enqueue's (budget pool), never this template's.
 * The «add first product» hint renders only for edit_products users
 * when both rails are empty — never in guest (cacheable) HTML.
 */
declare(strict_types=1);
if (!defined('ABSPATH')) {
    exit;
}

$jaam_options = [];
if (class_exists('\\JaamStoreCore\\Options\\OptionsStore')) {
    try {
        $jaam_options = \JaamStoreCore\Options\OptionsStore::make()->get();
    } catch (Throwable) {
        $jaam_options = [];
    }
}
$jaam_home = class_exists('\\JaamStoreCore\\Options\\HomepageSettings')
    ? \JaamStoreCore\Options\HomepageSettings::fromOptions(is_array($jaam_options) ? $jaam_options : [])
    : ['sections' => [], 'hero_slides' => [], 'side_banners' => [], 'category_orbs' => [],
        'rails' => [], 'dual_banners' => [], 'brand_keys' => [], 'benefits' => [], 'magazine_title' => ''];

$jaam_shop_url = '';
if (function_exists('wc_get_page_id') && wc_get_page_id('shop') > 0) {
    $jaam_shop_url = (string) get_permalink(wc_get_page_id('shop'));
}
$jaam_rows = class_exists('\\JaamStoreCore\\Catalog\\HomepageQueryService')
    ? \JaamStoreCore\Catalog\HomepageQueryService::wpProductRows($jaam_home['rails']) : [];
$jaam_rail_items = [];
foreach ($jaam_home['rails'] as $jaam_i => $jaam_rail) {
    $jaam_ids = class_exists('\\JaamStoreCore\\Catalog\\HomepageQueryService')
        ? \JaamStoreCore\Catalog\HomepageQueryService::railIds($jaam_rail, $jaam_rows)
        : [];
    // Card DTOs from core (phase 5 E); without core the rail is
    // omitted rather than rendered by a second fallback card.
    $jaam_cards = apply_filters('jaamstore_homepage_cards', [], $jaam_ids);
    $jaam_rail_items[$jaam_i] = is_array($jaam_cards) ? $jaam_cards : [];
}
$jaam_both_rails_empty = ($jaam_rail_items[0] ?? []) === [] && ($jaam_rail_items[1] ?? []) === [];

get_header();
?>
<main id="main" class="site-main home-wrap" tabindex="-1">
<?php
// Exactly one h1: hero first-slide title, else site/brand name.
$jaam_hero_h1 = '';
foreach ($jaam_home['sections'] as $jaam_section) {
    if ('hero' === $jaam_section['key']) {
        $jaam_hero_h1 = trim((string) ($jaam_home['hero_slides'][0]['title'] ?? ''));
    }
}
if ('' === $jaam_hero_h1) :
    $jaam_site_name = trim((string) ($jaam_options['brand_name'] ?? ''))
        ?: (function_exists('get_bloginfo') ? (string) get_bloginfo('name') : '');
    if ('' !== $jaam_site_name) : ?>
    <h1 class="visually-hidden"><?php echo esc_html($jaam_site_name); ?></h1>
    <?php endif;
endif;

foreach ($jaam_home['sections'] as $jaam_section) {
    switch ($jaam_section['key']) {
        case 'hero':
            // Side banners share the showcase row with the hero.
            get_template_part('template-parts/home/store-hero', null, [
                'slides' => $jaam_home['hero_slides'],
                'side_banners' => in_array('side_banners', array_column($jaam_home['sections'], 'key'), true)
                    ? $jaam_home['side_banners'] : []]);
            break;
        case 'side_banners':
            // Hero case already renders side banners in its row
            // (even with zero slides); rendering here too doubled
            // them (fix round 2). Only a hero-less layout needs
            // this standalone row.
            if (!in_array('hero', array_column($jaam_home['sections'], 'key'), true)) {
                get_template_part('template-parts/home/store-hero', null, [
                    'slides' => [], 'side_banners' => $jaam_home['side_banners']]);
            }
            break;
        case 'category_orbs':
            get_template_part('template-parts/home/category-row', null, [
                'items' => class_exists('\\JaamStoreCore\\Catalog\\HomepageQueryService')
                    ? \JaamStoreCore\Catalog\HomepageQueryService::wpCategoryOrbs($jaam_home['category_orbs'])
                    : [],
                'all_url' => (string) apply_filters('jaamstore_all_categories_url', $jaam_shop_url),
            ]);
            break;
        case 'rail_1':
        case 'rail_2':
            $jaam_i = $jaam_section['key'] === 'rail_1' ? 0 : 1;
            if (isset($jaam_home['rails'][$jaam_i])) {
                get_template_part('template-parts/home/product-rails', null, [
                    'title' => $jaam_home['rails'][$jaam_i]['title'],
                    'items' => $jaam_rail_items[$jaam_i] ?? [], 'all_url' => $jaam_shop_url]);
            }
            break;
        case 'dual_banners':
            get_template_part('template-parts/home/benefits', null, [
                'dual_banners' => $jaam_home['dual_banners'], 'benefits' => []]);
            break;
        case 'brands':
            $jaam_brands = apply_filters('jaamstore_homepage_brands', []);
            get_template_part('template-parts/home/brand-tiles', null, [
                'items' => class_exists('\\JaamStoreCore\\Catalog\\HomepageQueryService')
                    ? \JaamStoreCore\Catalog\HomepageQueryService::brandTiles(
                        is_array($jaam_brands) ? $jaam_brands : [], $jaam_shop_url,
                        $jaam_home['brand_keys'], $jaam_home['brand_items'] ?? [])
                    : []]);
            break;
        case 'magazine_benefits':
            get_template_part('template-parts/home/magazine-strip', null, [
                'title' => $jaam_home['magazine_title'],
                'items' => class_exists('\\JaamStoreCore\\Catalog\\HomepageQueryService')
                    ? \JaamStoreCore\Catalog\HomepageQueryService::wpMagazine() : []]);
            get_template_part('template-parts/home/benefits', null, [
                'benefits' => $jaam_home['benefits'], 'dual_banners' => []]);
            break;
    }
}
// Catalog note (T04, fix round 2): panel text under the home
// catalog sections; enabled + non-empty only, plain escaped
// text — the schema field finally renders.
$jaam_note = trim((string) ($jaam_options['catalog_note_text'] ?? ''));
if ((!isset($jaam_options['catalog_note_enabled'])
    || !empty($jaam_options['catalog_note_enabled']))
    && '' !== $jaam_note) : ?>
    <p class="catalog-note"><?php echo esc_html($jaam_note); ?></p>
<?php endif;
if ($jaam_both_rails_empty && current_user_can('edit_products')) : ?>
    <p class="home-admin-hint"><?php esc_html_e('هنوز محصولی برای ریل‌های صفحه اصلی نیست؛ اولین محصول را از پیشخوان اضافه کنید.', 'jaamstore'); ?></p>
<?php endif; ?>
</main>
<?php get_footer(); ?>
<?php wp_footer(); ?>
</body>
</html>
