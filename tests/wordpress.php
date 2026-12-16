<?php
// Run only via wp eval-file on a disposable test site. No fixture is created during theme activation.
use JaamStore\Admin\{Schema, Panel, MetaBoxes, Settings};
use JaamStore\Catalog\{CollectionQuery, Normalizer, ProductAdapter, Categories};
use JaamStore\UI\{Icons, Breadcrumbs, Money};
use JaamStore\Setup\Permalinks;
if (!defined('WP_CLI') || !WP_CLI || getenv('JAAM_DISPOSABLE_SITE') !== 'yes') {
    return;
}
if (!class_exists(ProductAdapter::class) || !class_exists('WC_Product_Simple')) {
    WP_CLI::error('Activate JaamStore and WooCommerce first.');
}
$assert = function ($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$products = [];
$terms = [];
$posts = [];
$currency = fn() => 'IRR';
$showAll = fn() => 'no';
$shop = fn() => Schema::defaults('shop');
add_filter('woocommerce_currency', $currency);
add_filter('pre_option_woocommerce_hide_out_of_stock_items', $showAll);
add_filter('pre_option_jaam_shop', $shop);
try {
    $sizes = wp_get_additional_image_sizes();
    foreach (['product-card' => [300,300,false], 'article-card' => [460,260,true], 'article-cover' => [820,461,true]] as $name => $expected) {
        $size = $sizes['jaam-' . $name];
        $assert([$size['width'], $size['height'], $size['crop']] === $expected, 'image size ' . $name);
    }
    foreach (Icons::all_choices() as $name => $item) {
        $assert(preg_match('/[آ-ی]/u', $item['label']) && $item['svg'] !== '', 'localized icon ' . $name);
    }
    $assert(Money::html(123456780) === Money::html(12345678, 'toman'), 'single currency conversion');
    $assert(str_contains(Money::html(123456780), '۱۲٬۳۴۵٬۶۷۸'), 'Persian separators');
    $assert(Money::html('') === '', 'missing price is not zero');
    $editor = apply_filters('tiny_mce_before_init', [], 'content');
    $assert($editor['directionality'] === 'rtl' && !$editor['wordpress_adv_hidden'], 'classic editor');
    $assert(in_array('jaam_table', apply_filters('mce_buttons_2', [], 'content'), true), 'table toolbar');
    $defaults = [];
    foreach (Settings::tabs() as $tab) $defaults[$tab] = Schema::defaults($tab);
    $file = ['format' => 'jaamstore', 'version' => 1, 'settings' => $defaults];
    $assert(Settings::decode($file) === Settings::decode($defaults), 'legacy settings backup');
    $backup = Settings::backup();
    $assert($backup['version'] === 2 && Settings::decode($backup) === $backup['settings'], 'complete backup round trip');
    $previous = $backup;
    unset($previous['settings']['shop']['facets'], $previous['settings']['shop']['per_page']);
    foreach ($previous['settings']['home']['decisions'] as &$decision) unset($decision['pair']);
    unset($decision);
    $assert(Settings::decode($previous)['shop']['per_page'] === 24, 'pre-storefront backup');
    $invalid = [array_replace($file, ['version' => 99])];
    $missing = $backup;
    unset($missing['settings']['identity']['logo']);
    $invalid[] = $missing;
    $nested = ['format'=>'jaamstore','version'=>2,'settings'=>Settings::decode($file)];
    unset($nested['settings']['home']['slides'][0]['image']);
    $invalid[] = $nested;
    $shopInput = array_replace($defaults['shop'], ['limit'=>'۱۲۵']);
    $assert(Settings::prepare('shop', $shopInput)['limit'] === 125, 'localized settings digits');
    $postIdBeforeDialog = $GLOBALS['id'] ?? null;
    ob_start();
    get_template_part('template-parts/ui/dialog', null, ['id'=>'qa-modal']);
    $modal = ob_get_clean();
    $assert(($GLOBALS['id'] ?? null) === $postIdBeforeDialog && str_contains($modal, 'id="qa-modal"'), 'dialog preserves global id');
    $partial = $defaults;
    unset($partial['order']);
    $invalid[] = $partial;
    $duplicate = $defaults;
    $duplicate['home']['sections'][1] = $duplicate['home']['sections'][0];
    $invalid[] = $duplicate;
    $badPage = $defaults;
    $badPage['shop']['per_page'] = 101;
    $invalid[] = $badPage;
    $badLimit = $defaults;
    $badLimit['shop']['limit'] = 251;
    $invalid[] = $badLimit;
    foreach ($invalid as $case) {
        try {
            Settings::decode($case);
            throw new RuntimeException('invalid settings were accepted');
        } catch (InvalidArgumentException $expected) {
            $assert($expected->getMessage() !== '', 'settings validation message');
        }
    }
    $home = $defaults['home'];
    $home['sections'] = [
        ['key' => 'decisions', 'enabled' => true],
        ['key' => 'first', 'enabled' => false],
        ['key' => 'slides', 'enabled' => true],
    ];
    $resolved = \JaamStore\Admin\Content::homepage($home);
    $assert(array_keys($resolved) === ['decisions', 'slides'], 'enabled homepage sections in saved order');
    $pageId = wp_insert_post([
        'post_type' => 'page', 'post_status' => 'publish',
        'post_title' => 'QA ' . wp_generate_uuid4(),
    ]);
    $assert($pageId > 0, 'temporary route fixture');
    $posts[] = $pageId;
    $resolve = fn() => $pageId;
    add_filter('pre_option_jaam_page_compare', $resolve);
    try {
        $assert(jaam_page_url('مقایسه') === get_permalink($pageId), 'Persian alias');
        wp_update_post(['ID' => $pageId, 'post_name' => 'qa-' . wp_generate_uuid4()]);
        $assert(jaam_page_url('compare') === get_permalink($pageId), 'renamed page');
        $links = Permalinks::links([['url' => '/compare?q=17'], ['url' => 'https://example.org/compare']]);
        $assert($links[0]['url'] === add_query_arg('q', '17', get_permalink($pageId)), 'query retained');
        $assert($links[1]['url'] === 'https://example.org/compare', 'external link unchanged');
        $local = Permalinks::links([['url'=>'/compare#details'], ['url'=>'/other-path']]);
        $assert($local[0]['url'] === get_permalink($pageId) . '#details' && $local[1]['url'] === '/other-path', 'role fragment');
        wp_update_post(['ID' => $pageId, 'post_status' => 'private']);
        $hidden = Permalinks::links([['url'=>'/compare?x=1']]);
        $assert($hidden[0]['url'] === '', 'no stale link to unavailable role');
        $assert(jaam_page_url('compare') === '' && jaam_page_url('unknown') === '', 'public routes only');
    } finally {
        remove_filter('pre_option_jaam_page_compare', $resolve);
    }
    foreach (
        ['use_block_editor_for_post_type', 'use_widgets_block_editor', 'woocommerce_product_editor_enabled']
        as $name
    ) {
        $assert(!apply_filters($name, true, 'post'), $name);
    }
    foreach (['title-tag', 'post-thumbnails', 'woocommerce', 'wc-product-gallery-slider'] as $name) {
        $assert(current_theme_supports($name), $name);
    }
    $assert(
        !array_diff(
            ['desktop_bar', 'footer_service', 'footer_quick', 'mobile_shortcuts'],
            array_keys(get_registered_nav_menus()),
        ),
        'menu locations',
    );
    $assert(count(Schema::TABS) === 7 && count(Schema::defaults('home')['sections']) === 8, 'dashboard');
    $assert(count(Schema::defaults('header')['mega']) === 5, 'menu defaults');
    $assert(count(Schema::PALETTE) === 20 && isset(Icons::all_choices()['zap']), 'palette & icons');
    $assert(count(Panel::PAGES) === 14, 'system pages');
    $clean = Schema::clean(Schema::fields('product'), [
        'price_mode' => 'unknown',
        'colors' => [['hex' => '#FFFFFF', 'name' => '<b>سفید</b>']],
        'extra' => true,
    ]);
    $assert(
        !isset($clean['extra']) && $clean['price_mode'] === 'auto' && $clean['colors'][0]['name'] === 'سفید',
        'schema',
    );
    $article = wp_insert_post(['post_title' => 'Jaam QA', 'post_content' => str_repeat('واژه ', 401)]);
    $posts[] = $article;
    $assert(MetaBoxes::minutes($article) === 3, 'reading time');
    $token = wp_generate_uuid4();
    $parent = 0;
    foreach (['parent', 'child'] as $label) {
        $term = wp_insert_term($label . '-' . $token, 'product_cat', ['parent' => $parent]);
        $assert(!is_wp_error($term), 'category');
        $terms[] = $parent = $term['term_id'];
    }
    update_term_meta($parent, '_jaam_quick', 1);
    $assert(in_array($parent, array_column(Categories::quick(), 'id')), 'quick categories');
    $create = function ($price, $stock = 'instock', $call = false) use (&$products, $parent) {
        $p = new WC_Product_Simple();
        $p->set_name('گوشی موبایل اپل مدل iPhone 17 Pro');
        $p->set_regular_price((string) $price);
        $p->set_stock_status($stock);
        $p->set_category_ids([$parent]);
        $attr = new WC_Product_Attribute();
        $attr->set_name('حافظه داخلی');
        $attr->set_options(['۲۵۶ گیگابایت']);
        $p->set_attributes([$attr]);
        $p->update_meta_data('_jaam_custom_specs', [
            ['group' => '', 'key' => 'رم', 'value' => '۸ گیگ'],
            ['group' => '', 'key' => 'جنس بند', 'value' => 'پارچه'],
        ]);
        if ($call) {
            $p->update_meta_data('_jaam_price_mode', 'call');
        }
        $products[] = $p->save();
        return $p;
    };
    $one = $create(10000);
    wp_set_object_terms($one->get_id(), array_map('intval', $terms), 'product_cat');
    $trail = Breadcrumbs::trail(get_post($one->get_id()));
    $assert(count($trail) === 4 && $trail[2][0] === 'child-' . $token, 'deepest assigned category');
    $assert($trail[3][1] === '' && $trail[0][1] === home_url('/'), 'breadcrumb endpoints');
    $two = $create(20000);
    $call = $create(500, 'instock', true);
    $out = $create(400, 'outofstock');
    $free = $create(0);
    ProductAdapter::flush();
    $assert(ProductAdapter::index($one->get_id()) && ProductAdapter::index($one->get_id()), 'repeat indexing');
    global $wpdb;
    $assert((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}jaam_offers WHERE post_id=%d", $one->get_id())) === 1, 'no duplicate offers');
    $revisionSql = $wpdb->prepare("SELECT revision FROM {$wpdb->prefix}jaam_catalog WHERE post_id=%d", $one->get_id());
    $revision = $wpdb->get_var($revisionSql);
    ProductAdapter::queue($one);
    ProductAdapter::queue($one->get_id());
    ProductAdapter::flush();
    $assert($revision && $wpdb->get_var($revisionSql) === $revision, 'unchanged generation');
    $data = ProductAdapter::read($one);
    $assert(
        $data['canOrder'] && $data['brand'] === 'apple' && $data['ram'] === '8' && $data['storage'] === '256',
        'attributes',
    );
    $assert(isset($data['groups']['سایر مشخصات']['جنس بند']) && !isset($data['groups']['دوربین']), 'groups');
    $assert(Normalizer::toman($data['price']) === 1000.0, 'IRR');
    $assert(ProductAdapter::read($out)['status'] === 'ناموجود', 'out of stock');
    foreach ([$call, $free] as $p) {
        $assert(ProductAdapter::read($p)['status'] === 'استعلام قیمت' && !$p->is_purchasable(), 'call only');
    }
    $renderCard = static function ($item) {
        ob_start();
        get_template_part('template-parts/catalog/product-card', null, compact('item'));
        return ob_get_clean();
    };
    $assert(str_contains($renderCard($one), 'ajax_add_to_cart'), 'simple card purchase');
    $assert(!str_contains($renderCard($call), 'ajax_add_to_cart'), 'call card has no purchase');
    $assert(str_contains($renderCard($out), 'ناموجود'), 'out of stock card');
    $daily = CollectionQuery::run(['category'=>$parent,'min'=>1,'available'=>1,'sort'=>'cheap'],1,24,false);
    $assert($daily['ids'] === [$one->get_id(),$two->get_id()], 'daily excludes unavailable, zero and inquiry');
    $rail = \JaamStore\Admin\Content::homepage(['sections'=>[['key'=>'first','enabled'=>true]],
        'first'=>['source'=>'manual','products'=>[['id'=>$two->get_id()],['id'=>$one->get_id()]]]]);
    $assert(array_map(fn($p)=>$p->get_id(),$rail['first']['items']) === [$two->get_id(),$one->get_id()], 'manual rail order');
    $base = [
        'category' => $terms[0],
        'brand' => 'اپل',
        'storage' => '۲۵۶',
        'ram' => 8,
        'q' => 'آیفون ۱۷ پرو',
    ];
    $result = CollectionQuery::run($base + ['sort' => 'cheap'], 1, 2);
    $assert(
        $result['total'] === 5 &&
            $result['pages'] === 3 &&
            $result['ids'] === [$one->get_id(), $two->get_id()],
        'cheap and pagination',
    );
    $assert($result['facets']['storage'] === ['256'] && $result['facets']['brand'] === ['apple'], 'facets');
    $assert(CollectionQuery::run($base + ['sort' => 'expensive'])['ids'][0] === $two->get_id(), 'expensive');
    $assert(CollectionQuery::run($base + ['available' => 1])['total'] === 4, 'stock');
    $assert(
        CollectionQuery::run($base + ['min' => 1500, 'max' => 2000])['ids'] === [$two->get_id()],
        'range',
    );
    $one->set_regular_price('30000');
    $one->save();
    ProductAdapter::flush();
    $assert((int) $wpdb->get_var($wpdb->prepare("SELECT price FROM {$wpdb->prefix}jaam_catalog WHERE post_id=%d", $one->get_id())) === 3000, 'automatic update');
    $assert(CollectionQuery::run($base + ['sort'=>'cheap'], 1, 2)['ids'][0] === $two->get_id(), 'cached order invalidation');
    $variable = new WC_Product_Variable();
    $variable->set_name('QA ' . $token);
    $products[] = $variable->save();
    foreach ([[100, 'outofstock'], [900, 'instock'], [600, 'instock']] as [$price, $stock]) {
        $variation = new WC_Product_Variation();
        $variation->set_parent_id($variable->get_id());
        $variation->set_regular_price((string) $price);
        $variation->set_stock_status($stock);
        $products[] = $variation->save();
    }
    WC_Product_Variable::sync($variable->get_id());
    $assert(ProductAdapter::price(wc_get_product($variable->get_id())) === 600.0, 'variation minimum');
    $assert(CollectionQuery::run($base, 8, 2)['total'] === 5, 'empty page keeps total');
    $assert(CollectionQuery::run($base, 1, 2, false)['facets'] === [], 'skip facets');
    $assert(CollectionQuery::run(array_replace($base, ['category'=>'parent-'.$token]))['total'] === 5, 'category slug');
    $assert(CollectionQuery::run($base + ['min'=>4000, 'max'=>1000])['total'] === 0, 'reversed range');
    $assert(CollectionQuery::run($base + ['min'=>'۲٬۰۰۰','max'=>'۳٬۰۰۰'])['total'] === 2, 'localized bounds');

    $model = new WC_Product_Variable();
    $model->set_name('Samsung Galaxy A56 ' . $token);
    $model->set_category_ids([$parent]);
    $attributes = [];
    foreach (['storage'=>['128','256'], 'ram'=>['8','12'], 'color'=>['مشکی','یاسی']] as $key=>$options) {
        $attribute = new WC_Product_Attribute();
        $attribute->set_name($key);
        $attribute->set_options($options);
        $attribute->set_visible(true);
        $attribute->set_variation(true);
        $attributes[] = $attribute;
    }
    $model->set_attributes($attributes);
    $products[] = $model->save();
    foreach ([['128','8','مشکی',10000],['256','12','یاسی',30000]] as [$storage,$ram,$color,$cost]) {
        $child = new WC_Product_Variation();
        $child->set_parent_id($model->get_id());
        $child->set_attributes(compact('storage','ram','color'));
        $child->set_regular_price((string)$cost);
        $child->set_stock_status('instock');
        $products[] = $child->save();
    }
    WC_Product_Variable::sync($model->get_id());
    ProductAdapter::index($model->get_id());
    $filter = ['category'=>$parent, 'q'=>'سامسونگ ای ۵۶', 'available'=>1];
    $assert(CollectionQuery::run($filter)['ids'] === [$model->get_id()], 'unique parent');
    $assert(CollectionQuery::run($filter + ['storage'=>128,'ram'=>12])['total'] === 0, 'no cross-child match');
    $assert(CollectionQuery::run($filter + ['storage'=>256,'max'=>2000])['total'] === 0, 'price belongs to matching variation');
    $assert(CollectionQuery::run($filter + ['ram'=>12])['facets']['storage'] === ['256'], 'matching facet');
    $assert(CollectionQuery::run(array_replace($filter,['q'=>'S56']))['total'] === 0, 'distinct series');
    $modelData = ProductAdapter::read(wc_get_product($model->get_id()));
    $assert(isset($modelData['colors']['یاسی'], $modelData['colors']['مشکی']), 'variation swatches');
    $child->set_stock_status('outofstock');
    $child->save();
    ProductAdapter::flush();
    $assert(CollectionQuery::run($filter + ['ram'=>12])['total'] === 0, 'stock refresh');
    $assert(CollectionQuery::run($filter)['facets']['ram'] === ['8'], 'only in-stock options');
} finally {
    foreach (array_reverse($products) as $id) {
        if ($id) {
            wp_delete_post($id, true);
        }
    }
    foreach (array_reverse($terms) as $id) {
        wp_delete_term($id, 'product_cat');
    }
    foreach ($posts as $id) {
        wp_delete_post($id, true);
    }
    remove_filter('woocommerce_currency', $currency);
    remove_filter('pre_option_woocommerce_hide_out_of_stock_items', $showAll);
    remove_filter('pre_option_jaam_shop', $shop);
}
WP_CLI::success('JaamStore integration assertions completed.');
