<?php
/**
 * چک‌های یکپارچه CI جم‌استور — اجرا با WP-CLI پس از بوت‌استرپ وردپرس:
 *
 *   JAAM_CI_PHASE=statuses wp eval-file tools/ci/integration.php --path=<wp>
 *
 * فازها: statuses | pages | table | seed | order | seo
 * - statuses: ثبت wc-jaam-awaiting در get_post_stati و wc_get_order_statuses.
 * - pages:    وجود همه برگه‌های سیستمی قالب پس از فعال‌سازی (بدون ویرایشگر).
 * - table:    وجود جدول ایندکس کاتالوگ.
 * - seed:     ساخت دسته/محصول/نوشته تستی + backfill ایندکس؛ خروجی PRODUCT_ID/URL.
 * - order:    یافتن سفارش JM با متای _jaam_tracking_code (env: JAAM_CI_CODE).
 * - seo:      فعال‌بودن تشخیص افزونه SEO و توقف render متا/اسکیمای داخلی قالب.
 *
 * این فایل بخشی از بسته قالب نیست (داخل tools/ ریپو می‌ماند).
 */

function jaam_ci_fail( string $message ): void {
	fwrite( STDERR, "[integration] FAIL: {$message}\n" );
	// خروجی annotation برای CI (لاگ کامل گام در دسترس نیست؛ annotation از API خواناست).
	$phase_name = (string) ( getenv( 'JAAM_CI_PHASE' ) ?: 'cli' );
	$ann = str_replace( array( '%', "\r", "\n" ), array( '%25', '%0D', '%0A' ), $message );
	echo "::error title=integration-{$phase_name}::{$ann}\n";
	exit( 1 );
}

function jaam_ci_ok( string $what ): void {
	echo "[integration] OK: {$what}\n";
}

$phase = (string) ( getenv( 'JAAM_CI_PHASE' ) ?: '' );

