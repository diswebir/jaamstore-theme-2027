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
        $name = $key === 'my_account' ? 'account' : $key;
        return "page-templates/template-$name.php";
    }

    /** Resolve a system page by stored ID or slug. */
    public static function find( string $key ): int {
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
        foreach ( array_filter( array( $key, self::ALIASES[ $key ] ?? null ) ) as $path ) {
            $page = get_page_by_path( $path, OBJECT, array( 'page' ) );
            if ( $page && $page->post_status !== 'trash' ) {
                return $page->ID;
            }
        }
        $template = self::template( $key );
        if ( ! $template ) {
            return 0;
        }
        $matches = get_posts(
            array(
                'post_type'   => 'page',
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
        return isset( self::pages()[ $path ] ) ? $path : ( array_search( $path, self::ALIASES, true ) ?: '' );
    }

    /** Redirect legacy page aliases while preserving query arguments. */
    public static function redirect(): void {
        global $wp;
        if ( ! is_404() || ! in_array( $_SERVER['REQUEST_METHOD'], array( 'GET', 'HEAD' ), true ) ) {
            return;
        }
        $key = self::route( $wp->request );
        if ( $key && ( $url = jaam_page_url( $key ) ) ) {
            $target = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
            if ( untrailingslashit( $target ) !== untrailingslashit( rawurldecode( wp_parse_url( home_url( '/' . $wp->request ), PHP_URL_PATH ) ) ) ) {
                // Aliases must not discard selected products, filters or tracking parameters.
                $args = array_filter( wp_unslash( $_GET ), 'is_scalar' );
                unset( $args['page_id'], $args['p'], $args['pagename'] );
                wp_safe_redirect( add_query_arg( array_map( 'rawurlencode', $args ), $url ) );
                exit;
            }
        }
    }

    /** Register the system page creation action. */
    public static function admin(): void {
        add_action( 'admin_post_jaam_pages', array( self::class, 'create' ) );
    }

    /** Render page provisioning controls and current page URLs. */
    public static function tools(): void {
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
            <p><?php echo esc_html( $title . ' — ' . ( jaam_page_url( $key ) ?: __( 'منتشر نشده', 'jaamstore' ) ) ); ?></p>
        <?php endforeach; ?></div>
        <?php
    }

    /** Authorize a provisioning request and return to the tools tab. */
    public static function create(): void {
        if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'publish_pages' ) ) {
            wp_die( __( 'دسترسی غیرمجاز', 'jaamstore' ) );
        }
        check_admin_referer( 'jaam_pages' );
        self::ensurePages();
        wp_safe_redirect( admin_url( 'admin.php?page=jaamstore#tools' ) );
        exit;
    }

    /** Create missing system pages without replacing existing content. */
    public static function ensurePages(): void {
        if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'publish_pages' ) ) {
            return;
        }
        $ids = (array) get_option( 'jaam_pages', array() );
        foreach ( self::pages() as $key => $title ) {
            $id = self::find( $key ) ?: wp_insert_post(
                array(
                    'post_type'   => 'page',
                    'post_title'  => $title,
                    'post_name'   => $key,
                    'post_status' => 'publish',
                ),
                true
            );
            if ( is_wp_error( $id ) ) {
                wp_die( esc_html( $id->get_error_message() ) );
            }
            if ( ! current_user_can( 'edit_post', $id ) ) {
                continue;
            }
            $ids[ $key ] = $id;
            if ( ( $template = self::template( $key ) ) && ! get_page_template_slug( $id ) ) {
                update_post_meta( $id, '_wp_page_template', $template );
            }
            if ( isset( self::OPTIONS[ $key ] ) && get_post_status( $id ) === 'publish' ) {
                update_option( self::OPTIONS[ $key ], $id );
            }
        }
        update_option( 'jaam_pages', $ids );
    }
}
