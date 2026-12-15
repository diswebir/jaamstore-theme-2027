<?php
/** Read-only checks: wp eval-file tests/wordpress-smoke.php (active JaamStore + WooCommerce). */
use JaamStore\Admin\Fields;
use JaamStore\Admin\ThemeOptions\OptionsSchema;
use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\Catalog\ProductAdapter;
use JaamStore\Setup\Permalinks;
use JaamStore\UI\Icons;

if (!defined('ABSPATH')) { exit; }
$check = static function ($condition,string $name): void {
    if (!$condition) { throw new RuntimeException($name); }
};
$check(function_exists('jaam_settings') && function_exists('wc_get_product'),'Activate JaamStore and WooCommerce first');
$ids = get_option('jaam_pages',[]);
$check(count($ids) === 14 && count(array_unique($ids)) === 14,'Run the system page tool and check page assignments');
foreach ($ids as $key=>$id) {
    $check(Permalinks::find($key) === (int)$id && jaam_page_url($key) !== '',"Missing system page: $key");
    $template = get_page_template_slug($id);
    if ($template) { $check(is_file(get_theme_file_path($template)),"Missing template: $template"); }
}
$check(!use_block_editor_for_post_type('post') && !use_block_editor_for_post_type('page'),'Classic editor disabled');
$check(count(Icons::all_choices()) >= 61 && count(StudioPresets::all()) >= 33,'Missing UI assets');
foreach (OptionsSchema::fields() as $tab=>$schema) {
    $values = Fields::clean($schema,jaam_settings($tab));
    $check(Fields::clean($schema,$values) === $values,"Round-trip failed for $tab");
}
$catalog = static function (array $params) use ($check): array {
    $request = new WP_REST_Request('GET','/jaamstore/v1/catalog');
    $request->set_query_params($params);
    $response = rest_do_request($request);
    $check($response->get_status() === 200,'No catalog response');
    $data = $response->get_data();
    $check(count($data['products']) <= ($params['limit'] ?? 24),'Page size ignored');
    return $data;
};
$data = $catalog(['limit'=>5]);
foreach ($data['products'] as $item) {
    $product = wc_get_product($item['id']);
    $offer = ProductAdapter::offer($product);
    $check((string)$offer['price'] === get_post_meta($item['id'],'_jaam_price',true),'Stale price index; run rebuild');
    $check((int)$offer['canOrder'] === (int)get_post_meta($item['id'],'_jaam_can_order',true),'Stale availability index');
    $check($item['price'] === $offer['price'],'REST price mismatch');
}
foreach (['storage','ram'] as $key) {
    foreach (array_slice($data[$key],0,3) as $value) {
        $filtered = $catalog([$key=>$value,'limit'=>3]);
        $check($filtered['total'] > 0,"Empty facet: $key=$value");
        foreach ($filtered['products'] as $item) {
            $indexed = explode(',',get_post_meta($item['id'],'_jaam_'.$key,true));
            $check(in_array((string)$value,$indexed,true),"Inexact match: $key=$value");
        }
    }
}
echo 'WordPress '.get_bloginfo('version').' / WooCommerce '.WC_VERSION.' OK; catalog size: '.$data['total'].PHP_EOL;