try {
switch ( $phase ) {
	case 'statuses':
		$stati     = get_post_stati();
		$stati_sl  = isset( $stati[0] ) ? $stati : array_keys( (array) $stati );
		$raw_reg   = isset( $GLOBALS['wp_post_statuses']['wc-jaam-awaiting'] );
		if ( ! $raw_reg && ! in_array( 'wc-jaam-awaiting', (array) $stati_sl, true ) ) {
			$jaam_theme = wp_get_theme( 'jaamstore' );
			$diag = array(
				'stylesheet=' . get_stylesheet(),
				'opt_template=' . get_option( 'template' ),
				'opt_stylesheet=' . get_option( 'stylesheet' ),
				'jaam_exists_style=' . ( file_exists( ABSPATH . 'wp-content/themes/jaamstore/style.css' ) ? 'yes' : 'no' ),
				'jaam_exists_index=' . ( file_exists( ABSPATH . 'wp-content/themes/jaamstore/index.php' ) ? 'yes' : 'no' ),
				'jaam_exists_functions=' . ( file_exists( ABSPATH . 'wp-content/themes/jaamstore/functions.php' ) ? 'yes' : 'no' ),
				'jaam_name=' . $jaam_theme->get( 'Name' ),
				'jaam_errors=' . ( $jaam_theme->errors ? implode( ',', array_keys( $jaam_theme->errors ) ) : 'valid' ),
				'jaam_option=' . ( function_exists( 'jaam_option' ) ? 'yes' : 'no' ),
				'did_init=' . did_action( 'init' ),
				'raw_registered=' . ( $raw_reg ? 'yes' : 'no' ),
			);
			jaam_ci_fail( 'wc-jaam-awaiting missing; diag: ' . implode( '; ', $diag ) . '; stati=' . implode( ',', (array) $stati_sl ) );
		}
		$statuses = wc_get_order_statuses();
		if ( ! isset( $statuses['wc-jaam-awaiting'] ) ) {
			jaam_ci_fail( 'wc-jaam-awaiting missing from wc_get_order_statuses(); keys tail: ' . implode( ',', array_slice( array_keys( (array) $statuses ), -8 ) ) );
		}
		jaam_ci_ok( 'custom order status wc-jaam-awaiting registered' );
		break;

	case 'pages':
		$slugs = array( 'shop', 'categories', 'daily-price', 'compare', 'wishlist', 'cart', 'checkout', 'tracing', 'blog', 'faq', 'terms', 'licenses', 'contact' );
		$missing = array();
		foreach ( $slugs as $slug ) {
			if ( ! get_page_by_path( $slug ) ) {
				$missing[] = $slug;
			}
		}
		// برگه حساب: قالب برگه my-account ووکامرس را reuse می‌کند (نامک my_account مستعار آن است).
		if ( ! get_page_by_path( 'my_account' ) && ! get_page_by_path( 'my-account' ) ) {
			$missing[] = 'my_account|my-account';
		}
		if ( $missing ) {
			jaam_ci_fail( 'system pages missing: ' . implode( ', ', $missing ) );
		}
		jaam_ci_ok( 'all system pages auto-created on activation' );
		break;

	case 'table':
		if ( ! \JaamStore\Catalog\CatalogIndex::ensure_ready() ) {
			jaam_ci_fail( 'CatalogIndex::ensure_ready() returned false' );
		}
		global $wpdb;
		$table = \JaamStore\Catalog\CatalogIndex::table_name();
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- چک وجود جدول ایندکس در CI.
		if ( $found !== $table ) {
			jaam_ci_fail( "catalog index table {$table} not found" );
		}
		jaam_ci_ok( "catalog index table {$table} exists" );
		break;

	case 'seed':
		$term = wp_insert_term( 'JM CI Category', 'product_cat' );
		if ( is_wp_error( $term ) ) {
			jaam_ci_fail( 'category create failed: ' . $term->get_error_message() );
		}
		$cat_id = (int) $term['term_id'];

		$product = new \WC_Product_Simple();
		$product->set_name( 'JM CI Product' );
		$product->set_status( 'publish' );
		$product->set_regular_price( '150000' );
		$product->set_catalog_visibility( 'visible' );
		$product->set_stock_status( 'instock' );
		$product->set_manage_stock( false );
		$product->set_category_ids( array( $cat_id ) );
		$product_id = $product->save();
		if ( ! $product_id || is_wp_error( $product_id ) ) {
			jaam_ci_fail( 'product create failed' );
		}

		$post_id = wp_insert_post(
			array(
				'post_title'   => 'JM CI Post',
				'post_status'  => 'publish',
				'post_type'    => 'post',
				'post_content' => 'JM CI post body.',
			)
		);
		if ( ! $post_id || is_wp_error( $post_id ) ) {
			jaam_ci_fail( 'post create failed' );
		}

		\JaamStore\Catalog\CatalogIndex::backfill_all();

		echo 'PRODUCT_ID=' . (int) $product_id . "\n";
		echo 'PRODUCT_URL=' . get_permalink( $product_id ) . "\n";
		echo 'POST_URL=' . get_permalink( $post_id ) . "\n";
		jaam_ci_ok( 'seeded product + post, catalog index backfilled' );
		break;

	case 'catalogprobe':
		$pid    = (int) ( getenv( 'JAAM_CI_PRODUCT_ID' ) ?: 0 );
		$norm   = \JaamStore\Catalog\CollectionQuery::normalize_params( array() );
		$ref    = new \ReflectionMethod( \JaamStore\Catalog\CollectionQuery::class, 'cache_key' );
		$ref->setAccessible( true );
		$ckey   = $ref->invoke( null, $norm, 'groups2', null );
		$cached = get_transient( $ckey );
		$ann    = static function ( string $label, string $value ): void {
			echo "::warning title=catalogprobe-{$label}::" . str_replace( array( '%', "\n", "\r" ), array( '%25', '|', '%0D' ), $value ) . "\n";
		};
		$ann( 'template-opt', (string) get_template() . '|' . (string) get_stylesheet() . '|desc=' . (string) get_bloginfo( 'description' ) );
		global $wpdb;
		$horizon_posts = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_type, post_status, post_title FROM {$wpdb->posts} WHERE post_title LIKE %s OR post_content LIKE %s LIMIT 5", '%' . $wpdb->esc_like( 'horizon' ) . '%', '%' . $wpdb->esc_like( 'horizon' ) . '%' ), ARRAY_A );
		$ann( 'horizon-posts', wp_json_encode( $horizon_posts ) );
		$horizon_opts = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_value LIKE %s LIMIT 10", '%' . $wpdb->esc_like( 'horizon' ) . '%' ) );
		$ann( 'horizon-options', implode( ',', (array) $horizon_opts ) );
		$ann( 'cache-version', (string) get_option( 'jaamstore_coll_ver', 1 ) );
		$ann( 'cache-key', (string) $ckey );
		$ann( 'cached-total', is_array( $cached ) ? (string) ( $cached['total'] ?? '?' ) : 'miss' );
		foreach ( array( '_jaam_can_order', '_jaam_price', '_jaam_search_index', '_stock_status', '_visibility' ) as $meta_key ) {
			$ann( 'meta-' . $meta_key, substr( (string) get_post_meta( $pid, $meta_key, true ), 0, 80 ) );
		}
		$ann( 'post-status', (string) get_post_status( $pid ) );
		$shop_page = get_page_by_path( 'shop' );
		$ann( 'shop-page', $shop_page ? ( 'id=' . $shop_page->ID . ' title=' . $shop_page->post_title . ' tplmeta=' . (string) get_post_meta( $shop_page->ID, '_wp_page_template', true ) . ' contentlen=' . strlen( (string) $shop_page->post_content ) . ' contenthead=' . substr( (string) $shop_page->post_content, 0, 60 ) ) : 'none' );
		$ann( 'wc-shop-page-id', (string) get_option( 'woocommerce_shop_page_id', 0 ) );
		$ann( 'stylesheet', (string) get_stylesheet() );
		$ann( 'locate-archive', (string) locate_template( array( 'woocommerce/archive-product.php', 'archive-product.php' ) ) );
		$ann( 'locate-page', (string) locate_template( 'page.php' ) );
		$result = \JaamStore\Catalog\CollectionQuery::query( array() );
		$ann( 'query-total', (string) ( $result['total'] ?? -1 ) . ' ids=' . implode( ',', array_map( static fn ( $d ) => (string) ( $d['id'] ?? '' ), (array) ( $result['products'] ?? array() ) ) ) );
		delete_transient( $ckey );
		$result2 = \JaamStore\Catalog\CollectionQuery::query( array() );
		$ann( 'query-after-purge-total', (string) ( $result2['total'] ?? -1 ) );
		jaam_ci_ok( 'catalog probe dumped' );
		break;

	case 'order':
		$code = (string) ( getenv( 'JAAM_CI_CODE' ) ?: '' );
		if ( '' === $code ) {
			jaam_ci_fail( 'JAAM_CI_CODE env is empty' );
		}
		$ids = wc_get_orders(
			array(
				'meta_key'   => '_jaam_tracking_code',
				'meta_value' => $code,
				'return'     => 'ids',
			)
		);
		if ( ! $ids ) {
			jaam_ci_fail( "no order found for tracking code {$code}" );
		}
		$order = wc_get_order( (int) $ids[0] );
		if ( ! $order || 'jaam-awaiting' !== $order->get_status() ) {
			jaam_ci_fail( "order {$code} not in wc-jaam-awaiting status" );
		}
		jaam_ci_ok( "order {$code} exists with wc-jaam-awaiting status" );
		break;

	case 'seo':
		if ( ! \JaamStore\Seo\MetaTags::seo_plugin_active() ) {
			jaam_ci_fail( 'MetaTags::seo_plugin_active() is false (SEO plugin not detected)' );
		}
		ob_start();
		\JaamStore\Seo\MetaTags::render();
		$meta_out = (string) ob_get_clean();
		ob_start();
		\JaamStore\Seo\SchemaBuilder::render_all();
		$schema_out = (string) ob_get_clean();
		if ( '' !== trim( $meta_out ) ) {
			jaam_ci_fail( 'internal meta tags still rendered with SEO plugin active' );
		}
		if ( '' !== trim( $schema_out ) ) {
			jaam_ci_fail( 'internal schema still rendered with SEO plugin active' );
		}
		jaam_ci_ok( 'internal meta/schema suppressed with SEO plugin active' );
		break;

	default:
		jaam_ci_fail( 'unknown JAAM_CI_PHASE: ' . $phase );
}
} catch ( \Throwable $e ) {
	jaam_ci_fail( 'uncaught ' . get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() );
}
