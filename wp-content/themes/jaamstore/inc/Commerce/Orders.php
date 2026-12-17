<?php
declare(strict_types=1);
namespace JaamStore\Commerce;
use JaamStore\Catalog\{Normalizer, ProductAdapter};

/** Create and track customer orders through WooCommerce CRUD. */
final class Orders {

    public const META = '_jaam_tracking';
    /** Register the hooks and filters for this service. */
    public static function register(): void {
        add_action( 'jaam_order_unlock', array( self::class, 'unlock' ), 10, 2 );
        add_action(
            'init',
            static function () {
                register_post_status(
                    'wc-jaam-call',
                    array(
                        'label'                     => __( 'در انتظار تماس و تأیید', 'jaamstore' ),
                        'public'                    => true,
                        'show_in_admin_all_list'    => true,
                        'show_in_admin_status_list' => true,
                        'label_count'               => _n_noop( 'در انتظار تماس (%s)', 'در انتظار تماس (%s)', 'jaamstore' ),
                    )
                );
            }
        );
        add_filter(
            'wc_order_statuses',
            static fn( $statuses ) => $statuses + array( 'wc-jaam-call' => __( 'در انتظار تماس و تأیید', 'jaamstore' ) ),
        );
        add_action(
            'rest_api_init',
            static function () {
                register_rest_route(
                    'jaamstore/v1',
                    '/orders',
                    array(
                        'methods'             => 'GET,POST',
                        'callback'            => array( self::class, 'handle' ),
                        'permission_callback' => array( Sessions::class, 'permit' ),
                    )
                );
            }
        );
        add_action(
            'woocommerce_payment_complete',
            static function ( $id ) {
                $order = wc_get_order( $id );
                if ( $order ) {
                    self::code( $order );
                }
            }
        );
        add_action(
            'woocommerce_thankyou',
            static function ( $id ) {
                $order = wc_get_order( $id );
                if (
                $order &&
                is_string( $_GET['key'] ?? null ) &&
                $order->is_paid() &&
                $order->key_is_valid( wc_clean( wp_unslash( $_GET['key'] ) ) )
                ) {
                    echo '<p class="code-box">' . esc_html__( 'کد پیگیری:', 'jaamstore' ) . ' ', esc_html( self::code( $order ) ), '</p>';
                }
            }
        );
    }
    /** Issue an order tracking code or reuse the existing one. */
    public static function code( \WC_Order $order ): string {
        $code = $order->get_meta( self::META );
        if ( ! $code ) {
            $code = 'JM' . $order->get_id() . strtoupper( bin2hex( random_bytes( 6 ) ) );
            $order->update_meta_data( self::META, $code );
            $order->save_meta_data();
        }
        return (string) $code;
    }
    private static function phone( string $value ): string {
        return preg_replace(
            '/^(?:\+98|0098)/',
            '0',
            preg_replace( '/[\s()-]/', '', Normalizer::latin( $value ) ),
        );
    }
    /**
     * Build the customer-facing order status payload.
     *
     * @return array<string,mixed>
     */
    public static function summary( \WC_Order $order ): array {
        $date = $order->get_date_created();
        return array(
            'code'   => $order->get_meta( self::META ) ?: (string) $order->get_id(),
            'status' => wc_get_order_status_name( $order->get_status() ),
            'date'   => $date ? $date->getTimestamp() : 0,
            'total'  => (int) round( (float) $order->get_total() / ( $order->get_currency() === 'IRR' ? 10 : 1 ) ),
        );
    }
    // A delayed Cron event must never release a later request's lease.
    /** Release a matching order lease without deleting its successor. */
    public static function unlock( string $key, string $owner = '' ): void {
        global $wpdb;
        if ( ! preg_match( '/^jaam_submit_[a-f0-9]{32}$/D', $key ) ) {
            return;
        }
        if ( $owner === '' ) {
            // Events scheduled before the upgrade carry only the timestamp option.
            $owner = (string) get_option( $key, '' );
            if ( ! ctype_digit( $owner ) || (int) $owner > time() - MINUTE_IN_SECONDS ) {
                return;
            }
        }
        $wpdb->delete(
            $wpdb->options,
            array(
                'option_name'  => $key,
                'option_value' => $owner,
            )
        );
        wp_cache_delete( $key, 'options' );
    }

