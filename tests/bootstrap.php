<?php
/**
 * jaamstore — بوت‌استرپ تست‌ها
 *
 * این بوت‌استرپ تست‌ها را بدون نیاز به نصب وردپرس اجرا می‌کند:
 *  ۱) ثابت‌های محیطی قالب (ABSPATH، JAAMSTORE_DIR و…)
 *  ۲) Autoloader فضای نام JaamStore\ به پوشه inc/
 *  ۳) Stub (شبیه‌سازی حافظه‌ای) توابع و کلاس‌های وردپرس/ووکامرس مورد استفاده کلاس‌های واحد
 *
 * برای اجرا:
 *   composer require --dev phpunit/phpunit
 *   ./vendor/bin/phpunit -c tests/phpunit.xml.dist
 *
 * @package JaamStore
 */

declare( strict_types=1 );

error_reporting( E_ALL );

// ————— ثابت‌های محیطی —————
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', sys_get_temp_dir() . '/jaamstore-fake-wp/' );
}
if ( ! defined( 'JAAMSTORE_DIR' ) ) {
	define( 'JAAMSTORE_DIR', dirname( __DIR__ ) );
}
if ( ! defined( 'JAAMSTORE_URI' ) ) {
	define( 'JAAMSTORE_URI', 'https://example.test/wp-content/themes/jaamstore' );
}
if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}
if ( ! defined( 'OBJECT' ) ) {
	define( 'OBJECT', 'OBJECT' );
}

if ( ! defined( 'JAAMSTORE_VERSION' ) ) {
	define( 'JAAMSTORE_VERSION', '1.0.0' );
}

// ————— Autoloader فضای نام قالب —————
spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'JaamStore\\';

		if ( ! str_starts_with( $class, $prefix ) ) {
			return;
		}

		$relative = substr( $class, strlen( $prefix ) );
		$file     = JAAMSTORE_DIR . '/inc/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

/* ==========================================================================
   حافظه‌های شبیه‌سازی‌شده
   ========================================================================== */

$GLOBALS['jaam_test'] = array(
	'options'       => array(),
	'postmeta'      => array(),
	'termmeta'      => array(),
	'transients'    => array(),
	'posts'         => array(),
	'terms'          => array(),
	'term_list'      => array(),
	'pages'          => array(),
	'wc_pages'       => array(),
	'menus'          => array(),
	'menu_items'     => array(),
	'menu_locations' => array(),
	'rest_routes'    => array(),
	'last_query'     => null,
	'wc_currency'    => 'IRR',
	'attached_url'   => array(),
	'permalink'      => array(),
);

/**
 * بازنشانی وضعیت بین تست‌ها.
 */
function jaam_test_reset(): void {
	$GLOBALS['jaam_test']['options']    = array();
	$GLOBALS['jaam_test']['postmeta']   = array();
	$GLOBALS['jaam_test']['termmeta']   = array();
	$GLOBALS['jaam_test']['transients'] = array();
	$GLOBALS['jaam_test']['posts']      = array();
	$GLOBALS['jaam_test']['terms']          = array();
	$GLOBALS['jaam_test']['term_list']      = array();
	$GLOBALS['jaam_test']['pages']          = array();
	$GLOBALS['jaam_test']['wc_pages']       = array();
	$GLOBALS['jaam_test']['menus']          = array();
	$GLOBALS['jaam_test']['menu_items']     = array();
	$GLOBALS['jaam_test']['menu_locations'] = array();
	$GLOBALS['jaam_test']['rest_routes']    = array();
	$GLOBALS['jaam_test']['last_query'] = null;
	$GLOBALS['jaam_test']['wc_currency'] = 'IRR';
	$GLOBALS['jaam_test']['taxonomies'] = array();
}

/* ==========================================================================
   Stub های هسته وردپرس
   ========================================================================== */

