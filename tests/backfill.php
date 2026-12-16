<?php
declare(strict_types=1);
// Isolate cursor, retry and scheduling logic from WooCommerce and the database.
namespace JaamStore;
if (PHP_SAPI !== 'cli' || defined('ABSPATH')) exit;
final class Bootstrap {
    public static function settings(string $tab): array { return []; }
}
namespace JaamStore\Catalog;
require dirname(__DIR__) . '/wp-content/themes/jaamstore/inc/Catalog/Rebuild.php';
final class Mutex {
    public static function run(string $key, callable $work): mixed { return $work(); }
}
final class ProductAdapter {
    public static array $done = [];
    public static bool $fail = true;
    public static function index(int $id): bool {
        if (self::$fail && $id === 35) return false;
        self::$done[$id] = true;
        return true;
    }
}
function get_option($key) { return $GLOBALS['options'][$key] ?? false; }
function update_option($key, $value, $autoload) { $GLOBALS['options'][$key] = $value; return true; }
function delete_option($key) { unset($GLOBALS['options'][$key]); }
function delete_transient($key) {}
function wc_delete_product_transients() {}
function wp_generate_uuid4() { return 'batch'; }
function wp_next_scheduled($event) { return $GLOBALS['cron'][$event] ?? false; }
function wp_schedule_single_event($time, $event) { $GLOBALS['cron'][$event][] = $time; }
function _prime_post_caches($ids, $terms, $meta) {}
function function_exists($name) { return $name === 'wc_get_product'; }
function error_log($message) { $GLOBALS['error'] = $message; }
function check($ok, $label) { if (!$ok) throw new \RuntimeException($label); }
$wpdb = new class {
    public string $posts = 'posts';
    public string $last_error = '';
    public function prepare($sql, $cursor, $limit) { return [$cursor, $limit]; }
    public function get_col($params) { return array_slice(range(1, 65), ...$params); }
};
Rebuild::schedule();
Rebuild::schedule();
check(count(wp_next_scheduled(Rebuild::EVENT)) === 1, 'duplicate schedule');
foreach ([30,30,60,65] as $step=>$expected) {
    check(wp_next_scheduled(Rebuild::EVENT), 'missing follow-up');
    unset($cron[Rebuild::EVENT]);
    Rebuild::worker();
    if ($step === 1) {
        check(str_contains($error, '35'), 'missing error');
        ProductAdapter::$fail = false;
    }
    if ($step < 3) check(get_option('jaam_catalog_rebuild')['last'] === $expected, 'cursor');
}
check(array_keys(ProductAdapter::$done) === range(1,65), 'missing product');
check(!Rebuild::required() && !wp_next_scheduled(Rebuild::EVENT), 'completion');
echo "Backfill scheduler: 65 IDs, failure at 35, resume and completion OK.\n";
