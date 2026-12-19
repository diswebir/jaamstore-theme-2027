<?php
declare(strict_types=1);

/**
 * Single product (JS-P5-T23, plan 05/04 §2): three-column layout,
 * variation state machine, buy box + mobile sticky bar, specs /
 * about / reviews, related rail. Price/stock/button truth is
 * VariationStateService (variable) or its simple twin; inquiry
 * never renders a price or buy form. Canonical is always the base
 * product URL without variation parameters (§2.2).
 *
 * @package JaamStore
 * @version 1.6.4
 */

if (!defined('ABSPATH')) {
    exit;
}
$jaam_product = function_exists('wc_get_product') ? wc_get_product(get_the_ID()) : null;
if (!is_object($jaam_product)) {
    get_header();
    echo '<main id="main" class="site-main" tabindex="-1">';
    while (have_posts()) {
        the_post();
        wc_get_template_part('content', 'single-product');
    }
    echo '</main>';
    get_footer();
    wp_footer();
    echo '</body></html>';
    return;
}
$jaam_id = (int) $jaam_product->get_id();
$jaam_type = method_exists($jaam_product, 'get_type')
    ? (string) $jaam_product->get_type() : 'simple';
$jaam_permalink = (string) get_permalink($jaam_id);
$jaam_options = class_exists('JaamStoreCore\\Options\\OptionsStore')
    ? \JaamStoreCore\Options\OptionsStore::make()->get() : [];
// THE inquiry wall (core): grouped parent with a bad child
// (inquiry/hidden/search-only/non-public) is inquiry here too.
// Without core the wall cannot be verified, so a grouped
// product with children fails closed (inquiry, no price) —
// never fail-open on the synced aggregate (fix round 2).
$jaam_inquiry = class_exists('JaamStoreCore\\Catalog\\IndexWooSource')
    ? \JaamStoreCore\Catalog\IndexWooSource::isInquiryProduct(
        $jaam_product, $jaam_id, $jaam_type)
    : ('inquiry' === (string) get_post_meta($jaam_id, '_jaam_price_mode', true)
        || ('grouped' === $jaam_type
            && method_exists($jaam_product, 'get_children')
            && [] !== (array) $jaam_product->get_children()));
$GLOBALS['product'] = $jaam_product; // Woo hooks/structured data
$jaam_money = static function (object $p, string $method): ?int {
    $value = method_exists($p, $method) ? $p->$method() : null;
    return is_numeric($value) && (float) $value > 0 ? (int) round((float) $value) : null;
};
$jaam_selection = [];
$jaam_groups = [];
$jaam_option_states = [];
$jaam_grouped_children = [];
$jaam_payload = ['groups' => [], 'variations' => [], 'inquiry' => $jaam_inquiry];
$jaam_service = 'variable' === $jaam_type
    && class_exists('JaamStoreCore\\Catalog\\VariationStateService')
    ? \JaamStoreCore\Catalog\VariationStateService::fromProduct($jaam_product) : null;