if ( ! function_exists( 'get_option' ) ) {
	function get_option( string $name, $default = false ) {
		return $GLOBALS['jaam_test']['options'][ $name ] ?? $default;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	function update_option( string $name, $value, $autoload = null ): bool {
		$GLOBALS['jaam_test']['options'][ $name ] = $value;

		return true;
	}
}

if ( ! function_exists( 'add_option' ) ) {
	function add_option( string $name, $value = '', $deprecated = '', $autoload = 'yes' ): bool {
		if ( array_key_exists( $name, $GLOBALS['jaam_test']['options'] ) ) {
			return false;
		}
		$GLOBALS['jaam_test']['options'][ $name ] = $value;

		return true;
	}
}

if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( string $name ): bool {
		unset( $GLOBALS['jaam_test']['options'][ $name ] );

		return true;
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $value ): string {
		$value = (string) $value;
		$value = strip_tags( $value );
		$value = preg_replace( '/[\r\n\t]+/', ' ', $value ) ?? $value;

		return trim( (string) $value );
	}
}

if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	function sanitize_textarea_field( $value ): string {
		return trim( strip_tags( (string) $value ) );
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ): string {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ) ?? '';
	}
}

if ( ! function_exists( 'sanitize_title' ) ) {
	function sanitize_title( $title ): string {
		$title = strtolower( (string) $title );
		$title = preg_replace( '/[^a-z0-9\x{0600}-\x{06FF}\-_ ]+/u', '', $title ) ?? $title;

		return trim( str_replace( ' ', '-', $title ) );
	}
}

if ( ! function_exists( 'wp_kses_post' ) ) {
	function wp_kses_post( $content ): string {
		// حذف تگ‌های خطرناک، نگه‌داشتن HTML ساده (تقریب سبک wp_kses_post).
		$content = preg_replace( '#<script\b[^>]*>.*?</script>#is', '', (string) $content ) ?? '';
		$content = preg_replace( '#<iframe\b[^>]*>.*?</iframe>#is', '', $content ) ?? $content;
		$content = preg_replace( '/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|\S+)/i', '', $content ) ?? $content;

		return $content;
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) {
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ): string {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ): string {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $url ): string {
		return filter_var( (string) $url, FILTER_SANITIZE_URL ) ?: '';
	}
}

if ( ! function_exists( 'esc_js' ) ) {
	function esc_js( $text ): string {
		return addslashes( (string) $text );
	}
}

if ( ! function_exists( '__' ) ) {
	function __( string $text, string $domain = 'default' ): string {
		return $text;
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( string $text, string $domain = 'default' ): string {
		return $text;
	}
}

if ( ! function_exists( 'esc_attr__' ) ) {
	function esc_attr__( string $text, string $domain = 'default' ): string {
		return $text;
	}
}

if ( ! function_exists( '_e' ) ) {
	function _e( string $text, string $domain = 'default' ): void {
		echo $text;
	}
}

if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( string $text, string $domain = 'default' ): void {
		echo htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_attr_e' ) ) {
	function esc_attr_e( string $text, string $domain = 'default' ): void {
		echo htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( string $hook, $value, ...$args ) {
		return $value;
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): bool {
		return true;
	}
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): bool {
		return true;
	}
}

if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( string $capability, ...$args ): bool {
		return true;
	}
}

if ( ! function_exists( 'delete_transient' ) ) {
	function delete_transient( string $key ): bool {
		unset( $GLOBALS['jaam_test']['transients'][ $key ] );

		return true;
	}
}

if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( string $key, $value, $expiration = 0 ): bool {
		$GLOBALS['jaam_test']['transients'][ $key ] = $value;

		return true;
	}
}

if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( string $key ) {
		return $GLOBALS['jaam_test']['transients'][ $key ] ?? false;
	}
}

if ( ! function_exists( 'home_url' ) ) {
	function home_url( string $path = '' ): string {
		return 'https://example.test' . $path;
	}
}

/* ==========================================================================
   Stub های متادیتا و پست
   ========================================================================== */

if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( int $post_id, string $key = '', bool $single = false ) {
		$value = $GLOBALS['jaam_test']['postmeta'][ $post_id ][ $key ] ?? '';

		return $single ? $value : array( $value );
	}
}

