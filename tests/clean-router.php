<?php
// Only for the loopback PHP development server in CI's disposable WP root.
if (PHP_SAPI !== 'cli-server' || getenv('JAAM_DISPOSABLE') !== '1') exit;
$path = parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if ($path !== '/' && is_file($_SERVER['DOCUMENT_ROOT'].$path)) return false;
define('WP_HOME','http://127.0.0.1:8898');
define('WP_SITEURL',WP_HOME);
define('DISABLE_WP_CRON',true);
$_SERVER['SCRIPT_NAME']='/index.php';
require $_SERVER['DOCUMENT_ROOT'].'/index.php';
