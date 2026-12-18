<?php
/**
 * تست یکپارچه فعال‌سازی قالب: ثبت سرویس‌ها، ساخت برگه‌های سیستمی،
 * مسیریابی فارسی و حالت کلاسیک ۱۰۰٪ (Zero Gutenberg) — روی هارنس وردپرس جعلی.
 *
 * @package JaamStore\Tests\Integration
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Integration;

use JaamStore\Bootstrap;
use JaamStore\Setup\ClassicMode;
use JaamStore\Setup\Permalinks;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/FakeWordPress.php';

final class ThemeActivationTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		jaam_fake_reset_state();
		// Bootstrap::$initialized در یک فرایند بین تست‌ها می‌ماند؛ برای ثبت دوباره هوک‌ها ریست شود.
		$prop = new \ReflectionProperty( Bootstrap::class, 'initialized' );
		$prop->setAccessible( true );
		$prop->setValue( null, false );
	}

	private function registered_filters(): array {
		return $GLOBALS['jaam_fake_hooks']['filters'] ?? [];
	}

	private function apply_first_filter( string $hook, $value, ...$args ) {
		$filters = $this->registered_filters();
		self::assertArrayHasKey( $hook, $filters, 'فیلتر ثبت نشده: ' . $hook );
		$result = $value;
		foreach ( $filters[ $hook ] as $callback ) {
			$result = call_user_func( $callback, $result, ...$args );
		}
		return $result;
	}

	public function test_bootstrap_registers_frontend_and_admin_services(): void {
		Bootstrap::init();

		$actions = $GLOBALS['jaam_fake_hooks']['actions'] ?? [];
		foreach ( [ 'init', 'after_setup_theme', 'wp_enqueue_scripts', 'admin_enqueue_scripts', 'save_post_product', 'woocommerce_update_product' ] as $hook ) {
			self::assertArrayHasKey( $hook, $actions, 'هوک ثبت نشده: ' . $hook );
		}
	}

	public function test_classic_mode_disables_block_editor_everywhere(): void {
		Bootstrap::init();

		// Zero Gutenberg برای نوشته/برگه/محصول و ابزارک‌های بلوکی.
		self::assertFalse( (bool) $this->apply_first_filter( 'use_block_editor_for_post_type', true, 'product' ) );
		self::assertFalse( (bool) $this->apply_first_filter( 'use_block_editor_for_post_type', true, 'post' ) );
		self::assertFalse( (bool) $this->apply_first_filter( 'use_block_editor_for_post', true ) );
		self::assertFalse( (bool) $this->apply_first_filter( 'gutenberg_can_edit_post', true ) );
		self::assertFalse( (bool) $this->apply_first_filter( 'use_widgets_block_editor', true ) );
		// چک‌لیست پلن: فیلتر اختصاصی ویرایشگر محصول ووکامرس هم خاموش است.
		self::assertFalse( (bool) $this->apply_first_filter( 'woocommerce_product_editor_enabled', true ) );

		$GLOBALS['jaam_fake_dequeued_styles'] = [];
		ClassicMode::dequeue_block_styles();
		foreach ( [ 'wp-block-library', 'wp-block-library-theme', 'wc-blocks-style', 'global-styles' ] as $handle ) {
			self::assertContains( $handle, $GLOBALS['jaam_fake_dequeued_styles'] );
		}
	}

	public function test_create_system_pages_is_idempotent_and_assigns_no_missing_template(): void {
		$result = Permalinks::create_system_pages();
		self::assertCount( 14, $result['created'] );

		// اجرای دوم: همه از قبل موجودند (idempotent).
		$second = Permalinks::create_system_pages();
		self::assertCount( 0, $second['created'] );
		self::assertCount( 14, $second['skipped'] );

		// هیچ برگه‌ای قالب ناموجود نگرفته است (بند ب بریف اصلاحات).
		foreach ( $GLOBALS['jaam_fake_pages'] as $page ) {
			self::assertSame( '', (string) get_post_meta( (int) $page['ID'], '_wp_page_template', true ) );
		}

		// برگه فروشگاه به آپشن ووکامرس وصل شده است.
		$shop_id = (int) $GLOBALS['jaam_fake_pages']['shop']['ID'];
		self::assertSame( $shop_id, (int) get_option( 'woocommerce_shop_page_id', 0 ) );
	}

	public function test_persian_aliases_and_page_urls_resolve(): void {
		Permalinks::create_system_pages();

		$blog = Permalinks::find_page_by_slug( 'وبلاگ' );
		self::assertNotNull( $blog );
		self::assertSame( 'blog', $blog->post_name );

		$account = Permalinks::find_page_by_slug( 'my-account' );
		self::assertNotNull( $account );
		self::assertSame( 'my_account', $account->post_name );

		self::assertSame( 'https://example.test/faq', Permalinks::page_url( 'faq' ) );
		self::assertSame( 'https://example.test/shop', Permalinks::page_url( 'shop' ) );
	}

	/** قانون my-account باید به نامک واقعی برگه موجود برود (ووکامرس: my-account)؛ وگرنه 404. */
	public function test_my_account_rewrite_targets_woo_page_slug(): void {
		wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'My account',
				'post_name'   => 'my-account',
			)
		);
		$GLOBALS['jaam_fake_rewrite_rules'] = array();
		Permalinks::register_rewrites();
		self::assertSame( 'index.php?pagename=my-account', $this->rewrite_query_for( 'account' ) );
	}

	/** بدون برگه ووکامرس، قانون به برگه ساخته‌شده قالب (my_account) برود. */
	public function test_my_account_rewrite_targets_theme_page_slug(): void {
		Permalinks::create_system_pages();
		$GLOBALS['jaam_fake_rewrite_rules'] = array();
		Permalinks::register_rewrites();
		self::assertSame( 'index.php?pagename=my_account', $this->rewrite_query_for( 'account' ) );
	}

	private function rewrite_query_for( string $needle ): ?string {
		foreach ( $GLOBALS['jaam_fake_rewrite_rules'] ?? array() as $regex => $rule ) {
			if ( str_contains( (string) $regex, $needle ) ) {
				return (string) $rule['query'];
			}
		}
		return null;
	}
}