if ( ! function_exists( 'update_post_meta' ) ) {
	function update_post_meta( int $post_id, string $key, $value, $prev_value = '' ): bool {
		$GLOBALS['jaam_test']['postmeta'][ $post_id ][ $key ] = $value;

		return true;
	}
}

if ( ! function_exists( 'delete_post_meta' ) ) {
	function delete_post_meta( int $post_id, string $key, $value = '' ): bool {
		unset( $GLOBALS['jaam_test']['postmeta'][ $post_id ][ $key ] );

		return true;
	}
}

if ( ! function_exists( 'get_term_meta' ) ) {
	function get_term_meta( int $term_id, string $key = '', bool $single = false ) {
		$value = $GLOBALS['jaam_test']['termmeta'][ $term_id ][ $key ] ?? '';

		return $single ? $value : array( $value );
	}
}

if ( ! function_exists( 'update_term_meta' ) ) {
	function update_term_meta( int $term_id, string $key, $value, $prev_value = '' ): bool {
		$GLOBALS['jaam_test']['termmeta'][ $term_id ][ $key ] = $value;

		return true;
	}
}

if ( ! function_exists( 'get_post_type' ) ) {
	function get_post_type( $post = null ): string|false {
		$id = is_numeric( $post ) ? (int) $post : 0;

		return $GLOBALS['jaam_test']['posts'][ $id ]['post_type'] ?? false;
	}
}

if ( ! function_exists( 'get_the_title' ) ) {
	function get_the_title( $post = 0 ): string {
		$id = (int) $post;

		return $GLOBALS['jaam_test']['posts'][ $id ]['post_title'] ?? '';
	}
}

if ( ! function_exists( 'get_post' ) ) {
	function get_post( $post = null, $output = OBJECT, $filter = 'raw' ) {
		$id = is_numeric( $post ) ? (int) $post : 0;
		$data = $GLOBALS['jaam_test']['posts'][ $id ] ?? null;

		if ( ! $data ) {
			return null;
		}

		return (object) array_merge( array( 'ID' => $id ), $data );
	}
}

if ( ! function_exists( 'get_permalink' ) ) {
	function get_permalink( $post = 0, $leavename = false ) {
		$id = (int) $post;

		return $GLOBALS['jaam_test']['permalink'][ $id ] ?? ( 'https://example.test/?p=' . $id );
	}
}

if ( ! function_exists( 'has_post_thumbnail' ) ) {
	function has_post_thumbnail( $post = 0 ): bool {
		$id = (int) $post;

		return ! empty( $GLOBALS['jaam_test']['postmeta'][ $id ]['_thumbnail_id'] );
	}
}

if ( ! function_exists( 'get_post_thumbnail_id' ) ) {
	function get_post_thumbnail_id( $post = 0 ): int {
		$id = (int) $post;

		return (int) ( $GLOBALS['jaam_test']['postmeta'][ $id ]['_thumbnail_id'] ?? 0 );
	}
}

if ( ! function_exists( 'wp_get_attachment_image_url' ) ) {
	function wp_get_attachment_image_url( int $attachment_id, string $size = 'thumbnail' ) {
		return $GLOBALS['jaam_test']['attached_url'][ $attachment_id ] ?? false;
	}
}

if ( ! function_exists( 'wp_get_post_terms' ) ) {
	function wp_get_post_terms( int $post_id, string $taxonomy, array $args = array() ) {
		$terms = $GLOBALS['jaam_test']['postmeta'][ $post_id ]['_terms_' . $taxonomy ] ?? array();

		if ( isset( $args['fields'] ) && 'names' === $args['fields'] ) {
			return array_map(
				static fn( $t ) => is_object( $t ) ? $t->name : (string) $t,
				$terms
			);
		}
		if ( isset( $args['fields'] ) && 'slugs' === $args['fields'] ) {
			return array_map(
				static fn( $t ) => is_object( $t ) ? $t->slug : (string) $t,
				$terms
			);
		}

		return $terms;
	}
}

