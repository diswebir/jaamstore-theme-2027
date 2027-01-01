<?php
declare(strict_types=1);
namespace JaamStore\Setup;

/** Resolve and provision system pages without replacing content. */
final class Permalinks {
	/**
	 * @return array<string,string>
	 */
	private static function pages(): array {
		return array(
			'shop'        => __( 'فروشگاه', 'jaamstore' ),
			'categories'  => __( 'همه دسته‌بندی‌ها', 'jaamstore' ),
			'daily-price' => __( 'لیست قیمت موبایل', 'jaamstore' ),
			'compare'     => __( 'مقایسه پیشرفته محصولات', 'jaamstore' ),
			'wishlist'    => __( 'علاقه‌مندی‌ها', 'jaamstore' ),
			'cart'        => __( 'سبد خرید جم استور', 'jaamstore' ),
			'checkout'    => __( 'ثبت سفارش جم استور', 'jaamstore' ),
			'tracing'     => __( 'پیگیری سفارش', 'jaamstore' ),
			'my_account'  => __( 'حساب کاربری', 'jaamstore' ),
			'blog'        => __( 'مجله جم', 'jaamstore' ),
			'faq'         => __( 'سوالات متداول', 'jaamstore' ),
			'terms'       => __( 'قوانین و مقررات', 'jaamstore' ),
			'licenses'    => __( 'مجوزهای فروشگاه', 'jaamstore' ),
			'contact'     => __( 'ارتباط با ما', 'jaamstore' ),
		);
	}
	private const ALIASES = array(
		'categories' => 'product-category',
		'blog'       => 'وبلاگ',
		'compare'    => 'مقایسه',
		'wishlist'   => 'لیست-علاقه-مندی',
		'faq'        => 'سوالات-متداول',
		'terms'      => 'قوانین-و-مقررات',
		'licenses'   => 'مجوز-ها',
		'contact'    => 'ارتباط-با-ما',
		'my_account' => 'my-account',
	);
	private const OPTIONS = array(
		'blog'       => 'page_for_posts',
		'shop'       => 'woocommerce_shop_page_id',
		'cart'       => 'woocommerce_cart_page_id',
		'checkout'   => 'woocommerce_checkout_page_id',
		'my_account' => 'woocommerce_myaccount_page_id',
		'terms'      => 'woocommerce_terms_page_id',
	);

	private static function template( string $key ): string {
		if ( in_array( $key, array( 'shop', 'blog' ), true ) ) {
			return '';
		}
		$name = 'my_account' === $key ? 'account' : $key;
		return "page-templates/template-$name.php";
	}

	/** Resolve a system page by stored ID or slug. */
	public static function find( string $key ): int {
		$conflict = '';
		return self::resolve( $key, $conflict );
	}

	private static function resolve( string $key, string &$conflict ): int {
		if ( ! isset( self::pages()[ $key ] ) ) {
			return 0;
		}
		$ids    = (array) get_option( 'jaam_pages', array() );
		$native = isset( self::OPTIONS[ $key ] ) ? get_option( self::OPTIONS[ $key ] ) : 0;
		foreach ( array( $native, $ids[ $key ] ?? 0 ) as $id ) {
			if ( is_numeric( $id ) && $id > 0 && get_post_type( $id ) === 'page' && ! in_array( get_post_status( $id ), array( 'trash', 'auto-draft' ), true ) ) {
				return (int) $id;
			}
		}
		$template = self::template( $key );
		foreach ( array_filter( array( $key, self::ALIASES[ $key ] ?? null ) ) as $path ) {
			$page = get_page_by_path( $path, OBJECT, array( 'page' ) );
			if ( $page && 'trash' !== $page->post_status ) {
				$assigned = get_page_template_slug( $page );
				if ( ( $template && $assigned === $template ) || ( ! $assigned && '' === trim( $page->post_content ) ) ) {
					return $page->ID;
				}
				$conflict = $path;
			}
		}
		if ( ! $template ) {
			return 0;
		}
		$matches = get_posts(
			array(
				'post_type'   => 'page',
				'post_status' => array( 'publish', 'draft', 'private', 'pending', 'future' ),
				'fields'      => 'ids',
				'numberposts' => 1,
				'meta_key'    => '_wp_page_template',
				'meta_value'  => $template,
			)
		);
		return $matches[0] ?? 0;
	}

	/** Map an incoming path to a known system page key. */
	public static function route( string $path ): string {
		$path = trim( rawurldecode( $path ), '/' );
		return isset( self::pages()[ $path ] ) ? $path : ( \JaamStore\Meta::populated( array_search( $path, self::ALIASES, true ) ) ?? '' );
	}

