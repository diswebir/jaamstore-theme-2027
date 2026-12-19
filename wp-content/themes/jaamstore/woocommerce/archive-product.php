<?php
declare(strict_types=1);

/**
 * Shop / product-category / facet-landing archive (phase 5 doc
 * 03, JS-P5-T13..T18).
 *
 * Server render and AJAX filter share ONE engine: the phase-3
 * catalog query (ArchiveQueryService -> QueryParams::parsePage +
 * QueryCollection + ProductCardDTO), the same payload
 * GET /wp-json/jaamstore/v1/catalog?context=catalog returns, so
 * direct load, refresh, share link and back button all agree.
 * Without core catalog wired, the classic Woo loop shell below
 * still renders (never a blank archive). Filter state truth is
 * the URL; canonical/robots are core (CatalogCanonicalUrl +
 * BrandLanding + FacetLanding), never decided here.
 *
 * Standard WooCommerce hooks fire in the default template's
 * order; the default title/result-count/ordering/pagination/
 * breadcrumb callbacks are removed because this template renders
 * those regions itself (exactly one <h1>, skip-link to #main).
 *
 * @see https://woocommerce.com/document/template-structure/
 * @package JaamStore
 * @version 8.6.0
 */

use JaamStore\Setup\Enqueue;
use JaamStore\UI\Icons;
use JaamStoreCore\Catalog\ArchiveQueryService;
use JaamStoreCore\Catalog\BrandLanding;
use JaamStoreCore\Catalog\FacetLanding;
use JaamStoreCore\Catalog\QueryCollection;
use JaamStoreCore\Migration\CatalogCanonicalUrl;

if (!defined('ABSPATH')) {
    exit;
}

$jaam_fa = static fn (int $n): string => strtr(number_format($n), [
    '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
    '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
]);

// --- Context: shop, category archive, or facet landing. --------
$jaam_landing = class_exists(FacetLanding::class)
    ? FacetLanding::current() : null;
$jaam_term = null;
if (function_exists('is_product_category') && is_product_category()
    && function_exists('get_queried_object')) {
    $jaam_queried = get_queried_object();
    $jaam_term = is_object($jaam_queried) && isset($jaam_queried->term_id)
        ? $jaam_queried : null;
}
if (null === $jaam_term && null !== $jaam_landing
    && function_exists('get_term_by')) {
    $jaam_slug = FacetLanding::baseCategorySlug(
        (string) ($jaam_landing['base_path'] ?? ''));
    if (null !== $jaam_slug) {
        $jaam_found = get_term_by('slug', $jaam_slug, 'product_cat');
        $jaam_term = is_object($jaam_found) ? $jaam_found : null;
    }
}

// --- Taxonomy archives (phase5 fix1 #5): product_tag /
// product_brand / pa_* render this template too. Brand and
// registered attributes map onto the catalog engine as a
// forced filter (path = term archive, chip not removable);
// tag and unregistered attributes fall back to the classic
// Woo loop, which the WP main query already taxonomy-filters
// — never the whole shop.
$jaam_tax_term = null;
$jaam_forced = [];
$jaam_classic_taxonomy = false;
$jaam_extra_slugs = class_exists(CatalogCanonicalUrl::class)
    ? CatalogCanonicalUrl::extraAttrSlugs() : [];
if (null === $jaam_term && null === $jaam_landing
    && function_exists('is_tax') && is_tax()
    && function_exists('get_queried_object')) {
    $jaam_queried = get_queried_object();
    if (is_object($jaam_queried) && isset($jaam_queried->term_id)) {
        $jaam_tax_term = $jaam_queried;
        $jaam_taxonomy = (string) ($jaam_queried->taxonomy ?? '');
        $jaam_term_row = ['term_id' => (int) $jaam_queried->term_id,
            'slug' => (string) $jaam_queried->slug,
            'name' => (string) $jaam_queried->name];
        $jaam_options = class_exists('JaamStoreCore\\Options\\OptionsStore')
            ? \JaamStoreCore\Options\OptionsStore::make()->get() : [];
        $jaam_brand_key = static function () use ($jaam_term_row): ?string {
            if (!class_exists('JaamStoreCore\\Catalog\\BrandResolver')) {
                return null;
            }
            $resolved = (new \JaamStoreCore\Catalog\BrandResolver())
                ->resolve(null, [$jaam_term_row], [], '');
            return $resolved['key'] ?? null;
        };
        if ('product_brand' === $jaam_taxonomy
            || $jaam_taxonomy === (string) ($jaam_options['attr_brand'] ?? '')) {
            $jaam_key = $jaam_brand_key();
            if (null !== $jaam_key) {
                $jaam_forced['brand'] = $jaam_key;
            } else {
                $jaam_classic_taxonomy = true;
            }
        } elseif ($jaam_taxonomy === (string) ($jaam_options['attr_storage'] ?? '')
            || $jaam_taxonomy === (string) ($jaam_options['attr_ram'] ?? '')) {
            $jaam_param = $jaam_taxonomy === (string) ($jaam_options['attr_storage'] ?? '')
                ? 'attr_storage' : 'attr_ram';
            $jaam_mb = class_exists('JaamStoreCore\\Catalog\\AttributeCapacity')
                ? \JaamStoreCore\Catalog\AttributeCapacity::parse(
                    (string) $jaam_queried->name)
                    ?? \JaamStoreCore\Catalog\AttributeCapacity::parse(
                        (string) $jaam_queried->slug)
                : null;
            if (null !== $jaam_mb) {
                $jaam_forced[$jaam_param] = (string) $jaam_mb;
            } else {
                $jaam_classic_taxonomy = true;
            }
        } elseif ($jaam_taxonomy === (string) ($jaam_options['attr_color'] ?? '')) {
            $jaam_forced['attr_color'] = (string) $jaam_queried->slug;
        } elseif (str_starts_with($jaam_taxonomy, 'pa_')
            && in_array(substr($jaam_taxonomy, 3), $jaam_extra_slugs, true)) {
            $jaam_forced['attr_' . substr($jaam_taxonomy, 3)]
                = (string) $jaam_queried->slug;
        } else {
            $jaam_classic_taxonomy = true; // product_tag etc.
        }
    }
}