if ( ! function_exists( 'get_posts' ) ) {
	function get_posts( $args = array() ): array {
		// ساده‌سازی: لیست شناسه‌های ثبت‌شده در حافظه تست.
		$ids = array_keys( $GLOBALS['jaam_test']['posts'] );

		if ( isset( $args['fields'] ) && 'ids' === $args['fields'] ) {
			return $ids;
		}

		return array_map(
			static fn( $id ) => (object) array_merge( array( 'ID' => $id ), $GLOBALS['jaam_test']['posts'][ $id ] ),
			$ids
		);
	}
}

if ( ! function_exists( 'update_meta_cache' ) ) {
	function update_meta_cache( string $meta_type, $object_ids ): bool {
		return true;
	}
}

if ( ! function_exists( 'taxonomy_exists' ) ) {
	function taxonomy_exists( $taxonomy ): bool {
		return in_array( (string) $taxonomy, (array) ( $GLOBALS['jaam_test']['taxonomies'] ?? array() ), true );
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ): bool {
		// در محیط تست هیچ صدای وردپرس خطای WP_Error برنمی‌گرداند.
		return false;
	}
}

/* ==========================================================================
   Stub های ووکامرس
   ========================================================================== */

if ( ! class_exists( 'WC_Product' ) ) {
	/**
	 * شبیه‌ساز حداقلی محصول ووکامرس برای تست‌ها.
	 */
	class WC_Product {
		protected int $id = 0;
		protected string $name = '';
		protected string $slug = '';
		protected string $price = '';
		protected string $regular_price = '';
		protected bool $in_stock = true;
		protected bool $featured = false;
		protected array $attributes = array();
		protected array $gallery = array();

		public function __construct( int $id = 0 ) {
			$this->id = $id;
		}

		public function get_id(): int {
			return $this->id;
		}

		public function get_name(): string {
			return $this->name;
		}

		public function set_name( string $name ): void {
			$this->name = $name;
		}

		public function get_slug(): string {
			return $this->slug;
		}

		public function set_slug( string $slug ): void {
			$this->slug = $slug;
		}

		public function get_price(): string {
			return $this->price;
		}

		public function set_price( $price ): void {
			$this->price = (string) $price;
		}

		public function get_regular_price(): string {
			return $this->regular_price !== '' ? $this->regular_price : $this->price;
		}

		public function set_regular_price( $price ): void {
			$this->regular_price = (string) $price;
		}

		public function is_in_stock(): bool {
			return $this->in_stock;
		}

		public function set_in_stock( bool $stock ): void {
			$this->in_stock = $stock;
		}

		public function is_on_sale(): bool {
			return $this->regular_price !== '' && (float) $this->regular_price > (float) $this->price;
		}

		public function is_featured(): bool {
			return $this->featured;
		}

		public function get_attributes(): array {
			return $this->attributes;
		}

		public function set_attributes( array $attributes ): void {
			$this->attributes = $attributes;
		}

		public function get_gallery_image_ids(): array {
			return $this->gallery;
		}

		public function get_date_created() {
			return null;
		}
	}
}

if ( ! class_exists( 'WC_Product_Variable' ) ) {
	class WC_Product_Variable extends WC_Product {
		public function get_variation_prices( $include_taxes = false ): array {
			return array(
				'price' => array(),
				'regular_price' => array(),
			);
		}
	}
}

if ( ! class_exists( 'WC_Product_Attribute' ) ) {
	class WC_Product_Attribute {
		protected string $name = '';
		protected array $options = array();

		public function __construct( string $name = '', array $options = array() ) {
			$this->name    = $name;
			$this->options = $options;
		}

		public function get_name(): string {
			return $this->name;
		}

		public function get_options(): array {
			return $this->options;
		}
	}
}

/**
 * رجیستری ساختگی محصولات: wc_get_product().
 */
$GLOBALS['jaam_test']['wc_products'] = array();

