<?php
namespace JaamStore\Catalog;

final class ProductIndex {
    private static array $pending = [];

    public static function register(): void {
        foreach (['woocommerce_new_product','woocommerce_update_product','woocommerce_new_product_variation',
            'woocommerce_update_product_variation','woocommerce_product_set_stock_status','woocommerce_variation_set_stock_status',
            'save_post_product','save_post_product_variation','before_delete_post','wp_trash_post','untrashed_post'] as $hook) {
            add_action($hook,[self::class,'queue']);
        }
        foreach (['woocommerce_product_set_stock','woocommerce_variation_set_stock'] as $hook) {
            add_action($hook,static fn($product)=>self::queue($product->get_id()));
        }
        add_action('set_object_terms',static function ($id,$terms,$ttIds,$taxonomy) {
            if (in_array($taxonomy,['product_cat','product_brand'],true) || str_starts_with($taxonomy,'pa_')) { self::queue($id); }
        },20,4);
        // One final read after WooCommerce, stock sync and the classic metaboxes have all saved.
        add_action('shutdown',static function () {
            foreach (array_keys(self::$pending) as $id) { self::sync($id); }
        },20);
        // Upgrades of an already-active theme also need to backfill existing products.
        add_action('init',static function () {
            if (function_exists('wc_get_product') && get_option('jaam_catalog_index_version') !== '1') {
                self::schedule();
                if (wp_next_scheduled('jaam_index_batch',[1])) { update_option('jaam_catalog_index_version','1'); }
            }
        },30);
        add_action('after_switch_theme',[self::class,'schedule']);
        add_action('update_option_woocommerce_currency',[self::class,'schedule']);
        add_action('update_option_jaamstore_options',static function ($old,$new) {
            if (($old['shop'] ?? null) !== ($new['shop'] ?? null)) { self::schedule(); }
        },10,2);
        add_action('add_option_jaamstore_options',[self::class,'schedule']);
        $taxonomyChanged = static function ($id,$tt,$taxonomy) {
            if (in_array($taxonomy,['product_cat','product_brand'],true) || str_starts_with($taxonomy,'pa_')) { self::schedule(); }
        };
        add_action('edited_term',$taxonomyChanged,10,3);
        add_action('delete_term',$taxonomyChanged,10,3);
        add_action('jaam_index_batch',static function ($page) {
            if (self::batch($page) === 50) { wp_schedule_single_event(time()+5,'jaam_index_batch',[$page+1]); }
        });
    }

    public static function schedule(): void {
        if (!wp_next_scheduled('jaam_index_batch',[1])) { wp_schedule_single_event(time()+5,'jaam_index_batch',[1]); }
    }

    public static function batch(int $page): int {
        if (!function_exists('wc_get_product')) { return 0; }
        $ids = get_posts(['post_type'=>'product','post_status'=>'publish','fields'=>'ids','orderby'=>'ID','order'=>'ASC','numberposts'=>50,'paged'=>$page]);
        foreach ($ids as $id) { self::sync($id); }
        return count($ids);
    }

    public static function queue(int $id): void {
        if (get_post_type($id) === 'product_variation') { $id = wp_get_post_parent_id($id); }
        if ($id && get_post_type($id) === 'product') { self::$pending[$id] = true; }
    }

    public static function sync(int $id): void {
        if (!function_exists('wc_get_product') || get_post_status($id) !== 'publish') { return; }
        $product = wc_get_product($id);
        if (!$product) { return; }
        $data = ProductAdapter::card($product);
        $parts = [$data['name'],$data['title'],$data['caption'],$data['brand'],$data['color'],$product->get_sku()];
        foreach ($data['groups'] as $specs) { $parts[] = implode(' ',$specs); }
        $terms = get_the_terms($id,'product_cat');
        if (is_array($terms)) { $parts[] = implode(' ',wp_list_pluck($terms,'name')); }
        $index = [
            'brand'=>$data['brand'],'storage'=>implode(',',$data['storage_gb']),'ram'=>implode(',',$data['ram_gb']),
            'can_order'=>(int)$data['canOrder'],'price'=>$data['price'],
            'rank'=>(int)$data['canOrder']*4 + (int)$data['inStock']*2 + (int)$data['imageIsOriginal'],
            'search_index'=>Normalizer::search(wp_strip_all_tags(implode(' ',$parts))),
        ];
        foreach ($index as $key=>$value) {
            update_post_meta($id,'_jaam_'.$key,wp_slash((string)$value));
        }
        clean_post_cache($id);
    }
}
