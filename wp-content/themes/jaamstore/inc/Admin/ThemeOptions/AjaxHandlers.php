<?php
namespace JaamStore\Admin\ThemeOptions;

use JaamStore\Admin\Fields;

final class AjaxHandlers {
    public static function register(): void {
        add_action('wp_ajax_jaam_admin',[self::class,'handle']);
    }

    public static function handle(): void {
        check_ajax_referer('jaam_admin','nonce');
        $op = sanitize_key($_POST['op'] ?? '');
        if ($op === 'lookup' && (current_user_can('edit_posts') || current_user_can('edit_products') || current_user_can('edit_pages') || current_user_can('manage_product_terms') || current_user_can('manage_options'))) {
            self::lookup();
        }
        if (!current_user_can('manage_options')) { wp_send_json_error('دسترسی غیرمجاز',403); }
        if ($op === 'index') { self::index(); }
        $schema = OptionsSchema::fields();
        $saved = get_option(OptionsSchema::KEY,[]);
        if ($op === 'export') {
            $export = [];
            foreach ($schema as $key=>$fields) { $export[$key] = Fields::clean($fields,$saved[$key] ?? []); }
            wp_send_json_success(['version'=>1,'settings'=>$export]);
        }
        $key = sanitize_key($_POST['tab'] ?? '');
        $raw = $_POST['json'] ?? '';
        $data = is_string($raw) ? json_decode(wp_unslash($raw),true,32) : null;
        if ($op === 'import' && ($data['version'] ?? null) === 1 && is_array($data['settings'] ?? null)) {
            $changes = $data['settings'];
            if (array_diff_key($schema,$changes)) { wp_send_json_error('پشتیبان ناقص است.'); }
        } elseif (isset($schema[$key]) && in_array($op,['save','reset'],true)) {
            $changes = [$key=>$data];
        } else { wp_send_json_error('درخواست یا فایل نامعتبر است.'); }
        foreach ($changes as $tab=>$values) {
            if (!isset($schema[$tab]) || ($op !== 'reset' && !self::valid($schema[$tab],$values))) {
                wp_send_json_error('ساختار داده‌ها معتبر نیست.');
            }
            $saved[$tab] = Fields::clean($schema[$tab],$op === 'reset' ? [] : $values);
        }
        if (!update_option(OptionsSchema::KEY,$saved,false) && get_option(OptionsSchema::KEY) !== $saved) {
            wp_send_json_error('ذخیره انجام نشد.');
        }
        wp_send_json_success($saved);
    }

    private static function valid(array $fields,mixed $data): bool {
        if (!is_array($data) || array_diff_key($fields,$data) || array_diff_key($data,$fields)) { return false; }
        foreach ($fields as $name=>$field) {
            $value = $data[$name];
            $type = $field[1] ?? 'text';
            if ($type === 'rows' || $type === 'multi') {
                if (!is_array($value) || !array_is_list($value)) { return false; }
                foreach ($value as $row) {
                    if ($type === 'rows' ? !self::valid($field[3],$row) : !is_string($row)) { return false; }
                }
            } elseif (in_array($type,['section','group'],true)) {
                if (!self::valid($field[3],$value)) { return false; }
            } elseif (!is_scalar($value)) { return false; }
        }
        return true;
    }

    private static function lookup(): void {
        $kind = sanitize_key($_POST['kind'] ?? '');
        $id = absint($_POST['id'] ?? 0);
        $q = sanitize_text_field(wp_unslash($_POST['q'] ?? ''));
        $items = [];
        if ($kind === 'image') {
            $url = StudioPresets::url((string)$id);
            if ($url && current_user_can('read_post',$id)) { $items[$id] = $url; }
        } elseif (in_array($kind,['category','product_cat'],true)) {
            $terms = get_terms(['taxonomy'=>$kind,'hide_empty'=>false,'number'=>20,'search'=>$q,'include'=>$id ? [$id] : []]);
            if (!is_wp_error($terms)) {
                foreach ($terms as $term) { $items[$term->term_id] = $term->name; }
            }
        } elseif (in_array($kind,['product','page'],true)) {
            foreach (get_posts(['post_type'=>$kind,'post_status'=>'publish','numberposts'=>20,'s'=>$q,'p'=>$id]) as $post) {
                $items[$post->ID] = $post->post_title;
            }
        }
        wp_send_json_success($items);
    }

    private static function index(): void {
        $page = max(1,absint($_POST['page'] ?? 1));
        if ($page === 1) {
            delete_transient('jaam_counts');
            if (taxonomy_exists('product_cat')) {
                clean_taxonomy_cache('product_cat');
                delete_transient('wc_term_counts');
            }
        }
        wp_send_json_success(\JaamStore\Catalog\ProductIndex::batch($page));
    }
}