if ( ! function_exists( 'wc_get_product' ) ) {
	function wc_get_product( $the_product = false ) {
		$id = is_numeric( $the_product ) ? (int) $the_product : 0;

		return $GLOBALS['jaam_test']['wc_products'][ $id ] ?? false;
	}
}

if ( ! function_exists( 'wc_attribute_label' ) ) {
	function wc_attribute_label( string $name, $product = null ): string {
		return ucwords( str_replace( array( 'pa_', '-' ), array( '', ' ' ), $name ) );
	}
}

if ( ! function_exists( 'taxonomy_is_product_attribute' ) ) {
	function taxonomy_is_product_attribute( $taxonomy ): bool {
		return is_string( $taxonomy ) && str_starts_with( $taxonomy, 'pa_' );
	}
}

if ( ! function_exists( 'get_term' ) ) {
	/**
	 * stub ترم‌ها: registry با کلید term_id (در تست‌ها پر می‌شود).
	 */
	function get_term( $term, $taxonomy = '' ) {
		$id = (int) $term;
		if ( isset( $GLOBALS['jaam_test']['terms'][ $id ] ) ) {
			return $GLOBALS['jaam_test']['terms'][ $id ];
		}
		foreach ( $GLOBALS['jaam_test']['term_list'][ $taxonomy ] ?? array() as $item ) {
			if ( (int) $item->term_id === $id ) {
				return $item;
			}
		}

		return false;
	}
}

if ( ! function_exists( 'get_woocommerce_currency' ) ) {
	function get_woocommerce_currency(): string {
		return $GLOBALS['jaam_test']['wc_currency'];
	}
}

/* ==========================================================================
   Stub کوئری وردپرس (WP_Query)
   ========================================================================== */

if ( ! class_exists( 'WP_Query' ) ) {
	class WP_Query {
		public array $query_vars = array();
		public array $posts = array();
		public int $found_posts = 0;
		public int $max_num_pages = 0;

		public function __construct( $args = array() ) {
			$this->query_vars   = is_array( $args ) ? $args : array();
			$GLOBALS['jaam_test']['last_query'] = $this->query_vars;

			// خروجی خالی قابل پیکربندی.
			$this->posts        = $GLOBALS['jaam_test']['query_posts'] ?? array();
			$this->found_posts  = (int) ( $GLOBALS['jaam_test']['query_found'] ?? count( $this->posts ) );
			$per                = (int) ( $this->query_vars['posts_per_page'] ?? 10 );
			$this->max_num_pages = $per > 0 ? (int) ceil( $this->found_posts / $per ) : 0;
		}
	}
}

/* ==========================================================================
   Stub های ناوبری و REST (فاز ۴)
   ========================================================================== */

if ( ! function_exists( 'sanitize_html_class' ) ) {
	function sanitize_html_class( $class, $fallback = '' ): string {
		$class = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $class );

		return '' !== $class ? $class : (string) $fallback;
	}
}

if ( ! function_exists( 'get_page_by_path' ) ) {
	function get_page_by_path( $path, $output = 'OBJECT', $post_type = 'page' ) {
		foreach ( $GLOBALS['jaam_test']['pages'] as $page ) {
			if ( (string) $page['post_name'] === (string) $path && ( $page['post_type'] ?? 'page' ) === $post_type ) {
				return 'ARRAY_A' === $output ? $page : (object) $page;
			}
		}

		return null;
	}
}

if ( ! function_exists( 'get_term_by' ) ) {
	function get_term_by( $field, $value, $taxonomy = '' ) {
		foreach ( $GLOBALS['jaam_test']['term_list'][ $taxonomy ] ?? array() as $term ) {
			if ( (string) ( $term->{$field} ?? '' ) === (string) $value ) {
				return $term;
			}
		}

		return false;
	}
}

if ( ! function_exists( 'get_term_link' ) ) {
	function get_term_link( $term, $taxonomy = '' ) {
		$slug = is_object( $term ) ? (string) $term->slug : (string) $term;

		return home_url( '/product-category/' . $slug );
	}
}