	/** Resolve Persian paths on sites still using plain links, without changing permalink settings. */
	public static function plain_alias( \WP $wp ): void {
		if ( get_option( 'permalink_structure' ) || ! in_array( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ), array( 'get', 'head' ), true ) ) {
			return;
		}
		$uri  = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) );
		$path = rawurldecode( (string) wp_parse_url( $uri, PHP_URL_PATH ) );
		$base = trailingslashit( rawurldecode( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ) );
		if ( ! str_starts_with( $path, $base ) ) {
			return;
		}
		$slug = trim( substr( $path, strlen( $base ) ), '/' );
		$key  = in_array( $slug, array( 'تماس-با-ما', 'contact-us' ), true ) ? 'contact' : array_search( $slug, self::ALIASES, true );
		if ( ! is_string( $key ) || ! array_key_exists( $key, self::ALIASES ) ) {
			return;
		}
		$id = self::find( (string) $key );
		if ( $id && 'publish' === get_post_status( $id ) ) {
			unset( $wp->query_vars['error'], $wp->query_vars['pagename'] );
			$wp->query_vars['page_id'] = $id;
		}
	}

	/** Redirect legacy page aliases while preserving query arguments. */
	public static function redirect(): void {
		global $wp;
		if ( ! is_404() || ! in_array( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ), array( 'get', 'head' ), true ) ) {
			return;
		}
		$request_slug = trim( rawurldecode( $wp->request ), '/' );
		$key          = in_array( $request_slug, array( 'تماس-با-ما', 'contact-us' ), true ) ? 'contact' : self::route( $wp->request );
		$url          = $key ? jaam_page_url( $key ) : '';
		if ( $url ) {
			$target = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
			if ( untrailingslashit( $target ) !== untrailingslashit( rawurldecode( wp_parse_url( home_url( '/' . $wp->request ), PHP_URL_PATH ) ) ) ) {
				// Aliases must not discard selected products, filters or tracking parameters.
				$args = \JaamStore\PublicQuery::values();
				unset( $args['page_id'], $args['p'], $args['pagename'] );
				wp_safe_redirect( add_query_arg( array_map( 'rawurlencode', $args ), $url ) );
				exit;
			}
		}
	}

	/** Register the system page creation action. */
	public static function admin(): void {
		add_action( 'admin_notices', array( self::class, 'notices' ) );
		add_action( 'admin_post_jaam_pages', array( self::class, 'create' ) );
	}

	/** Render page provisioning controls and current page URLs. */
	public static function tools(): void {
		$page_ids = array_values( (array) get_option( 'jaam_pages', array() ) );
		foreach ( self::OPTIONS as $option ) {
			$page_ids[] = get_option( $option, 0 );
		}
		$page_ids = array_values( array_unique( array_filter( array_map( 'intval', $page_ids ) ) ) );
		if ( $page_ids ) {
			_prime_post_caches( $page_ids, false, true );
		}
		?>
		<div><h3><?php esc_html_e( 'برگه‌های سیستمی', 'jaamstore' ); ?></h3>
		<p><?php esc_html_e( 'برگه‌های جدید خالی و منتشرشده خواهند بود. محتوای قبلی تغییر نمی‌کند.', 'jaamstore' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="jaam_pages">
		<?php
		wp_nonce_field( 'jaam_pages' );
		submit_button( __( 'ساخت/تکمیل برگه‌های سیستمی قالب', 'jaamstore' ) );
		?>
		</form>
		<?php foreach ( self::pages() as $key => $title ) : ?>
			<p><?php echo esc_html( $title . ' — ' . ( \JaamStore\Meta::populated( jaam_page_url( $key ) ) ?? __( 'منتشر نشده', 'jaamstore' ) ) ); ?></p>
		<?php endforeach; ?></div>
		<?php
	}

	/** Authorize a provisioning request and return to the tools tab. */
	public static function create(): void {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'publish_pages' ) ) {
			wp_die( esc_html__( 'دسترسی غیرمجاز', 'jaamstore' ) );
		}
		check_admin_referer( 'jaam_pages' );
		self::ensure_pages();
		wp_safe_redirect( admin_url( 'admin.php?page=jaamstore#tools' ) );
		exit;
	}

	/** Create missing system pages without replacing existing content. */
	public static function ensure_pages(): void {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'publish_pages' ) ) {
			return;
		}
		self::provision( false );
	}

	/** WordPress can finish switching on a logged-out request. */
	public static function activate(): void {
		self::provision( true );
	}

	/** Show provisioning failures once, only to administrators. */
	public static function notices(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$errors = get_transient( 'jaam_page_errors' );
		if ( is_array( $errors ) ) {
			delete_transient( 'jaam_page_errors' );
			foreach ( $errors as $message ) {
				echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
			}
		}
	}

	private static function provision( bool $activation ): void {
		$errors = array();
		$ids    = (array) get_option( 'jaam_pages', array() );
		foreach ( self::pages() as $key => $title ) {
			$conflict = '';
			$existing = self::resolve( $key, $conflict );
			if ( ! $existing && $conflict ) {
				$errors[] = $title . ': ' . __( 'این نامک متعلق به برگه دیگری است', 'jaamstore' ) . ' (' . $conflict . ')';
				continue;
			}
			$id = \JaamStore\Meta::populated( $existing ) ?? wp_insert_post(
				array(
					'post_type'   => 'page',
					'post_title'  => $title,
					'post_name'   => in_array( $key, array( 'compare', 'blog', 'faq', 'contact' ), true ) ? self::ALIASES[ $key ] : $key,
					'post_status' => 'publish',
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				$message = $title . ': ' . sanitize_text_field( $id->get_error_message() );
				error_log( 'JaamStore: ' . $message );
				$errors[] = $message;
				continue;
			}
			if ( ! $activation && ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			$ids[ $key ] = $id;
			$template    = self::template( $key );
			if ( $template && ! get_page_template_slug( $id ) && ( ! $activation || ! $existing || '' === get_post_field( 'post_content', $id ) ) ) {
				update_post_meta( $id, '_wp_page_template', $template );
			}
			if ( isset( self::OPTIONS[ $key ] ) && get_post_status( $id ) === 'publish' ) {
				$current = get_option( self::OPTIONS[ $key ] );
				if ( ! is_numeric( $current ) || (int) $current <= 0 || 'page' !== get_post_type( (int) $current ) || 'publish' !== get_post_status( (int) $current ) ) {
					update_option( self::OPTIONS[ $key ], $id );
				}
			}
		}
		update_option( 'jaam_pages', $ids );
		if ( $errors ) {
			set_transient( 'jaam_page_errors', $errors, DAY_IN_SECONDS );
		}
	}
}
