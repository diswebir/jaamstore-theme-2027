<?php
/**
 * تست فایل uninstall قالب (دور ۶، بند G ممیزی سخت‌گیرانه):
 * پاک‌سازی کامل opt-in — فقط با WP_UNINSTALL_PLUGIN و ثابت
 * JAAMSTORE_REMOVE_DATA_ON_UNINSTALL؛ جدول‌های تایپ‌دار، آپشن‌های
 * jaamstore_*، متاهای _jaam_*، ترنزینت‌های jaam_* و کرون نشست‌ها.
 *
 * @package JaamStore\Tests\Unit
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class UninstallFileTest extends TestCase {

	private function uninstall_source(): string {
		$file = dirname( __DIR__, 2 ) . '/uninstall.php';
		self::assertFileExists( $file );
		$src = file_get_contents( $file );
		self::assertIsString( $src );
		return $src;
	}

	public function test_guarded_by_uninstall_plugin_and_opt_in_constant(): void {
		$src = $this->uninstall_source();
		self::assertStringContainsString( "defined( 'WP_UNINSTALL_PLUGIN' )", $src );
		self::assertStringContainsString( 'JAAMSTORE_REMOVE_DATA_ON_UNINSTALL', $src );
	}

	public function test_drops_typed_tables(): void {
		$src = $this->uninstall_source();
		self::assertStringContainsString( 'jaam_catalog_index', $src );
		self::assertStringContainsString( 'jaam_sessions', $src );
		self::assertStringContainsString( 'DROP TABLE IF EXISTS', $src );
	}

	public function test_removes_options_meta_transients_and_cron(): void {
		$src = $this->uninstall_source();
		// آپشن‌های jaamstore_* و ترنزینت‌های jaam_* (با و بدون timeout).
		self::assertStringContainsString( "'jaamstore_'", $src );
		self::assertStringContainsString( "'_transient_jaam_'", $src );
		self::assertStringContainsString( "'_transient_timeout_jaam_'", $src );
		// متاهای ‎_jaam_*‎ ایندکس.
		self::assertStringContainsString( "'_jaam_'", $src );
		self::assertStringContainsString( 'postmeta', $src );
		// کرون هرس نشست‌ها.
		self::assertStringContainsString( 'jaam_sessions_prune', $src );
		self::assertStringContainsString( 'wp_unschedule_hook', $src );
	}
}