if ( ! function_exists( 'get_terms' ) ) {
	function get_terms( $args = array() ) {
		$taxonomy = is_array( $args ) ? (string) ( $args['taxonomy'] ?? '' ) : '';
		$terms    = $GLOBALS['jaam_test']['term_list'][ $taxonomy ] ?? array();

		if ( is_array( $args ) && array_key_exists( 'parent', $args ) && null !== $args['parent'] && '' !== $args['parent'] ) {
			$terms = array_values(
				array_filter( $terms, static fn( $t ) => (int) $t->parent === (int) $args['parent'] )
			);
		}

		return $terms;
	}
}

if ( ! function_exists( 'wc_get_page_id' ) ) {
	function wc_get_page_id( $page ) {
		return (int) ( $GLOBALS['jaam_test']['wc_pages'][ (string) $page ] ?? 0 );
	}
}

if ( ! function_exists( 'get_nav_menu_locations' ) ) {
	function get_nav_menu_locations(): array {
		return $GLOBALS['jaam_test']['menu_locations'];
	}
}

if ( ! function_exists( 'wp_get_nav_menu_object' ) ) {
	function wp_get_nav_menu_object( $menu ) {
		return $GLOBALS['jaam_test']['menus'][ (int) $menu ] ?? false;
	}
}

if ( ! function_exists( 'wp_get_nav_menu_items' ) ) {
	function wp_get_nav_menu_items( $menu, $args = array() ) {
		return $GLOBALS['jaam_test']['menu_items'][ (int) $menu ] ?? false;
	}
}

if ( ! function_exists( 'rest_url' ) ) {
	function rest_url( $path = '' ): string {
		return 'https://example.test/wp-json/' . ltrim( (string) $path, '/' );
	}
}

if ( ! function_exists( 'register_rest_route' ) ) {
	function register_rest_route( $namespace, $route, $args = array() ) {
		$GLOBALS['jaam_test']['rest_routes'][ $namespace . $route ] = $args;

		return true;
	}
}

if ( ! function_exists( 'rest_sanitize_boolean' ) ) {
	function rest_sanitize_boolean( $value ): bool {
		return (bool) $value;
	}
}

if ( ! class_exists( 'WP_REST_Request' ) ) {
	/**
	 * stub حداقلی درخواست REST.
	 */
	class WP_REST_Request {
		private array $params = array();

		public function set_param( string $key, $value ): void {
			$this->params[ $key ] = $value;
		}

		public function get_param( string $key ) {
			return $this->params[ $key ] ?? null;
		}
	}
}

if ( ! function_exists( 'absint' ) ) {
	function absint( $value ): int {
		return abs( (int) $value );
	}
}

/* ==========================================================================
   Stub های فاز ۵ (Storefront، قالب‌ها، رندر کارت)
   ========================================================================== */

if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( $key, $value = false, $url = false ) {
		if ( is_array( $key ) ) {
			$pairs = $key;
			$url   = (string) ( $value ?: '' );
		} else {
			$pairs = array( (string) $key => $value );
			$url   = (string) $url;
		}

		$parts  = explode( '?', $url, 2 );
		$params = array();
		if ( isset( $parts[1] ) ) {
			parse_str( $parts[1], $params );
		}
		foreach ( $pairs as $name => $val ) {
			if ( false === $val || null === $val ) {
				unset( $params[ $name ] );
			} else {
				$params[ $name ] = $val;
			}
		}
		$query = http_build_query( $params );

		return $parts[0] . ( '' !== $query ? '?' . $query : '' );
	}
}

if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( $path = '' ): string {
		return 'https://example.test/wp-admin/' . ltrim( (string) $path, '/' );
	}
}

if ( ! function_exists( 'is_admin' ) ) {
	function is_admin(): bool {
		return false;
	}
}

