<?php
/**
 * تست حالت کلاسیک ۱۰۰٪ (ClassicMode — فاز ۱): خاموش بودن گوتنبرگ در همه
 * بافت‌ها، حذف CSS بلوک‌ها از فرانت و ردیف دوم TinyMCE (شامل styleselect
 * برای تیترهای H2/H3 فهرست مطالب مقاله).
 *
 * بازبینی دور ۴: این بخش قبلاً تست نداشت.
 *
 * @package JaamStore\Tests\Integration
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Integration;

use JaamStore\Setup\ClassicMode;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/FakeWordPress.php';

final class ClassicModeTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		jaam_fake_reset_state();
		unset( $GLOBALS['jaam_fake_hooks'], $GLOBALS['jaam_fake_dequeued_styles'] );
	}

	public function test_block_editor_disabled_everywhere(): void {
		ClassicMode::register();

		$filters = $GLOBALS['jaam_fake_hooks']['filters'] ?? [];
		foreach ( [ 'use_block_editor_for_post', 'use_block_editor_for_post_type', 'gutenberg_can_edit_post', 'use_widgets_block_editor', 'woocommerce_product_editor_enabled' ] as $hook ) {
			self::assertArrayHasKey( $hook, $filters, $hook );
			foreach ( $filters[ $hook ] as $cb ) {
				if ( '__return_false' === $cb ) {
					self::assertFalse( (bool) call_user_func( $cb, true ), $hook );
				}
			}
		}
	}

	public function test_block_styles_dequeued_on_frontend(): void {
		ClassicMode::dequeue_block_styles();

		$done = $GLOBALS['jaam_fake_dequeued_styles'] ?? [];
		foreach ( [ 'wp-block-library', 'wp-block-library-theme', 'wc-blocks-style', 'global-styles', 'wp-block-template' ] as $handle ) {
			self::assertContains( $handle, $done, $handle );
		}
	}

	public function test_tinymce_second_row_supports_article_headings(): void {
		$row2 = ClassicMode::classic_toolbar_second_row( [] );

		self::assertContains( 'styleselect', $row2 );
		self::assertContains( 'table', $row2 );
		self::assertContains( 'pastetext', $row2 );
		// ردیف اول دست‌نخورده می‌ماند.
		self::assertSame( [ 'bold', 'italic' ], ClassicMode::classic_toolbar( [ 'bold', 'italic' ] ) );
	}
}