if (null !== $jaam_service) {
    $jaam_url_selection = [];
    foreach ($jaam_service->groups() as $jaam_group) {
        $jaam_param = 'attribute_' . $jaam_group['key'];
        if (isset($_GET[$jaam_param]) && is_scalar($_GET[$jaam_param])) {
            $jaam_url_selection[$jaam_group['key']] =
                sanitize_text_field(wp_unslash((string) $_GET[$jaam_param]));
        }
    }
    $jaam_initial = $jaam_service->initialSelection($jaam_url_selection,
        method_exists($jaam_product, 'get_default_attributes')
            ? (array) $jaam_product->get_default_attributes() : []);
    $jaam_selection = $jaam_initial['selection'];
    $jaam_state = $jaam_service->state($jaam_selection);
    $jaam_state['invalid_url'] = !empty($jaam_initial['invalid_url']);
    $jaam_groups = $jaam_service->groups();
    $jaam_option_states = $jaam_service->optionStates($jaam_selection);
    $jaam_payload = $jaam_service->payload();
} elseif ('grouped' === $jaam_type && method_exists($jaam_product, 'get_children')) {
    if ($jaam_inquiry) {
        // Child list/prices never render for a walled parent.
        $jaam_state = ['status' => 'inquiry', 'price_toman' => null,
            'price_min' => null, 'price_max' => null,
            'in_stock' => false, 'can_buy' => false,
            'variation_id' => null, 'qty_min' => 1, 'qty_max' => null];
        $jaam_payload['inquiry'] = true;
    } else {
        $jaam_prices = [];
        foreach ((array) $jaam_product->get_children() as $jaam_child_id) {
            $jaam_child = wc_get_product((int) $jaam_child_id);
            if (!is_object($jaam_child)
                || (class_exists('JaamStoreCore\\Catalog\\IndexWooSource')
                    && !\JaamStoreCore\Catalog\IndexWooSource::childListable($jaam_child))) {
                continue; // hidden/search-only child never listed
            }
            $jaam_child_price = $jaam_money($jaam_child, 'get_price');
            if (null !== $jaam_child_price) {
                $jaam_prices[] = $jaam_child_price;
            }
            $jaam_grouped_children[] = [
                'title' => (string) $jaam_child->get_name(),
                'url' => (string) get_permalink((int) $jaam_child_id),
                'price_toman' => $jaam_child_price,
                'is_inquiry' => null === $jaam_child_price,
                'in_stock' => (bool) $jaam_child->is_in_stock(),
            ];
        }
        $jaam_state = ['status' => [] === $jaam_prices ? 'inquiry' : 'unavailable',
            'price_toman' => null,
            'price_min' => [] === $jaam_prices ? null : min($jaam_prices),
            'price_max' => [] === $jaam_prices ? null : max($jaam_prices),
            'in_stock' => [] !== $jaam_prices, 'can_buy' => false,
            'variation_id' => null, 'qty_min' => 1, 'qty_max' => null];
        $jaam_payload['inquiry'] = 'inquiry' === $jaam_state['status'];
    }
} else {
    $jaam_price = $jaam_inquiry ? null : $jaam_money($jaam_product, 'get_price');
    $jaam_regular = $jaam_inquiry ? null : $jaam_money($jaam_product, 'get_regular_price');
    $jaam_in_stock = (bool) $jaam_product->is_in_stock();
    $jaam_purchasable = !$jaam_inquiry && null !== $jaam_price
        && (bool) $jaam_product->is_purchasable();
    $jaam_can_buy = $jaam_purchasable && $jaam_in_stock;
    $jaam_qty = class_exists('JaamStoreCore\\Catalog\\VariationStateService')
        ? \JaamStoreCore\Catalog\VariationStateService::qtyLimits($jaam_product)
        : ['qty_min' => 1, 'qty_max' => null];
    $jaam_state = ['status' => $jaam_inquiry ? 'inquiry'
            : ($jaam_can_buy ? 'matched' : 'unavailable'),
        'price_toman' => $jaam_price, 'regular_price_toman' => $jaam_regular,
        'price_min' => $jaam_price, 'price_max' => $jaam_price,
        'in_stock' => $jaam_in_stock, 'can_buy' => $jaam_can_buy,
        'variation_id' => null] + $jaam_qty;
    $jaam_payload['simple'] = ['price_toman' => $jaam_price,
        'regular_price_toman' => $jaam_regular, 'in_stock' => $jaam_in_stock,
        'purchasable' => $jaam_purchasable] + $jaam_qty;
}
add_filter('get_canonical_url', static fn (): string => $jaam_permalink);
// Route CSS/JS (single-product + variation/gallery/sticky/
// reviews/product-card) is Enqueue's budget-guarded path.
// Gallery: main + gallery ids, max 10; animated = static size frame.
$jaam_image_ids = [];
if ((int) $jaam_product->get_image_id() > 0) {
    $jaam_image_ids[] = (int) $jaam_product->get_image_id();
}
foreach ((array) $jaam_product->get_gallery_image_ids() as $jaam_gid) {
    $jaam_image_ids[] = (int) $jaam_gid;
}
$jaam_images = [];
foreach (array_slice(array_values(array_unique($jaam_image_ids)), 0, 10) as $jaam_iid) {
    $jaam_src = wp_get_attachment_image_src($jaam_iid, 'large');
    $jaam_thumb = wp_get_attachment_image_src($jaam_iid, 'thumbnail');
    if (is_array($jaam_src) && '' !== (string) ($jaam_src[0] ?? '')) {
        $jaam_images[] = ['src' => (string) $jaam_src[0],
            'thumb_src' => is_array($jaam_thumb)
                ? (string) ($jaam_thumb[0] ?? '') : '',
            'thumb_srcset' => function_exists('wp_get_attachment_image_srcset')
                ? (string) wp_get_attachment_image_srcset($jaam_iid, 'thumbnail') : '',
            'srcset' => function_exists('wp_get_attachment_image_srcset')
                ? (string) wp_get_attachment_image_srcset($jaam_iid, 'large') : '',
            'sizes' => function_exists('wp_get_attachment_image_sizes')
                ? (string) wp_get_attachment_image_sizes($jaam_iid, 'large') : '',
            'alt' => (string) get_post_meta($jaam_iid, '_wp_attachment_image_alt', true),
            'width' => (int) ($jaam_src[1] ?? 800), 'height' => (int) ($jaam_src[2] ?? 800)];
    }
}
$jaam_brand = null;
foreach (['product_brand', (string) ($jaam_options['attr_brand'] ?? '')] as $jaam_tax) {
    if ('' === $jaam_tax) {
        continue;
    }
    $jaam_terms = wp_get_post_terms($jaam_id, $jaam_tax);
    if (is_array($jaam_terms) && [] !== $jaam_terms && is_object($jaam_terms[0])) {
        $jaam_brand = ['name' => (string) $jaam_terms[0]->name,
            'url' => (string) get_term_link($jaam_terms[0])];
        break;
    }
}
$jaam_sku = trim((string) $jaam_product->get_sku());
if (!empty($jaam_state['sku'])) {
    $jaam_sku = (string) $jaam_state['sku'];
}
$jaam_sku_display = strtr('' !== $jaam_sku ? $jaam_sku : (string) $jaam_id,
    ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
     '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
$jaam_subtitle = trim((string) get_post_meta($jaam_id, '_jaam_caption', true));
$jaam_spec_groups = [];
if (class_exists('JaamStoreCore\\Catalog\\IndexWooSource')
    && class_exists('JaamStoreCore\\Catalog\\DtoProductAdapter')) {
    $jaam_source = (new \JaamStoreCore\Catalog\IndexWooSource())->product($jaam_id);
    if (is_array($jaam_source)) {
        $jaam_config = array_intersect_key($jaam_options, array_flip(
            ['attr_brand', 'attr_storage', 'attr_ram', 'attr_color',
             'filter_attributes', 'spec_groups']));
        $jaam_spec_groups = (new \JaamStoreCore\Catalog\DtoProductAdapter())
            ->detail($jaam_source, $jaam_config)->specGroups;
    }
}
$jaam_key_features = [];
foreach ($jaam_spec_groups as $jaam_group) {
    foreach ((array) ($jaam_group['rows'] ?? []) as $jaam_row) {
        if ('' !== trim((string) ($jaam_row['value'] ?? ''))) {
            $jaam_key_features[] = $jaam_row;
        }
        if (count($jaam_key_features) >= 6) {
            break 2;
        }
    }
}
$jaam_has_specs = [] !== array_filter($jaam_spec_groups,
    static fn ($g): bool => [] !== ($g['rows'] ?? []));
$jaam_warranty = trim((string) get_post_meta($jaam_id, '_jaam_warranty', true));
$jaam_in_box = trim((string) get_post_meta($jaam_id, '_jaam_in_box', true));
$jaam_description = trim((string) get_post_field('post_content', $jaam_id));
$jaam_reviews_enabled = 'yes' === (string) get_option('woocommerce_enable_reviews', 'yes')
    && comments_open($jaam_id);
$jaam_review_count = 0;
if ($jaam_reviews_enabled) {
    $jaam_review_count = (int) get_comments(['post_id' => $jaam_id,
        'status' => 'approve', 'count' => true,
        'type__in' => ['review', 'comment']]);
}
$jaam_phone = (string) ($jaam_options['consult_mobile']
    ?? $jaam_options['landline_phone'] ?? '');
$jaam_seller = trim((string) ($jaam_options['brand_name'] ?? ''))
    ?: (string) get_bloginfo('name');
// Related: same-category in-stock ids, max 8, no self; card
// DTOs from core (doc-02 card, inquiry price never leaks).
$jaam_related = [];
$jaam_cat_ids = wp_get_post_terms($jaam_id, 'product_cat', ['fields' => 'ids']);
if (is_array($jaam_cat_ids) && [] !== $jaam_cat_ids) {
    $jaam_related_ids = [];
    foreach ((array) get_posts([
        'post_type' => 'product', 'post_status' => 'publish',
        'posts_per_page' => 24, 'fields' => 'ids', 'post__not_in' => [$jaam_id],
        'no_found_rows' => true,
        'tax_query' => [['taxonomy' => 'product_cat', 'field' => 'term_id',
            'terms' => array_map('intval', $jaam_cat_ids)]],
        'meta_query' => [['key' => '_stock_status',
            'value' => ['instock', 'onbackorder'], 'compare' => 'IN']],
        'orderby' => 'date', 'order' => 'DESC',
    ]) as $jaam_rid) {
        $jaam_rel = wc_get_product((int) $jaam_rid);
        if (!is_object($jaam_rel)
            || !in_array((string) $jaam_rel->get_catalog_visibility(),
                ['visible', 'catalog'], true)) {
            continue; // hidden AND search-only stay out of the rail
        }
        $jaam_related_ids[] = (int) $jaam_rid;
        if (count($jaam_related_ids) >= 8) {
            break;
        }
    }
    $jaam_cards = apply_filters('jaamstore_product_cards', [],
        $jaam_related_ids);
    $jaam_related = is_array($jaam_cards) ? $jaam_cards : [];
}
get_header();
// Woo summary hooks fire (structured data + plugins); the
// default callbacks this template renders itself are removed
// so nothing duplicates and no inquiry price can print.
foreach ([
    ['woocommerce_before_single_product_summary', 'woocommerce_show_product_sale_flash', 10],
    ['woocommerce_before_single_product_summary', 'woocommerce_show_product_images', 20],
    ['woocommerce_single_product_summary', 'woocommerce_template_single_title', 5],
    ['woocommerce_single_product_summary', 'woocommerce_template_single_rating', 10],
    ['woocommerce_single_product_summary', 'woocommerce_template_single_price', 10],
    ['woocommerce_single_product_summary', 'woocommerce_template_single_excerpt', 20],
    ['woocommerce_single_product_summary', 'woocommerce_template_single_add_to_cart', 30],
    ['woocommerce_single_product_summary', 'woocommerce_template_single_meta', 40],
    ['woocommerce_single_product_summary', 'woocommerce_template_single_sharing', 50],
    ['woocommerce_after_single_product_summary', 'woocommerce_output_product_data_tabs', 10],
    ['woocommerce_after_single_product_summary', 'woocommerce_upsell_display', 15],
    ['woocommerce_after_single_product_summary', 'woocommerce_output_related_products', 20],
] as [$jaam_hook, $jaam_cb, $jaam_prio]) {
    remove_action($jaam_hook, $jaam_cb, $jaam_prio);
}
?>
<main id="main" class="site-main single-product" tabindex="-1">
    <?php do_action('woocommerce_before_main_content'); ?>
    <?php do_action('woocommerce_before_single_product'); ?>
    <article data-jaam-product
             data-selection="<?php echo esc_attr((string) wp_json_encode($jaam_selection)); ?>">
        <script type="application/json" data-jaam-variation-data><?php
            echo wp_json_encode($jaam_payload,
                JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
        ?></script>
        <?php do_action('woocommerce_before_single_product_summary'); ?>
        <div class="single-product__grid">
            <?php get_template_part('template-parts/product/gallery', null, [
                'images' => $jaam_images, 'product_id' => $jaam_id,
                'title' => (string) $jaam_product->get_name()]); ?>
            <div class="single-product__summary">
                <p class="single-product__meta">
                    <?php if (null !== $jaam_brand) : ?>
                        <a href="<?php echo esc_url($jaam_brand['url']); ?>">
                            <?php echo esc_html($jaam_brand['name']); ?></a>
                    <?php endif; ?>
                    <span><?php echo esc_html__('کد کالا:', 'jaamstore'); ?>
                        <span data-jaam-sku><?php echo esc_html($jaam_sku_display); ?></span></span>
                </p>
                <h1><?php echo esc_html((string) $jaam_product->get_name()); ?></h1>
                <?php if ('' !== $jaam_subtitle) : ?>
                    <p class="single-product__subtitle"><?php echo esc_html($jaam_subtitle); ?></p>
                <?php endif; ?>
                <?php if (!empty($jaam_state['invalid_url'])) : ?>
                    <p role="status"><?php echo esc_html__(
                        'ترکیب انتخاب‌شده در نشانی معتبر نبود و پاک شد.', 'jaamstore'); ?></p>
                <?php endif; ?>
                <?php if ([] !== $jaam_groups) :
                    get_template_part('template-parts/product/variation-picker', null, [
                        'groups' => $jaam_groups, 'selection' => $jaam_selection,
                        'option_states' => $jaam_option_states,
                        'permalink' => $jaam_permalink]);
                endif; ?>
                <?php if ([] !== $jaam_key_features) : ?>
                    <ul class="single-product__features">
                        <?php foreach ($jaam_key_features as $jaam_feature) : ?>
                            <li><span><?php echo esc_html((string) $jaam_feature['label']); ?></span>
                                <b><?php echo esc_html((string) $jaam_feature['value']); ?></b></li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if ($jaam_has_specs) : ?>
                        <a href="#specs"><?php echo esc_html__(
                            'مشاهده همه مشخصات فنی', 'jaamstore'); ?></a>
                    <?php endif; ?>
                <?php endif; ?>
                <?php do_action('woocommerce_single_product_summary'); ?>
            </div>
            <?php get_template_part('template-parts/product/buy-box', null, [
                'product_id' => $jaam_id, 'type' => $jaam_type,
                'state' => $jaam_state, 'selection' => $jaam_selection,
                'groups' => $jaam_groups, 'seller_name' => $jaam_seller,
                'consult_phone' => $jaam_phone, 'permalink' => $jaam_permalink,
                'endpoint' => rest_url('jaamstore/v1/cart/add'),
                'state_endpoint' => rest_url('jaamstore/v1/state'),
                'nonce' => wp_create_nonce('wp_rest'),
                'grouped_children' => $jaam_grouped_children,
                'external_url' => 'external' === $jaam_type
                    && method_exists($jaam_product, 'get_product_url')
                    ? (string) $jaam_product->get_product_url() : '']); ?>
        </div>
        <div class="single-product__tabs">
            <nav class="single-product__tablist" aria-label="<?php
                echo esc_attr__('بخش‌های محصول', 'jaamstore'); ?>">
                <?php if ($jaam_has_specs) : ?>
                    <a href="#specs"><?php echo esc_html__('مشخصات فنی', 'jaamstore'); ?></a>
                <?php endif; ?>
                <?php if ('' !== $jaam_description || '' !== $jaam_warranty
                    || '' !== $jaam_in_box) : ?>
                    <a href="#about"><?php echo esc_html__('درباره محصول', 'jaamstore'); ?></a>
                <?php endif; ?>
                <?php if ($jaam_reviews_enabled) : ?>
                    <a href="#reviews"><?php echo esc_html(sprintf(
                        /* translators: %d: approved review count */
                        __('دیدگاه‌ها (%d)', 'jaamstore'), $jaam_review_count)); ?></a>
                <?php endif; ?>
            </nav>
            <?php if ($jaam_has_specs) : ?>
                <section id="specs" aria-label="<?php
                    echo esc_attr__('مشخصات فنی', 'jaamstore'); ?>">
                    <?php get_template_part('template-parts/product/specs', null,
                        ['spec_groups' => $jaam_spec_groups]); ?>
                </section>
            <?php endif; ?>
            <?php if ('' !== $jaam_description || '' !== $jaam_warranty
                || '' !== $jaam_in_box) : ?>
                <section id="about" aria-label="<?php
                    echo esc_attr__('درباره محصول', 'jaamstore'); ?>">
                    <?php echo apply_filters('the_content', $jaam_description); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- classic editor content. ?>
                    <?php if ('' !== $jaam_warranty) : ?>
                        <p><strong><?php echo esc_html__('گارانتی:', 'jaamstore'); ?></strong>
                            <?php echo esc_html($jaam_warranty); ?></p>
                    <?php endif; ?>
                    <?php if ('' !== $jaam_in_box) : ?>
                        <p><strong><?php echo esc_html__('اقلام همراه:', 'jaamstore'); ?></strong>
                            <?php echo esc_html($jaam_in_box); ?></p>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
            <?php if ($jaam_reviews_enabled) : ?>
                <section id="reviews" aria-label="<?php
                    echo esc_attr__('دیدگاه‌ها', 'jaamstore'); ?>">
                    <?php get_template_part('template-parts/product/reviews', null,
                        ['product_id' => $jaam_id]); ?>
                </section>
            <?php endif; ?>
        </div>
        <?php get_template_part('template-parts/product/related', null,
            ['items' => $jaam_related]); ?>
        <?php do_action('woocommerce_after_single_product_summary'); ?>
        <?php get_template_part('template-parts/product/sticky-buy', null,
            ['state' => $jaam_state, 'consult_phone' => $jaam_phone]); ?>
    </article>
    <?php do_action('woocommerce_after_single_product'); ?>
    <?php do_action('woocommerce_after_main_content'); ?>
</main>
<?php
do_action('woocommerce_sidebar');
get_footer();
wp_footer();
?>
</body>
</html>
