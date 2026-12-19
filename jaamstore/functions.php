<?php
/**
 * نقطه ورود قالب جم استور.
 *
 * ثبت Autoloader‏ PSR-4 برای فضای نام JaamStore و راه‌اندازی تفکیک‌شده
 * سرویس‌های فرانت‌اند و پیشخوان ادمین در Bootstrap.
 *
 * @package JaamStore
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/inc/Bootstrap.php';

\JaamStore\Bootstrap::init();
