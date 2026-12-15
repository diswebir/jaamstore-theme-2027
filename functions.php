<?php
/**
 * jaamstore — نقطه ورود قالب
 *
 * ثبت PSR-4 Autoloader برای فضای نام JaamStore\ و راه‌اندازی سرویس‌های
 * فرانت‌اند و پیشخوان ادمین از طریق JaamStore\Bootstrap.
 *
 * @package JaamStore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'JAAMSTORE_VERSION', '1.0.0' );
define( 'JAAMSTORE_FILE', __FILE__ );
define( 'JAAMSTORE_DIR', get_template_directory() );
define( 'JAAMSTORE_URI', get_template_directory_uri() );

require_once JAAMSTORE_DIR . '/inc/Bootstrap.php';

JaamStore\Bootstrap::init();
