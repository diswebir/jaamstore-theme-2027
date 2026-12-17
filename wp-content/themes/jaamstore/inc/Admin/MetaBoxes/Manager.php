<?php
declare(strict_types=1);
namespace JaamStore\Admin\MetaBoxes;
use JaamStore\Admin\Fields;

/** Render and persist classic post and taxonomy editors. */
final class Manager {
    /**
     * @return array<string,array{string,array<string,mixed>}>
     */
    private static function boxes( string $type ): array {
        return match ( $type ) {
            'product'=>array( 'product' => array( __( 'تنظیمات نمایشی و مشخصات جم استور', 'jaamstore' ), ProductMetaBox::fields() ) ),
            'post'=>array( 'article' => array( __( 'تنظیمات مقاله جم استور', 'jaamstore' ), ArticleMetaBox::fields() ) ),
            'page'=>ServicePagesMetaBox::fields(),
            'product_cat'=>array( 'category' => array( __( 'تنظیمات دسته جم استور', 'jaamstore' ), CategoryTermMeta::fields() ) ),
            default=>array(),
        };
    }

    /** Register the hooks and filters for this service. */
    public static function register(): void {
        add_action(
            'add_meta_boxes',
            static function ( $type ) {
                foreach ( self::boxes( $type ) as $key => [$title, $fields] ) {
                    if ( $key === 'licenses' && ! current_user_can( 'manage_options' ) ) {
                        continue;
                    }
                    add_meta_box(
                        'jaam-' . $key,
                        $title,
                        static function ( $post ) use ( $key, $fields ) {
                            self::render( 'post', $post->ID, $key, $fields );
                        },
                        $type,
                        $type === 'post' ? 'side' : 'normal',
                        'high'
                    );
                }
            }
        );
        add_action(
            'save_post',
            static function ( $id, $post ) {
                if ( ( isset( $_POST['post_ID'] ) && absint( $_POST['post_ID'] ) !== $id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
                || ! isset( $_POST['jaam'] ) || wp_is_post_autosave( $id ) || wp_is_post_revision( $id ) || ! current_user_can( 'edit_post', $id ) ) {
                    return;
                }
                self::save( 'post', $id, $post->post_type );
            },
            10,
            2
        );
        add_action(
            'product_cat_add_form_fields',
            static function () {
                echo '<div class="form-field"><h3>' . esc_html__( 'تنظیمات دسته جم استور', 'jaamstore' ) . '</h3>';
                self::render( 'term', 0, 'category', CategoryTermMeta::fields() );
                echo '</div>';
            }
        );
        add_action(
            'product_cat_edit_form_fields',
            static function ( $term ) {
                echo '<tr><th>' . esc_html__( 'تنظیمات دسته جم استور', 'jaamstore' ) . '</th><td>';
                self::render( 'term', $term->term_id, 'category', CategoryTermMeta::fields() );
                echo '</td></tr>';
            }
        );
        foreach ( array( 'created_product_cat', 'edited_product_cat' ) as $hook ) {
            add_action(
                $hook,
                static function ( $id ) {
                    if ( ( ! isset( $_POST['tag_ID'] ) || absint( $_POST['tag_ID'] ) === $id ) && current_user_can( 'manage_product_terms' ) && current_user_can( 'edit_term', $id ) ) {
                        self::save( 'term', $id, 'product_cat' );
                    }
                }
            );
        }
    }

    /**
     * @param array<string,mixed> $fields
     */
    private static function render( string $kind, int $id, string $key, array $fields ): void {
        wp_nonce_field( 'jaam_' . $key, 'jaam_nonce_' . $key, false );
        $data = array();
        foreach ( $fields as $name => $field ) {
            if ( $id && metadata_exists( $kind, $id, '_jaam_' . $name ) ) {
                $data[ $name ] = get_metadata( $kind, $id, '_jaam_' . $name, true );
            }
        }
        Fields::render( $key, $fields, Fields::clean( $fields, $data ) );
    }

    private static function save( string $kind, int $id, string $type ): void {
        foreach ( self::boxes( $type ) as $key => [, $fields] ) {
            if ( $type === 'page' && ( $_POST['page_template'] ?? '' ) !== "page-templates/template-$key.php" ) {
                continue;
            }
            if ( $key === 'licenses' && ! current_user_can( 'manage_options' ) ) {
                continue;
            }
            $raw = $_POST['jaam'][ $key ] ?? null;
            if ( ! is_string( $raw ) || ! is_string( $_POST[ 'jaam_nonce_' . $key ] ?? null ) || ! wp_verify_nonce( $_POST[ 'jaam_nonce_' . $key ], 'jaam_' . $key ) ) {
                continue;
            }
            $input = json_decode( wp_unslash( $raw ), true );
            if ( ! Fields::valid( $fields, $input ) ) {
                continue;
            }
            foreach ( Fields::clean( $fields, $input ) as $name => $value ) {
                update_metadata( $kind, $id, '_jaam_' . $name, wp_slash( is_bool( $value ) ? (int) $value : $value ) );
            }
        }
    }
}
