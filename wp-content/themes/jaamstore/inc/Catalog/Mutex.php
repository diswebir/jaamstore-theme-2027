<?php
declare(strict_types=1);
namespace JaamStore\Catalog;

/** Connection-scoped MySQL/MariaDB locks expire on disconnect, including fatal exits. */
final class Mutex
{
    public static function run(string $resource, callable $work): mixed
    {
        global $wpdb;
        $key = hash('sha256', DB_NAME . ':' . $wpdb->prefix . ':jaam:' . $resource);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)', $key)) !== 1) return false;
        try {
            return $work();
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $key));
        }
    }
}
