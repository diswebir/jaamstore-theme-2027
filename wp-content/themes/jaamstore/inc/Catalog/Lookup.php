<?php
namespace JaamStore\Catalog;

final class Lookup
{
    public static function install(): bool
    {
        global $wpdb;
        if (get_option('jaam_lookup_schema') === '1') return true;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $tables = [
            'catalog' => "post_id bigint unsigned NOT NULL,
                revision char(16) NOT NULL,
                brand varchar(191) NOT NULL,
                can_order tinyint NOT NULL,
                price bigint unsigned NOT NULL,
                image tinyint NOT NULL,
                PRIMARY KEY  (post_id),
                KEY brand (brand),
                KEY ordering (can_order,price)",
            'tokens' => "post_id bigint unsigned NOT NULL,
                revision char(16) NOT NULL,
                token varchar(150) NOT NULL,
                PRIMARY KEY  (post_id,revision,token),
                KEY search_token (token,post_id)",
            'offers' => "post_id bigint unsigned NOT NULL,
                revision char(16) NOT NULL,
                storage varchar(20) NOT NULL,
                ram varchar(20) NOT NULL,
                available tinyint NOT NULL,
                amount bigint unsigned NOT NULL,
                PRIMARY KEY  (post_id,revision,storage,ram,available,amount),
                KEY capacity (storage,ram,available,amount),
                KEY memory (ram,post_id),
                KEY stock (available,amount),
                KEY price (amount,post_id)",
        ];
        foreach ($tables as $suffix => $fields) {
            $table = $wpdb->prefix . 'jaam_' . $suffix;
            dbDelta("CREATE TABLE $table (\n$fields\n) ENGINE=InnoDB $charset;");
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) return false;
        }
        update_option('jaam_lookup_schema', '1');
        return true;
    }

    public static function remove(int $id): bool
    {
        global $wpdb;
        foreach (['catalog','tokens','offers'] as $name) {
            if ($wpdb->delete($wpdb->prefix . 'jaam_' . $name, ['post_id'=>$id]) === false) return false;
        }
        return true;
    }

    public static function write(int $id, array $meta, array $rows): bool
    {
        global $wpdb;
        if (!self::install()) return false;
        $prefix = $wpdb->prefix . 'jaam_';
        // Publish a new generation only after both sets of rows have been written.
        // Never commit or roll back a transaction owned by WooCommerce.
        $old = $wpdb->get_var($wpdb->prepare("SELECT revision FROM {$prefix}catalog WHERE post_id=%d", $id));
        if ($wpdb->last_error) return false;
        $revision = bin2hex(random_bytes(8));
        $tokens = [];
        foreach (array_merge(explode(' ', $meta['search_index']), Normalizer::tokens($meta['search_index'])) as $token) {
            if ($token !== '') $tokens[] = $wpdb->prepare('(%d,%s,%s)', $id, $revision, wp_html_excerpt($token,150));
        }
        $offers = [];
        foreach ($rows as $row) {
            $offers[] = $wpdb->prepare('(%d,%s,%s,%s,%d,%d)', $id, $revision, ...explode('|',$row));
        }
        $ok = (!$tokens || $wpdb->query("INSERT INTO {$prefix}tokens (post_id,revision,token) VALUES " . implode(',', array_unique($tokens)) . ' ON DUPLICATE KEY UPDATE post_id=VALUES(post_id)') !== false)
            && (!$offers || $wpdb->query("INSERT INTO {$prefix}offers (post_id,revision,storage,ram,available,amount) VALUES " . implode(',', $offers)) !== false)
            && $wpdb->replace($prefix.'catalog', [
                'post_id'=>$id, 'revision'=>$revision, 'brand'=>$meta['brand'], 'can_order'=>$meta['can_order'],
                'price'=>$meta['price'], 'image'=>$meta['image'],
            ]) !== false;
        $discard = $ok ? $old : $revision;
        if ($discard) {
            foreach (['tokens','offers'] as $name) {
                $wpdb->delete($prefix.$name, ['post_id'=>$id, 'revision'=>$discard]);
            }
        }
        return $ok;
    }
}