$jaam_shop_url = function_exists('wc_get_page_permalink')
    ? (string) wc_get_page_permalink('shop') : home_url('/shop/');
if (null !== $jaam_landing) {
    $jaam_base_path = '/shop/landing/'
        . trim((string) ($jaam_landing['slug'] ?? '')) . '/';
} elseif (null !== $jaam_term && function_exists('get_term_link')) {
    $jaam_link = get_term_link($jaam_term);
    $jaam_base_path = is_string($jaam_link)
        ? (string) wp_parse_url($jaam_link, PHP_URL_PATH) : '/shop/';
} elseif (null !== $jaam_tax_term && function_exists('get_term_link')) {
    $jaam_link = get_term_link($jaam_tax_term);
    $jaam_base_path = is_string($jaam_link)
        ? (string) wp_parse_url($jaam_link, PHP_URL_PATH) : '/shop/';
} else {
    $jaam_base_path = (string) wp_parse_url($jaam_shop_url, PHP_URL_PATH);
    $jaam_base_path = '' !== $jaam_base_path ? $jaam_base_path : '/shop/';
}
$jaam_category_slug = null !== $jaam_term
    ? (string) $jaam_term->slug : null;
$jaam_page = max(1, (int) get_query_var('paged'));

// Raw page params (scalar or checkbox arrays), landing definition
// merged under the request's own extra facets.
$jaam_params = [];
foreach ((array) ($_GET ?? []) as $jaam_key => $jaam_value) { // phpcs:ignore -- read-only; lenient parse downstream
    if (is_scalar($jaam_value)) {
        $jaam_params[(string) $jaam_key] = wp_unslash((string) $jaam_value);
    } elseif (is_array($jaam_value)) {
        $jaam_params[(string) $jaam_key] = array_map(
            static fn ($v): string => is_scalar($v)
                ? wp_unslash((string) $v) : '', $jaam_value);
    }
}
if (null !== $jaam_landing) {
    foreach (FacetLanding::definitionParams($jaam_landing)
             as $jaam_key => $jaam_value) {
        if (!isset($jaam_params[$jaam_key])) {
            $jaam_params[$jaam_key] = $jaam_value;
        } else {
            $jaam_existing = is_array($jaam_params[$jaam_key])
                ? $jaam_params[$jaam_key]
                : explode(',', (string) $jaam_params[$jaam_key]);
            $jaam_params[$jaam_key] = implode(',', array_unique(array_merge(
                explode(',', $jaam_value), $jaam_existing)));
        }
    }
}
// Forced taxonomy filter wins over request params.
foreach ($jaam_forced as $jaam_fkey => $jaam_fvalue) {
    $jaam_existing = isset($jaam_params[$jaam_fkey])
        ? explode(',', is_array($jaam_params[$jaam_fkey])
            ? implode(',', $jaam_params[$jaam_fkey])
            : (string) $jaam_params[$jaam_fkey]) : [];
    $jaam_params[$jaam_fkey] = implode(',', array_unique(
        array_merge([$jaam_fvalue], array_filter($jaam_existing))));
}

// --- Query (same engine as REST catalog). ----------------------
$jaam_archive = null;
if (!$jaam_classic_taxonomy && class_exists(ArchiveQueryService::class)) {
    try {
        $jaam_service = ArchiveQueryService::live();
        if (null !== $jaam_service) {
            $jaam_archive = $jaam_service->archive(
                $jaam_params, $jaam_category_slug, $jaam_page);
        }
    } catch (Throwable $jaam_error) {
        error_log('[jaamstore] archive query failed: '
            . $jaam_error->getMessage());
        $jaam_archive = null;
    }
}

