<?php
declare(strict_types=1);
namespace JaamStore\Admin;

use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\UI\Icons;
use JaamStore\Catalog\Normalizer;

/** Validate, sanitize and serialize classic editor fields. */
final class Fields {

    /**
     * Sanitize submitted values according to their field schema.
     *
     * @param array<string,mixed> $schema
     * @param array<array-key,mixed> $input
     * @return array<string,mixed>
     */
    public static function clean( array $schema, array $input = array() ): array {
        $result = array();
        // Preserve drag order only for known homepage sections.
        if ( ( reset( $schema )['type'] ?? '' ) === 'section' ) {
            $schema = array_replace( array_intersect_key( $input, $schema ), $schema );
        }
        foreach ( $schema as $key => $field ) {
            $type  = $field['type'] ?? 'text';
            $rules = $field['rules'] ?? array();
            $value = $input[ $key ] ?? ( $field['initial'] ?? '' );
            $text  = is_scalar( $value ) ? (string) $value : '';
            if ( in_array( $type, array( 'count', 'number', 'tel' ), true ) ) {
                $text = Normalizer::latin( $text );
            }
            $list           = is_array( $value ) ? $value : array();
            $result[ $key ] = match ( $type ) {
                'section', 'group' => self::clean( $rules, $list ),
                'rows' => array_map(
                    fn( $row ) => self::clean( $rules, $row ),
                    array_values( array_filter( $list, 'is_array' ) ),
                ),
                'toggle' => in_array( $value, array( true, 1, '1' ), true ),
                'select' => isset( $rules[ $text ] ) ? $text : $field['initial'] ?? '',
                'multi' => array_values(
                    array_intersect( array_keys( $rules ), array_filter( $list, 'is_string' ) ),
                ),
                'image' => $text && StudioPresets::url( $text ) ? $text : '',
                'icon' => Icons::get( $text ) ? $text : '',
                'count' => max( 1, min( 500, (int) $text ) ),
                'number' => $text === '' ? '' : absint( $text ),
                'product', 'post', 'page' => $text && get_post_type( absint( $text ) ) === $type ? absint( $text ) : 0,
                'product_cat', 'category' => $text && term_exists( absint( $text ), $type ) ? absint( $text ) : 0,
                'url' => esc_url_raw( $text, array( 'http', 'https', 'tel', 'mailto' ) ),
                'email' => sanitize_email( $text ),
                'area' => sanitize_textarea_field( $text ),
                'rich' => wp_kses_post( $text ),
                'color' => sanitize_hex_color( $text ) ?: $field['initial'] ?? '',
                'badge' => wp_kses(
                    $text,
                    array(
                        'a'   => array(
                            'href'           => true,
                            'referrerpolicy' => true,
                            'rel'            => true,
                        ),
                        'img' => array(
                            'src'            => true,
                            'alt'            => true,
                            'code'           => true,
                            'referrerpolicy' => true,
                        ),
                    ),
                    array( 'https' ),
                ),
                'map' => self::map( $text ),
                default => sanitize_text_field( $text ),
            };
        }
        return $result;
    }

    /**
     * Reject incomplete or malformed nested editor submissions.
     *
     * @param array<string,mixed> $fields
     */
    public static function valid( array $fields, mixed $data ): bool {
        if ( ! is_array( $data ) || array_diff_key( $fields, $data ) || array_diff_key( $data, $fields ) ) {
            return false;
        }
        foreach ( $fields as $name => $field ) {
            $value = $data[ $name ];
            $type  = $field['type'] ?? 'text';
            if ( is_string( $value ) && in_array( $type, array( 'count', 'number' ), true ) ) {
                $value = Normalizer::latin( $value );
            }
            if ( $type === 'rows' || $type === 'multi' ) {
                if ( ! is_array( $value ) || ! array_is_list( $value ) ) {
                    return false;
                }
                foreach ( $value as $row ) {
                    if ( $type === 'rows' ? ! self::valid( $field['rules'], $row ) : ( ! is_string( $row ) || ! isset( $field['rules'][ $row ] ) ) ) {
                        return false;
                    }
                }
            } elseif ( in_array( $type, array( 'section', 'group' ), true ) ) {
                if ( ! self::valid( $field['rules'], $value ) ) {
                    return false;
                }
            } elseif ( $type === 'toggle' ) {
                if ( ! is_bool( $value ) ) {
                    return false;
                }
            } elseif ( ! is_string( $value ) && ! is_int( $value ) ) {
                return false;
            } elseif ( $type === 'select' && ! isset( $field['rules'][ $value ] ) ) {
                return false;
            } elseif ( $type === 'email' && $value !== '' && ! is_email( (string) $value ) ) {
                return false;
            } elseif ( $type === 'url' && $value !== '' && ! esc_url_raw( (string) $value, array( 'http', 'https', 'tel', 'mailto' ) ) ) {
                return false;
            } elseif ( $type === 'count' && ( ! ctype_digit( (string) $value ) || (int) $value < 1 || (int) $value > 500 ) ) {
                return false;
            } elseif ( $type === 'number' && $value !== '' && ! ctype_digit( (string) $value ) ) {
                return false;
            }
        }
        return true;
    }

    private static function map( string $html ): string {
        $tags = new \WP_HTML_Tag_Processor( $html );
        if ( ! $tags->next_tag( 'iframe' ) ) {
            return '';
        }
        $url = esc_url_raw( (string) $tags->get_attribute( 'src' ), array( 'https' ) );
        if ( ! preg_match( '~^https://(?:www\.|maps\.)?(?:google\.com|neshan\.org|balad\.ir)/~i', $url ) ) {
            return '';
        }
        return '<iframe title="' . esc_attr__( 'نقشه فروشگاه', 'jaamstore' ) . '" loading="lazy" sandbox="allow-scripts allow-popups" src="' .
            esc_url( $url ) .
            '"></iframe>';
        }

    /**
     * Serialize schema and initial values into an editor control.
     *
     * @param array<string,mixed> $schema
     * @param array<string,mixed> $data
     */
    public static function render( string $key, array $schema, array $data ): void {
        $json = static fn( $value ) => esc_attr( wp_json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_HEX_AMP ) );
        printf(
            '<div class="jaam-fields" data-schema="%s"><input type="hidden" disabled name="jaam[%s]" value="%s"></div>',
            $json( $schema ),
            esc_attr( $key ),
            $json( $data ),
        );
    }
}
