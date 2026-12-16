<?php
// WordPress does not load inactive themes or invoke theme uninstall.php on deletion.
defined('ABSPATH') || exit;
add_action('delete_theme', static function (string $stylesheet): void {
    if ($stylesheet !== 'jaamstore') return;
    $file = get_theme_root($stylesheet) . '/jaamstore/uninstall.php';
    if (!is_file($file)) return;
    define('JAAM_REMOVAL_REQUEST', true);
    $cleanup = require $file;
    add_action('deleted_theme', static function ($theme, $deleted) use ($cleanup): void {
        if ($theme !== 'jaamstore' || !$deleted) return;
        if (!is_multisite()) {
            $cleanup();
            return;
        }
        for ($offset = 0; ; $offset += 100) {
            $sites = get_sites(['fields'=>'ids', 'number'=>100, 'offset'=>$offset]);
            foreach ($sites as $site) {
                switch_to_blog($site);
                try { $cleanup(); } finally { restore_current_blog(); }
            }
            if (count($sites) < 100) break;
        }
    }, 10, 2);
});