get_header();
?>
<main id="main" class="site-main" tabindex="-1">
<div class="wrap">
<?php
// Default callbacks this template replaces (hooks still fire).
remove_action('woocommerce_before_main_content', 'woocommerce_breadcrumb', 20);
remove_action('woocommerce_shop_loop_header',
    'woocommerce_product_taxonomy_archive_header', 10);
remove_action('woocommerce_before_shop_loop', 'woocommerce_result_count', 20);
remove_action('woocommerce_before_shop_loop',
    'woocommerce_catalog_ordering', 30);
remove_action('woocommerce_after_shop_loop', 'woocommerce_pagination', 10);

/**
 * Hook: woocommerce_before_main_content.
 * (Breadcrumb/title rendered below; structured data still runs.)
 */
do_action('woocommerce_before_main_content');

/**
 * Hook: woocommerce_shop_loop_header.
 */
do_action('woocommerce_shop_loop_header');

if (null === $jaam_archive) {
    // Core catalog unavailable: classic Woo loop shell (phase-1
    // contract — skip-link/#main/one h1, dynamic, no hardcode).
    ?>
    <div class="page-head"><div class="page-head-text">
        <h1><?php echo esc_html(null !== $jaam_term
            ? (string) $jaam_term->name
            : (null !== $jaam_tax_term
                ? (string) $jaam_tax_term->name
                : __('همه محصولات', 'jaamstore'))); ?></h1>
    </div></div>
    <?php
    if (function_exists('woocommerce_product_loop')
        && woocommerce_product_loop()) {
        do_action('woocommerce_before_shop_loop');
        woocommerce_product_loop_start();
        if (wc_get_loop_prop('total')) {
            while (have_posts()) {
                the_post();
                do_action('woocommerce_shop_loop');
                wc_get_template_part('content', 'product');
            }
        }
        woocommerce_product_loop_end();
        do_action('woocommerce_after_shop_loop');
    } else {
        if (function_exists('wc_print_notices')) {
            wc_print_notices();
        }
        do_action('woocommerce_no_products_found');
    }
} else {
    $jaam_query = $jaam_archive['query'];
    $jaam_meta = $jaam_archive['meta'];
    $jaam_total = (int) $jaam_meta['total'];
    $jaam_view = $jaam_archive['view'];
    $jaam_orderby = (string) ($jaam_query['orderby'] ?? 'popularity');
    if ('' === $jaam_orderby) {
        $jaam_orderby = 'popularity';
    }
    $jaam_brand_landing = class_exists(BrandLanding::class)
        ? BrandLanding::current() : null;
    $jaam_search = trim((string) ($jaam_query['q'] ?? ''));

    // Title: landing record > search > category > shop.
    if (null !== $jaam_landing
        && '' !== trim((string) ($jaam_landing['title'] ?? ''))) {
        $jaam_title = trim((string) $jaam_landing['title']);
    } elseif (null !== $jaam_brand_landing
        && 'eligible' === ($jaam_brand_landing['reason'] ?? '')
        && !empty($jaam_brand_landing['h1'])) {
        $jaam_title = (string) $jaam_brand_landing['h1'];
    } elseif ('' !== $jaam_search) {
        $jaam_title = sprintf(
            /* translators: %s: search query */
            __('نتایج جستجو برای «%s»', 'jaamstore'), $jaam_search);
    } elseif (null !== $jaam_term) {
        $jaam_title = (string) $jaam_term->name;
    } elseif (null !== $jaam_tax_term) {
        $jaam_title = (string) $jaam_tax_term->name;
    } else {
        $jaam_title = __('همه محصولات', 'jaamstore');
    }

    // Breadcrumb trail: real category hierarchy.
    $jaam_crumbs = [['label' => __('فروشگاه', 'jaamstore'),
                     'url' => $jaam_shop_url]];
    if (null !== $jaam_term) {
        $jaam_ancestors = function_exists('get_ancestors')
            ? array_reverse(get_ancestors(
                (int) $jaam_term->term_id, 'product_cat')) : [];
        foreach ($jaam_ancestors as $jaam_ancestor_id) {
            $jaam_ancestor = get_term((int) $jaam_ancestor_id, 'product_cat');
            if (is_object($jaam_ancestor)) {
                $jaam_crumbs[] = ['label' => (string) $jaam_ancestor->name,
                    'url' => (string) get_term_link($jaam_ancestor)];
            }
        }
        $jaam_crumbs[] = ['label' => (string) $jaam_term->name, 'url' => ''];
    } elseif (null !== $jaam_tax_term) {
        $jaam_crumbs[] = ['label' => (string) $jaam_tax_term->name, 'url' => ''];
    } elseif (null !== $jaam_landing) {
        $jaam_crumbs[] = ['label' => $jaam_title, 'url' => ''];
    } else {
        $jaam_crumbs = [['label' => __('فروشگاه', 'jaamstore'), 'url' => '']];
    }
    get_template_part('template-parts/ui/crumbs', null,
        ['items' => $jaam_crumbs]);

    // Subcategory capsule strip: children, else siblings with the
    // current one highlighted; shop shows top-level categories.
    $jaam_counts = ArchiveQueryService::categoryCounts();
    $jaam_strip_terms = [];
    if (function_exists('get_terms')) {
        $jaam_parent = 0;
        if (null !== $jaam_term) {
            $jaam_children = get_terms(['taxonomy' => 'product_cat',
                'parent' => (int) $jaam_term->term_id, 'hide_empty' => false]);
            $jaam_parent = is_array($jaam_children) && [] !== $jaam_children
                ? (int) $jaam_term->term_id : (int) $jaam_term->parent;
        }
        $jaam_found_terms = get_terms(['taxonomy' => 'product_cat',
            'parent' => $jaam_parent, 'hide_empty' => false,
            'orderby' => 'menu_order', 'order' => 'ASC']);
        if (is_array($jaam_found_terms)) {
            foreach ($jaam_found_terms as $jaam_strip_term) {
                if (($jaam_counts[(int) $jaam_strip_term->term_id] ?? 0) > 0
                    || (null !== $jaam_term
                        && (int) $jaam_strip_term->term_id
                            === (int) $jaam_term->term_id)) {
                    $jaam_strip_terms[] = $jaam_strip_term;
                }
            }
        }
    }

    // URL builder on the canonical contract (never hand-rolled).
    $jaam_flat_params = [];
    foreach ($jaam_params as $jaam_key => $jaam_value) {
        $jaam_flat_params[$jaam_key] = is_array($jaam_value)
            ? implode(',', $jaam_value) : (string) $jaam_value;
    }
    $jaam_url = static fn (array $params, int $page = 1): string =>
        CatalogCanonicalUrl::build(
            $jaam_base_path, $params, $page, $jaam_extra_slugs);
    $jaam_chip_url = static function (array $chip) use (
        $jaam_flat_params, $jaam_url): string {
        $params = $jaam_flat_params;
        foreach (QueryCollection::chipRemovalParams($chip) as $param) {
            if ('s' === $param || 'q' === $param) {
                unset($params['s']);
            } elseif (isset($params[$param])
                && !in_array($param,
                    ['min_price', 'max_price', 'in_stock', 'inquiry'], true)) {
                $values = array_values(array_diff(
                    explode(',', (string) $params[$param]),
                    [(string) $chip['value']]));
                if ([] === $values) {
                    unset($params[$param]);
                } else {
                    $params[$param] = implode(',', $values);
                }
            } else {
                unset($params[$param]);
            }
        }
        return $jaam_url($params);
    };

    $jaam_price_ceiling = ArchiveQueryService::priceCeiling(
        null !== $jaam_term ? (int) $jaam_term->term_id : null);
    $jaam_filters = $jaam_query['filters'];

    // Filter form renderer (desktop sidebar + mobile sheet share
    // one markup contract; sheet is draft until «اعمال»).
    $jaam_render_form = static function (string $which) use (
        $jaam_archive, $jaam_base_path, $jaam_flat_params, $jaam_filters,
        $jaam_price_ceiling, $jaam_fa, $jaam_search, $jaam_orderby,
        $jaam_meta, $jaam_view): void {
        $groupParam = ['brand' => 'brand', 'storage' => 'attr_storage',
            'ram' => 'attr_ram', 'color' => 'attr_color'];
        ?>
        <form class="filter-form" method="get"
              action="<?php echo esc_url($jaam_base_path); ?>"
              data-filter-form="<?php echo esc_attr($which); ?>">
            <div class="filter-top">
                <strong><?php echo Icons::get('sliders-horizontal', 18); // phpcs:ignore -- registry SVG ?>
                    <?php esc_html_e('فیلترها', 'jaamstore'); ?></strong>
                <?php if ('sheet' === $which) : ?>
                <button type="button" data-close-sheet>
                    <?php esc_html_e('بستن', 'jaamstore'); ?></button>
                <?php endif; ?>
            </div>
            <?php if ('' !== $jaam_search) : ?>
            <input type="hidden" name="s"
                   value="<?php echo esc_attr($jaam_search); ?>">
            <?php endif; ?>
            <?php if ('popularity' !== $jaam_orderby) : ?>
            <input type="hidden" name="orderby"
                   value="<?php echo esc_attr($jaam_orderby); ?>">
            <?php endif; ?>
            <?php if (60 === (int) $jaam_meta['per_page']) : ?>
            <input type="hidden" name="per_page" value="60">
            <?php endif; ?>
            <?php if ('list' === $jaam_view) : ?>
            <input type="hidden" name="view" value="list">
            <?php endif; ?>
            <label class="toggle-line">
                <span><?php esc_html_e('فقط کالاهای موجود', 'jaamstore'); ?></span>
                <input type="checkbox" name="in_stock" value="1"
                    <?php checked(!empty($jaam_filters['in_stock'])); ?>>
            </label>
            <label class="toggle-line">
                <span><?php esc_html_e('فقط استعلامی', 'jaamstore'); ?></span>
                <input type="checkbox" name="inquiry" value="1"
                    <?php checked(!empty($jaam_filters['inquiry'])); ?>>
            </label>
            <?php foreach ($jaam_archive['facets'] as $jaam_group) :
                $jaam_key = (string) $jaam_group['key'];
                $jaam_param = $groupParam[$jaam_key]
                    ?? (str_starts_with($jaam_key, 'attr:')
                        ? 'attr_' . substr($jaam_key, 5) : null);
                if (null === $jaam_param) {
                    continue; // category = strip; inquiry = toggle
                }
                $jaam_options = (array) $jaam_group['options'];
                if ([] === $jaam_options) {
                    continue; // no value in scope: group hidden (§2.4)
                }
                ?>
            <details class="filter-group" open
                     data-facet-group="<?php echo esc_attr($jaam_key); ?>">
                <summary><?php echo esc_html((string) $jaam_group['label']); ?></summary>
                <?php if (count($jaam_options) > 12) : ?>
                <input type="search" data-group-search
                       placeholder="<?php esc_attr_e('جستجو در این گروه', 'jaamstore'); ?>"
                       aria-label="<?php echo esc_attr(sprintf(
                           /* translators: %s: filter group label */
                           __('جستجو در %s', 'jaamstore'),
                           (string) $jaam_group['label'])); ?>">
                <?php endif; ?>
                <div class="filter-options">
                <?php foreach ($jaam_options as $jaam_i => $jaam_option) : ?>
                    <label<?php echo $jaam_i >= 12
                        ? ' hidden data-more-option="1"' : ''; ?>>
                        <input type="checkbox"
                               name="<?php echo esc_attr($jaam_param); ?>[]"
                               value="<?php echo esc_attr((string) $jaam_option['value']); ?>"
                            <?php checked(!empty($jaam_option['selected'])); ?>>
                        <span><?php echo esc_html((string) $jaam_option['label']); ?>
                            (<?php echo esc_html($jaam_fa((int) $jaam_option['count'])); ?>)</span>
                    </label>
                <?php endforeach; ?>
                </div>
                <?php if (count($jaam_options) > 12) : ?>
                <button type="button" class="text-action" data-show-more>
                    <?php esc_html_e('نمایش بیشتر', 'jaamstore'); ?></button>
                <?php endif; ?>
            </details>
            <?php endforeach; ?>
            <details class="filter-group" open data-facet-group="price">
                <summary><?php esc_html_e('بازه قیمت (تومان)', 'jaamstore'); ?></summary>
                <div class="amount-inputs">
                    <label><?php esc_html_e('از', 'jaamstore'); ?>
                        <input type="text" inputmode="numeric" name="min_price"
                               data-price-input
                               value="<?php echo esc_attr(null !== $jaam_filters['min_price']
                                   ? $jaam_fa((int) $jaam_filters['min_price']) : ''); ?>"
                               placeholder="۰">
                    </label>
                    <label><?php esc_html_e('تا', 'jaamstore'); ?>
                        <input type="text" inputmode="numeric" name="max_price"
                               data-price-input
                               value="<?php echo esc_attr(null !== $jaam_filters['max_price']
                                   ? $jaam_fa((int) $jaam_filters['max_price']) : ''); ?>"
                               placeholder="<?php echo esc_attr(null !== $jaam_price_ceiling
                                   ? $jaam_fa($jaam_price_ceiling) : ''); ?>">
                    </label>
                    <button type="submit" class="button" data-price-apply>
                        <?php esc_html_e('اعمال بازه قیمت', 'jaamstore'); ?></button>
                </div>
            </details>
            <?php if ('desktop' === $which) : ?>
            <noscript><button type="submit" class="button yellow">
                <?php esc_html_e('اعمال فیلترها', 'jaamstore'); ?></button></noscript>
            <?php endif; ?>
        </form>
        <?php
    };

    // Route JS (archive-filters + product-card) is Enqueue's.
    ?>
    <div data-jaam-archive
         data-rest-url="<?php echo esc_url(rest_url('jaamstore/v1/catalog')); ?>"
         data-base-path="<?php echo esc_attr($jaam_base_path); ?>"
         data-category="<?php echo esc_attr((string) $jaam_category_slug); ?>"
         data-forced="<?php echo esc_attr((string) wp_json_encode($jaam_forced)); ?>"
         data-extra-attrs="<?php echo esc_attr(implode(',', $jaam_extra_slugs)); ?>">
        <div class="page-head"><div class="page-head-text">
            <h1><?php echo esc_html($jaam_title); ?></h1>
            <p data-archive-total><?php echo esc_html(sprintf(
                /* translators: %s: product count */
                __('%s محصول', 'jaamstore'), $jaam_fa($jaam_total))); ?></p>
        </div></div>
        <?php
        $jaam_intro = null !== $jaam_landing
            ? (string) ($jaam_landing['body_html'] ?? '')
            : (null !== $jaam_brand_landing
                && 'eligible' === ($jaam_brand_landing['reason'] ?? '')
                ? (string) ($jaam_brand_landing['body_html'] ?? '') : '');
        if ('' !== trim(wp_strip_all_tags($jaam_intro))) : ?>
        <div class="archive-intro"><?php echo wp_kses_post($jaam_intro); ?></div>
        <?php endif; ?>
        <?php if ([] !== $jaam_strip_terms) : ?>
        <nav class="category-strip"
             aria-label="<?php esc_attr_e('زیردسته‌ها', 'jaamstore'); ?>">
            <?php foreach ($jaam_strip_terms as $jaam_strip_term) : ?>
            <a href="<?php echo esc_url((string) get_term_link($jaam_strip_term)); ?>"
               <?php echo null !== $jaam_term
                   && (int) $jaam_strip_term->term_id === (int) $jaam_term->term_id
                   ? 'aria-current="page"' : ''; ?>>
                <?php echo esc_html((string) $jaam_strip_term->name); ?>
            </a>
            <?php endforeach; ?>
        </nav>
        <?php endif; ?>
        <div class="applied-filters" data-archive-chips
             <?php echo count($jaam_archive['chips']) <= count($jaam_forced)
                 ? 'hidden' : ''; ?>>
            <?php
            // Forced taxonomy chip is the archive itself: not removable.
            $jaam_chips = array_values(array_filter(
                $jaam_archive['chips'],
                static function (array $chip) use ($jaam_forced): bool {
                    foreach ($jaam_forced as $fkey => $fvalue) {
                        $facet = 'brand' === $fkey ? 'brand'
                            : (str_starts_with($fkey, 'attr_')
                                ? substr($fkey, 5) : $fkey);
                        if (($chip['facet_key'] ?? '') === $facet
                            && (string) ($chip['value'] ?? '') === $fvalue) {
                            return false;
                        }
                        if (str_starts_with((string) ($chip['facet_key'] ?? ''), 'attr:')
                            && 'attr_' . substr((string) $chip['facet_key'], 5) === $fkey
                            && (string) ($chip['value'] ?? '') === $fvalue) {
                            return false;
                        }
                    }
                    return true;
                }));
            $jaam_visible_chips = count($jaam_chips) > 8
                ? array_slice($jaam_chips, 0, 7) : $jaam_chips;
            foreach ($jaam_visible_chips as $jaam_chip) : ?>
            <a class="chip" href="<?php echo esc_url($jaam_chip_url($jaam_chip)); ?>"
               data-chip-key="<?php echo esc_attr($jaam_chip['facet_key']); ?>"
               data-chip-value="<?php echo esc_attr($jaam_chip['value']); ?>"
               aria-label="<?php echo esc_attr(sprintf(
                   /* translators: %s: filter label */
                   __('حذف فیلتر %s', 'jaamstore'), $jaam_chip['label'])); ?>">
                <?php echo esc_html($jaam_chip['label']); ?> ×</a>
            <?php endforeach; ?>
            <?php if (count($jaam_chips) > 8) : ?>
            <span class="chips-more"><?php echo esc_html(sprintf(
                /* translators: %s: hidden filter count */
                __('+%s فیلتر دیگر', 'jaamstore'),
                $jaam_fa(count($jaam_chips) - 7))); ?></span>
            <?php endif; ?>
            <?php if ([] !== $jaam_chips) : ?>
            <a href="<?php echo esc_url($jaam_url(array_intersect_key(
                    $jaam_flat_params,
                    array_flip(['orderby', 'per_page', 'view'])))); ?>"
               data-clear-all="1"><?php esc_html_e('حذف همه', 'jaamstore'); ?></a>
            <?php endif; ?>
        </div>
        <div class="listing-layout">
            <aside class="filter-side"
                   aria-label="<?php esc_attr_e('فیلترهای فروشگاه', 'jaamstore'); ?>">
                <?php $jaam_render_form('desktop'); ?>
            </aside>
            <section class="listing-main" data-archive-main aria-busy="false">
                <?php do_action('woocommerce_before_shop_loop'); ?>
                <div class="results-toolbar">
                    <button type="button" class="filter-toggle"
                            data-open-filters aria-haspopup="dialog">
                        <?php echo Icons::get('list-filter', 18); // phpcs:ignore -- registry SVG ?>
                        <?php esc_html_e('فیلترها', 'jaamstore'); ?>
                    </button>
                    <div class="sort-choices" role="group"
                         aria-label="<?php esc_attr_e('مرتب‌سازی', 'jaamstore'); ?>">
                        <span><?php echo Icons::get('arrow-up-down', 16); // phpcs:ignore -- registry SVG ?>
                            <?php esc_html_e('مرتب‌سازی:', 'jaamstore'); ?></span>
                        <?php foreach ([
                            'popularity' => __('پیشنهادی', 'jaamstore'),
                            'date' => __('جدیدترین', 'jaamstore'),
                            'price' => __('ارزان‌ترین', 'jaamstore'),
                            'price-desc' => __('گران‌ترین', 'jaamstore'),
                        ] as $jaam_sort => $jaam_label) : ?>
                        <a href="<?php echo esc_url($jaam_url(array_merge(
                                $jaam_flat_params,
                                ['orderby' => $jaam_sort]))); ?>"
                           data-orderby="<?php echo esc_attr($jaam_sort); ?>"
                           aria-pressed="<?php echo $jaam_sort === $jaam_orderby
                               ? 'true' : 'false'; ?>"
                           role="button"><?php echo esc_html($jaam_label); ?></a>
                        <?php endforeach; ?>
                    </div>
                    <label class="mobile-sort">
                        <?php esc_html_e('مرتب‌سازی', 'jaamstore'); ?>
                        <select data-mobile-sort>
                            <?php foreach ([
                                'popularity' => __('پیشنهادی', 'jaamstore'),
                                'date' => __('جدیدترین', 'jaamstore'),
                                'price' => __('ارزان‌ترین', 'jaamstore'),
                                'price-desc' => __('گران‌ترین', 'jaamstore'),
                            ] as $jaam_sort => $jaam_label) : ?>
                            <option value="<?php echo esc_attr($jaam_sort); ?>"
                                <?php selected($jaam_sort, $jaam_orderby); ?>>
                                <?php echo esc_html($jaam_label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="per-page">
                        <?php esc_html_e('تعداد در صفحه', 'jaamstore'); ?>
                        <select data-per-page>
                            <option value="24"
                                <?php selected(24, (int) $jaam_meta['per_page']); ?>>
                                <?php echo esc_html($jaam_fa(24)); ?></option>
                            <option value="60"
                                <?php selected(60, (int) $jaam_meta['per_page']); ?>>
                                <?php echo esc_html($jaam_fa(60)); ?></option>
                        </select>
                    </label>
                    <div class="view-modes" role="group"
                         aria-label="<?php esc_attr_e('نمای نمایش', 'jaamstore'); ?>">
                        <a class="icon-button" role="button"
                           href="<?php echo esc_url($jaam_url(array_merge(
                               $jaam_flat_params, ['view' => 'grid']),
                               $jaam_page)); ?>"
                           data-view-value="grid"
                           aria-pressed="<?php echo 'grid' === $jaam_view
                               ? 'true' : 'false'; ?>"
                           aria-label="<?php esc_attr_e('نمای شبکه‌ای', 'jaamstore'); ?>">
                            <?php echo Icons::get('layout-grid', 18); // phpcs:ignore -- registry SVG ?></a>
                        <a class="icon-button" role="button"
                           href="<?php echo esc_url($jaam_url(array_merge(
                               $jaam_flat_params, ['view' => 'list']),
                               $jaam_page)); ?>"
                           data-view-value="list"
                           aria-pressed="<?php echo 'list' === $jaam_view
                               ? 'true' : 'false'; ?>"
                           aria-label="<?php esc_attr_e('نمای لیستی', 'jaamstore'); ?>">
                            <?php echo Icons::get('list', 18); // phpcs:ignore -- registry SVG ?></a>
                    </div>
                </div>
                <p class="visually-hidden" data-archive-status
                   aria-live="polite"></p>
                <div class="product-grid shop-product-grid<?php
                    echo 'list' === $jaam_view ? ' as-list' : ''; ?>"
                     data-archive-grid
                     <?php echo 0 === $jaam_total ? 'hidden' : ''; ?>>
                    <?php foreach ($jaam_archive['items'] as $jaam_i => $jaam_card) :
                        // Woo shop-loop hook per product (plugins);
                        // global product is the card's product.
                        if (function_exists('wc_get_product')) {
                            $GLOBALS['product'] = wc_get_product(
                                (int) ($jaam_card['id'] ?? 0));
                        }
                        do_action('woocommerce_shop_loop');
                        get_template_part(
                            'template-parts/catalog/product-card',
                            null, ['card' => $jaam_card,
                                // First row eager; first card LCP.
                                'eager' => $jaam_i < 4,
                                'fetch_priority' => 0 === $jaam_i,
                                'cart_url' => function_exists('wc_get_cart_url')
                                    ? (string) wc_get_cart_url() : '']);
                    endforeach; ?>
                </div>
                <?php // AJAX card skeleton: JS clones + fills this
                // exact card B markup (parity without a second
                // DOM builder in the JS budget). ?>
                <template data-jaam-card-template>
                    <article class="product-card" data-jaam-product-card>
                        <div class="card-visual">
                            <a class="product-image" tabindex="-1" aria-hidden="true"><img width="600" height="600" decoding="async" alt=""><span class="card-placeholder" aria-hidden="true"><?php echo Icons::get('smartphone', 44); // phpcs:ignore -- registry SVG ?></span></a>
                            <span class="card-badge"></span>
                            <div class="swatches" role="img"></div>
                            <div class="card-actions">
                                <button type="button" class="icon-button favorite-action" data-jaam-card-action="favorite" aria-pressed="false"><?php echo Icons::get('heart', 20); // phpcs:ignore -- registry SVG ?></button>
                                <button type="button" class="icon-button compare-action" data-jaam-card-action="compare" aria-pressed="false"><?php echo Icons::get('arrow-right-left', 20); // phpcs:ignore -- registry SVG ?></button>
                            </div>
                        </div>
                        <div class="card-data">
                            <h3><a></a></h3>
                            <p class="card-subtitle"></p>
                            <p class="card-rating" role="img"><span data-rating-value></span> <small></small></p>
                        </div>
                        <div class="product-bottom">
                            <span class="money money--inquiry" data-state-label></span>
                            <span class="card-price"><span class="card-price-from">از</span><span class="money"><b></b><small>تومان</small></span><s class="card-regular"><span class="money"><b></b><small>تومان</small></span></s></span>
                            <button type="button" class="add-button" data-jaam-card-action="cart"><?php echo Icons::get('shopping-cart', 20); // phpcs:ignore -- registry SVG ?></button>
                            <a class="go-detail card-choose">انتخاب گزینه‌ها</a>
                            <a class="go-detail" data-detail-link><?php echo Icons::get('arrow-left', 20); // phpcs:ignore -- registry SVG ?></a>
                        </div>
                    </article>
                </template>
                <div data-archive-empty <?php echo $jaam_total > 0 ? 'hidden' : ''; ?>>
                    <?php get_template_part('template-parts/ui/empty-state',
                        null, [
                            'icon' => 'search-x',
                            'title' => __('محصولی با این فیلترها پیدا نشد.', 'jaamstore'),
                            'text' => __('فیلترها را کمتر کنید یا دسته دیگری را ببینید.', 'jaamstore'),
                            'action_label' => __('حذف همه فیلترها', 'jaamstore'),
                            'action_url' => $jaam_url([]),
                        ]); ?>
                </div>
                <nav class="pages-links" data-archive-pages
                     aria-label="<?php esc_attr_e('صفحه‌بندی', 'jaamstore'); ?>"
                     <?php echo (int) $jaam_meta['total_pages'] <= 1
                         ? 'hidden' : ''; ?>>
                    <?php
                    $jaam_total_pages = (int) $jaam_meta['total_pages'];
                    $jaam_wanted = array_values(array_unique(array_filter(
                        [1, 2, $jaam_page - 1, $jaam_page, $jaam_page + 1,
                         $jaam_total_pages - 1, $jaam_total_pages],
                        static fn (int $p): bool => $p >= 1
                            && $p <= $jaam_total_pages)));
                    sort($jaam_wanted);
                    $jaam_previous = 0;
                    foreach ($jaam_wanted as $jaam_p) :
                        if ($jaam_previous && $jaam_p - $jaam_previous > 1) {
                            echo '<span aria-hidden="true">…</span>';
                        }
                        $jaam_previous = $jaam_p;
                        ?>
                    <a href="<?php echo esc_url(
                            $jaam_url($jaam_flat_params, $jaam_p)); ?>"
                       data-page="<?php echo $jaam_p; ?>"
                       <?php echo $jaam_p === $jaam_page
                           ? 'aria-current="page"' : ''; ?>>
                        <?php echo esc_html($jaam_fa($jaam_p)); ?></a>
                    <?php endforeach; ?>
                </nav>
                <?php do_action('woocommerce_after_shop_loop'); ?>
            </section>
        </div>
        <?php $jaam_desc_term = $jaam_term ?? $jaam_tax_term;
        if (null !== $jaam_desc_term
            && '' !== trim((string) $jaam_desc_term->description)) : ?>
        <div class="archive-description">
            <?php echo wp_kses_post(wpautop((string) $jaam_desc_term->description)); ?>
        </div>
        <?php endif; ?>
        <dialog class="filter-sheet modal" data-filter-sheet
                aria-label="<?php esc_attr_e('فیلترهای فروشگاه', 'jaamstore'); ?>">
            <?php $jaam_render_form('sheet'); ?>
            <div class="mobile-filter-foot">
                <button type="button" class="button yellow"
                        data-apply-filters>
                    <?php esc_html_e('اعمال فیلترها', 'jaamstore'); ?>
                    <span data-apply-count></span>
                </button>
            </div>
        </dialog>
    </div>
    <?php
}

/**
 * Hook: woocommerce_after_main_content.
 */
do_action('woocommerce_after_main_content');
?>
</div>
</main>
<?php
/**
 * Hook: woocommerce_sidebar.
 * (Classic widget area via sidebar-shop.php; the filter sidebar
 * above is the archive's own — widgets render after the listing.)
 */
do_action('woocommerce_sidebar');
get_footer();
wp_footer();
?>
</body>
</html>