    private static function claim( string $key, string $owner ): bool {
        global $wpdb;
        // Recover on the next request even if the site's Cron runner was disabled.
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name=%s AND SUBSTR(option_value,1,10) <= %s",
                $key,
                (string) ( time() - MINUTE_IN_SECONDS ),
            )
        );
        $inserted = $wpdb->query(
            $wpdb->prepare(
                "INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')",
                $key,
                $owner,
            )
        );
        wp_cache_delete( $key, 'options' );
        return $inserted === 1;
    }

    /** Validate and process an order submission or tracking request. */
    public static function handle( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
        $post     = $request->get_method() === 'POST';
        $limit    = 'jaam_rate_' . md5( ( $_SERVER['REMOTE_ADDR'] ?? '' ) . ( $post ? 'write' : 'read' ) );
        $attempts = (int) get_transient( $limit );
        if ( $attempts >= ( $post ? 10 : 30 ) ) {
            return Sessions::error( __( 'کمی بعد دوباره تلاش کنید', 'jaamstore' ), 429 );
        }
        set_transient( $limit, $attempts + 1, MINUTE_IN_SECONDS );
        $input  = $post ? $request->get_json_params() : $request->get_query_params();
        $mobile = self::phone(
            \JaamStore\Meta::text( $input['mobile'] ?? $request->get_header( 'X-Jaam-Mobile' ) ),
        );
        if ( ! preg_match( '/^09[0-9]{9}$/D', $mobile ) ) {
            return Sessions::error( __( 'شماره موبایل معتبر نیست', 'jaamstore' ) );
        }
        if ( ! $post ) {
            $code  = strtoupper( trim( Normalizer::latin( \JaamStore\Meta::text( $input['code'] ?? '' ) ) ) );
            $id    = preg_match( '/^JM(\d{1,18})[A-F0-9]{12}$/D', $code, $m )
                ? (int) $m[1]
                : ( ctype_digit( $code )
                    ? (int) $code
                    : 0 );
            $order = $id ? wc_get_order( $id ) : false;
            if (
                ! ( $order instanceof \WC_Order ) ||
                ( $code !== (string) $id && ! hash_equals( (string) $order->get_meta( self::META ), $code ) ) ||
                ! hash_equals( self::phone( $order->get_billing_phone() ), $mobile )
            ) {
                return Sessions::error( __( 'سفارش یافت نشد', 'jaamstore' ), 404 );
            }
            return new \WP_REST_Response(
                self::summary( $order ),
                200,
                array(
                    'Cache-Control' => 'private, no-store',
                )
            );
        }
        if ( jaam_settings( 'orders' )['mode'] !== 'inquiry' ) {
            return Sessions::error( __( 'از درگاه فروشگاه استفاده کنید', 'jaamstore' ), 409 );
        }
        $name    = sanitize_text_field( \JaamStore\Meta::text( $input['name'] ?? '' ) );
        $address = sanitize_textarea_field( \JaamStore\Meta::text( $input['address'] ?? '' ) );
        if (
            ! preg_match( '/^\p{L}[\p{L}\p{M}\x{200c} -]{2,99}$/u', $name ) ||
            ! preg_match( '/^.{10,500}$/us', $address )
        ) {
            return Sessions::error( __( 'نام و نشانی کامل را وارد کنید', 'jaamstore' ) );
        }
        if ( ! Sessions::cart() ) {
            wc_load_cart();
        }
        $cart = WC()->cart;
        if ( $cart->is_empty() ) {
            return Sessions::error( __( 'سبد خرید خالی است', 'jaamstore' ) );
        }
        $items = array();
        $stock = array();
        foreach ( $cart->get_cart() as $line ) {
            $p   = Sessions::product( (int) ( $line['variation_id'] ?: $line['product_id'] ) );
            $qty = (int) $line['quantity'];
            if ( ! $p || $qty < 1 || $qty > 20 || ! ProductAdapter::offer( $p )['canOrder'] ) {
                return Sessions::error( __( 'کالا قابل سفارش نیست', 'jaamstore' ) );
            }
            $key           = $p->get_stock_managed_by_id();
            $stock[ $key ] = ( $stock[ $key ] ?? 0 ) + $qty;
            if ( ! $p->has_enough_stock( $stock[ $key ] ) ) {
                return Sessions::error( __( 'موجودی کافی نیست', 'jaamstore' ) );
            }
            $items[] = array( $p, $qty, $line['variation'] );
        }
        $lock  = 'jaam_submit_' . md5( Sessions::key() . $cart->get_cart_hash() );
        $owner = time() . ':' . wp_generate_uuid4();
        if ( ! self::claim( $lock, $owner ) ) {
            return Sessions::error( __( 'درخواست تکراری است', 'jaamstore' ), 409 );
        }
        $order = null;
        try {
            wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'jaam_order_unlock', array( $lock, $owner ) );
            $order = wc_create_order(
                array(
                    'customer_id' => get_current_user_id(),
                    'created_via' => 'jaam-request',
                )
            );
            if ( is_wp_error( $order ) ) {
                throw new \RuntimeException();
            }
            foreach ( $items as [$p, $qty, $variation] ) {
                if ( ! $order->add_product( $p, $qty, array( 'variation' => $variation ) ) ) {
                    throw new \RuntimeException();
                }
            }
            $order->set_billing_first_name( $name );
            $order->set_billing_address_1( $address );
            $order->set_billing_phone( $mobile );
            $order->set_shipping_address_1( $address );
            $order->set_shipping_first_name( $name );
            $order->calculate_totals();
            self::code( $order );
            $order->set_status( 'jaam-call' );
            $order->save();
            $cart->empty_cart();
            return new \WP_REST_Response(
                self::summary( $order ),
                201,
                array(
                    'Cache-Control' => 'private, no-store',
                )
            );
        } catch ( \Throwable $e ) {
            if ( $order instanceof \WC_Order ) {
                if ( $order->has_status( 'jaam-call' ) && $order->get_meta( self::META ) ) {
                    // Do not turn a committed order into a failed one on cart cleanup errors.
                    $stored = wc_get_order( $order->get_id() );
                    if ( $stored instanceof \WC_Order && $stored->has_status( 'jaam-call' ) ) {
                        return new \WP_REST_Response( self::summary( $stored ), 201, array( 'Cache-Control' => 'private, no-store' ) );
                    }
                }
                $order->update_status( 'failed' );
            }
            self::unlock( $lock, $owner );
            return Sessions::error( __( 'سفارش ثبت نشد', 'jaamstore' ), 500 );
        }
    }
}