if ( ! function_exists( 'get_header' ) ) {
	function get_header( $name = null, $args = array() ): void {
		$file = dirname( __DIR__ ) . ( $name ? '/header-' . $name . '.php' : '/header.php' );
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
}

if ( ! function_exists( 'get_footer' ) ) {
	function get_footer( $name = null, $args = array() ): void {
		$file = dirname( __DIR__ ) . ( $name ? '/footer-' . $name . '.php' : '/footer.php' );
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
}

if ( ! function_exists( 'do_action' ) ) {
	function do_action( string $hook, ...$args ): void {
		// در تست‌ها اکشن‌ها فقط ثبت می‌شوند؛ اجرایی در کار نیست.
	}
}

if ( ! function_exists( 'get_template_part' ) ) {
	function get_template_part( $slug, $name = null, $args = array() ) {
		$file = dirname( __DIR__ ) . '/' . $slug . '.php';
		if ( ! is_readable( $file ) ) {
			return;
		}
		$args = is_array( $args ) ? $args : array();
		require $file;
	}
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $string, $remove_breaks = false ): string {
		$string = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $string );
		$string = strip_tags( (string) $string );
		if ( $remove_breaks ) {
			$string = preg_replace( '/[\r\n\t ]+/', ' ', $string ) ?? $string;
		}

		return trim( (string) $string );
	}
}

if ( ! function_exists( 'wp_trim_words' ) ) {
	function wp_trim_words( $text, $num_words = 55, $more = null ): string {
		$words = preg_split( '/\s+/u', trim( (string) $text ), -1, PREG_SPLIT_NO_EMPTY ) ?: array();
		if ( count( $words ) <= $num_words ) {
			return implode( ' ', $words );
		}
		$trimmed = implode( ' ', array_slice( $words, 0, (int) $num_words ) );

		return $trimmed . ( null === $more ? '…' : $more );
	}
}

if ( ! function_exists( 'checked' ) ) {
	function checked( $checked, $current = true, $echo = true ): string {
		$result = (string) $checked === (string) $current ? ' checked' : '';
		if ( $echo ) {
			echo $result; // phpcs:ignore
		}

		return $result;
	}
}

if ( ! function_exists( 'selected' ) ) {
	function selected( $selected, $current = true, $echo = true ): string {
		$result = (string) $selected === (string) $current ? ' selected' : '';
		if ( $echo ) {
			echo $result; // phpcs:ignore
		}

		return $result;
	}
}

if ( ! function_exists( 'get_taxonomy' ) ) {
	function get_taxonomy( $taxonomy ) {
		$taxonomy = (string) $taxonomy;
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return false;
		}

		return (object) array(
			'name'        => $taxonomy,
			'label'       => $taxonomy,
			'labels'      => (object) array( 'singular_name' => $taxonomy, 'name' => $taxonomy ),
			'object_type' => array( 'product' ),
		);
	}
}

if ( ! function_exists( 'get_ancestors' ) ) {
	function get_ancestors( $post_id, $taxonomy = '', $type = 'taxonomy' ): array {
		$ancestors = array();
		$term      = get_term( (int) $post_id, $taxonomy );
		while ( $term && ! is_wp_error( $term ) && ! empty( $term->parent ) ) {
			$ancestors[] = (int) $term->parent;
			$term        = get_term( (int) $term->parent, $taxonomy );
		}

		return $ancestors;
	}
}

if ( ! function_exists( 'wc_get_page_permalink' ) ) {
	function wc_get_page_permalink( $page ): string {
		$id = (int) ( $GLOBALS['jaam_test']['wc_pages'][ (string) $page ] ?? 0 );
		if ( $id ) {
			return get_permalink( $id );
		}

		return home_url( '/' . sanitize_title( (string) $page ) . '/' );
	}
}

if ( ! function_exists( 'get_queried_object' ) ) {
	function get_queried_object() {
		return $GLOBALS['jaam_test']['queried'] ?? null;
	}
}

if ( ! function_exists( 'the_content' ) ) {
	function the_content( $more_link_text = null, $strip_teaser = false ): void {
		echo (string) ( $GLOBALS['jaam_test']['post_content'] ?? '' );
	}
}

// ریست وضعیت در آغاز هر فایل تست.
jaam_test_reset();
