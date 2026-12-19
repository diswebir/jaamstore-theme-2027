<?php
namespace JaamStore\Catalog;

final class Lookup
{
    public const VERSION = 2;

    public static function install(): bool
    {
        global $wpdb;
        if ((int) get_option('jaam_lookup_schema') >= self::VERSION) return true;
        return Mutex::run('schema', [self::class, 'migrate']);
    }

    public static function migrate(): bool
    {
        global $wpdb;
        if ((int) get_option('jaam_lookup_schema') >= self::VERSION) return true;
        // v1 -> v2: dbDelta adds a blank fingerprint; existing generations stay readable.

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $tables = [
            'catalog' => "post_id bigint unsigned NOT NULL,
                revision char(16) NOT NULL,
                fingerprint char(64) NOT NULL DEFAULT '',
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
        if (!$wpdb->get_var("SHOW COLUMNS FROM {$wpdb->prefix}jaam_catalog LIKE 'fingerprint'")) return false;
        delete_option('jaam_catalog_stamp');
        update_option('jaam_lookup_schema', self::VERSION);
        Rebuild::schedule();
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
        $previous = $wpdb->get_row($wpdb->prepare("SELECT revision, fingerprint FROM {$prefix}catalog WHERE post_id=%d", $id));
        if ($wpdb->last_error) return false;
        $old = $previous->revision ?? null;
        $hash = hash('sha256', serialize([self::VERSION, $meta, $rows]));
        if (($previous->fingerprint ?? '') === $hash) return true;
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
                'post_id'=>$id, 'revision'=>$revision, 'fingerprint'=>$hash, 'brand'=>$meta['brand'], 'can_order'=>$meta['can_order'],
                'price'=>$meta['price'], 'image'=>$meta['image'],
            ]) !== false;
        $discard = $ok ? $old : $revision;
        if ($discard) {
            foreach (['tokens','offers'] as $name) {
                $wpdb->delete($prefix.$name, ['post_id'=>$id, 'revision'=>$discard]);
            }
        }
        if ($ok) {
            wp_cache_set_posts_last_changed();
            do_action('jaam_index_written', $id);
        }
        return $ok;
    }
}
