<?php
declare(strict_types=1);
namespace JaamStore\Admin\ThemeOptions;

use JaamStore\Admin\Fields;

/** Process versioned settings updates and editor lookups. */
final class AjaxHandlers {

    public const MAX_BYTES = 1048576;
    private const LOCK     = 'jaam_options_write_lock';

    /** Fingerprint the saved settings for optimistic concurrency checks. */
    public static function revision(): string {
        return hash( 'sha256', serialize( get_option( OptionsSchema::KEY, array() ) ) );
    }

    /** Register the hooks and filters for this service. */
    public static function register(): void {
        add_action( 'wp_ajax_jaam_admin', array( self::class, 'handle' ) );
    }

    /** Authorize and dispatch dashboard AJAX operations. */
    public static function handle(): void {
        check_ajax_referer( 'jaam_admin', 'nonce' );
        $op = sanitize_key( $_POST['op'] ?? '' );
        if ( $op === 'lookup' ) {
            if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'edit_products' ) && ! current_user_can( 'manage_woocommerce' )
                && ! ( ( $_POST['kind'] ?? '' ) === 'image' && current_user_can( 'upload_files' ) ) ) {
                wp_send_json_error( __( 'دسترسی غیرمجاز', 'jaamstore' ), 403 );
            }
            self::lookup();
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'دسترسی غیرمجاز', 'jaamstore' ), 403 );
        }
        if ( $op === 'index' ) {
            self::index();
        }
        $schema = OptionsSchema::fields();
        $saved  = (array) get_option( OptionsSchema::KEY, array() );
        if ( $op === 'export' ) {
            $export = array();
            foreach ( $schema as $key => $fields ) {
                $export[ $key ] = jaam_settings( $key );
            }
            wp_send_json_success(
                array(
                    'version'  => 1,
                    'settings' => $export,
                )
            );
        }
        $key  = sanitize_key( $_POST['tab'] ?? '' );
        $raw  = $_POST['json'] ?? '';
        $json = is_string( $raw ) ? wp_unslash( $raw ) : '';
        if ( strlen( $json ) > self::MAX_BYTES ) {
            wp_send_json_error( __( 'حداکثر حجم یک مگابایت است.', 'jaamstore' ), 413 );
        }
        $data = json_decode( $json, true, 32 );
        if ( $op === 'import' && ( $data['version'] ?? null ) === 1 && is_array( $data['settings'] ?? null ) ) {
            $changes = $data['settings'];
            if ( array_diff_key( $schema, $changes ) ) {
                wp_send_json_error( __( 'پشتیبان ناقص است.', 'jaamstore' ) );
            }
        } elseif ( isset( $schema[ $key ] ) && in_array( $op, array( 'save', 'reset' ), true ) ) {
            $changes = array( $key => $data );
        } else {
            wp_send_json_error( __( 'درخواست یا فایل نامعتبر است.', 'jaamstore' ) );
        }
        foreach ( $changes as $tab => $values ) {
            if ( ! isset( $schema[ $tab ] ) || ( $op !== 'reset' && ! Fields::valid( $schema[ $tab ], $values ) ) ) {
                wp_send_json_error( __( 'ساختار داده‌ها معتبر نیست.', 'jaamstore' ) );
            }
            $saved[ $tab ] = Fields::clean( $schema[ $tab ], $op === 'reset' ? array() : $values );
        }
        // Exports include defaults even for tabs that have never been saved.
        $complete = $saved;
        foreach ( $schema as $section => $fields ) {
            $complete[ $section ] ??= Fields::clean( $fields );
        }
        if (
            strlen(
                wp_json_encode(
                    array(
                        'version'  => 1,
                        'settings' => $complete,
                    ),
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS,
                ),
            ) > self::MAX_BYTES
        ) {
            wp_send_json_error( __( 'حجم تنظیمات بیش از حد مجاز است.', 'jaamstore' ), 413 );
        }
        // Serialize the compare + update sequence, including overlapping AJAX requests.
        global $wpdb;
        $owner = time() . ':' . wp_generate_uuid4();
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value < %s",
                self::LOCK,
                (string) ( time() - 60 ),
            ),
        );
        $locked = $wpdb->query(
            $wpdb->prepare(
                "INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')",
                self::LOCK,
                $owner,
            ),
        );
        if ( $locked !== 1 ) {
            wp_send_json_error( __( 'ذخیره دیگری در جریان است.', 'jaamstore' ), 409 );
        }
        try {
            wp_cache_delete( OptionsSchema::KEY, 'options' );
            wp_cache_delete( 'notoptions', 'options' );
            wp_cache_delete( 'alloptions', 'options' );
            $stale = ( $_POST['revision'] ?? '' ) !== self::revision();
            $ok    =
                ! $stale &&
                ( update_option( OptionsSchema::KEY, $saved, false ) ||
                    get_option( OptionsSchema::KEY ) === $saved );
        } finally {
            $wpdb->delete(
                $wpdb->options,
                array(
                    'option_name'  => self::LOCK,
                    'option_value' => $owner,
                )
            );
        }
        if ( $stale ) {
            wp_send_json_error( __( 'تنظیمات تغییر کرده است. صفحه را تازه کنید.', 'jaamstore' ), 409 );
        }
        if ( ! $ok ) {
            wp_send_json_error( __( 'ذخیره انجام نشد.', 'jaamstore' ), 500 );
        }
        wp_send_json_success(
            array(
                'settings' => $saved,
                'revision' => self::revision(),
            )
        );
    }

    private static function lookup(): void {
        $kind  = sanitize_key( $_POST['kind'] ?? '' );
        $id    = absint( $_POST['id'] ?? 0 );
        $q     = sanitize_text_field( wp_unslash( $_POST['q'] ?? '' ) );
        $items = array();
        if ( $kind === 'image' ) {
            $url = StudioPresets::url( (string) $id );
            if (
                $url &&
                in_array( get_post_status( $id ), array( 'inherit', 'publish' ), true ) &&
                current_user_can( 'read_post', $id )
            ) {
                $items[ $id ] = $url;
            }
        } elseif ( in_array( $kind, array( 'category', 'product_cat' ), true ) ) {
            $terms = get_terms(
                array(
                    'taxonomy'   => $kind,
                    'hide_empty' => false,
                    'number'     => 20,
                    'search'     => $q,
                    'include'    => $id ? array( $id ) : array(),
                )
            );
            if ( ! is_wp_error( $terms ) ) {
                foreach ( $terms as $term ) {
                    $items[ $term->term_id ] = $term->name;
                }
            }
        } elseif ( in_array( $kind, array( 'product', 'post', 'page' ), true ) ) {
            foreach (
                get_posts(
                    array(
                        'post_type'   => $kind,
                        'post_status' => 'publish',
                        'numberposts' => 20,
                        's'           => $q,
                        'p'           => $id,
                    )
                )
                as $post
            ) {
                $items[ $post->ID ] = $post->post_title;
            }
        }
        wp_send_json_success( $items );
    }

    private static function index(): void {
        $page = max( 1, absint( $_POST['page'] ?? 1 ) );
        if ( $page === 1 ) {
            \JaamStore\Catalog\IndexStore::invalidate();
            if ( taxonomy_exists( 'product_cat' ) ) {
                clean_taxonomy_cache( 'product_cat' );
                delete_transient( 'wc_term_counts' );
            }
        }
        wp_send_json_success( \JaamStore\Catalog\ProductIndex::batch( $page ) );
    }
}
