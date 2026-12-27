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
	public static function clean( array $schema, array $input = array(), bool $trust_embed = false ): array {
		$result = array();
		// Preserve drag order for homepage sections; insert newly introduced sections at their default neighbor.
		if ( ( reset( $schema )['type'] ?? '' ) === 'section' ) {
			$existing = array_intersect_key( $input, $schema );
			if ( count( $existing ) === count( $schema ) ) {
				$schema = array_replace( $existing, $schema );
			} elseif ( count( $existing ) > 1 ) {
				$ordered  = array();
				$prev_map = array();
				$prev_key = '';
				foreach ( array_keys( $schema ) as $skey ) {
					$prev_map[ $skey ] = $prev_key;
					$prev_key          = $skey;
				}
				foreach ( array_keys( $existing ) as $skey ) {
					$ordered[ $skey ] = $schema[ $skey ];
				}
				foreach ( array_keys( $schema ) as $skey ) {
					if ( isset( $ordered[ $skey ] ) ) {
						continue;
					}
					$after  = $prev_map[ $skey ] ?? '';
					$next   = array();
					$placed = false;
					if ( '' === $after ) {
						$next[ $skey ] = $schema[ $skey ];
						$placed        = true;
					}
					foreach ( $ordered as $ok => $ov ) {
						$next[ $ok ] = $ov;
						if ( $ok === $after ) {
							$next[ $skey ] = $schema[ $skey ];
							$placed        = true;
						}
					}
					if ( ! $placed ) {
						$next[ $skey ] = $schema[ $skey ];
					}
					$ordered = $next;
				}
				$schema = $ordered;
			}
		}
		// Migrate legacy header/footer lane boards into the row-based layout on read.
		foreach ( $schema as $field_key => $field_definition ) {
			$definition_rules = is_array( $field_definition['rules'] ?? null ) ? $field_definition['rules'] : array();
			if ( 'layout' === ( $field_definition['type'] ?? '' ) && ! isset( $input[ $field_key ] ) && ( isset( $input['desktop'] ) || isset( $input['mobile'] ) ) ) {
				$builder_variant      = $field_definition['variant'] ?? '';
				$is_header            = 'header' === $builder_variant;
				$input[ $field_key ] = ThemeOptions\FrameSchema::migrate_section( $input, $definition_rules, $is_header );
			}
		}
		foreach ( $schema as $key => $field ) {
			$type  = $field['type'] ?? 'text';
			$rules = $field['rules'] ?? array();
			$value = $input[ $key ] ?? ( $field['initial'] ?? '' );
			$text  = is_scalar( $value ) ? (string) $value : '';
			if ( in_array( $type, array( 'count', 'number', 'tel', 'product', 'post', 'page', 'product_cat', 'category' ), true ) ) {
				$text = Normalizer::latin( $text );
			}
			$list            = is_array( $value ) ? $value : array();
			$builder_variant = $field['variant'] ?? '';
			$is_header       = 'header' === $builder_variant;
			$result[ $key ]   = match ( $type ) {
				'layout' => ThemeOptions\FrameSchema::valid( $value, $rules ) ? $value : ThemeOptions\FrameSchema::migrate_value( $value, $rules, $is_header ),
				'section', 'group' => self::clean( $rules, $list, $trust_embed ),
				'rows' => array_map(
					fn( $row ) => self::clean( $rules, $row, $trust_embed ),
					array_values( array_filter( $list, 'is_array' ) ),
				),
				'toggle' => in_array( $value, array( true, 1, '1' ), true ),
				'select' => isset( $rules[ $text ] ) ? $text : $field['initial'] ?? '',
				'multi' => array_values(
					array_unique(
						array_intersect(
							array_filter( $list, 'is_string' ),
							array_keys( $rules ),
						),
					),
				),
				'image' => $text && StudioPresets::url( $text ) ? $text : '',
				'icon' => Icons::get( $text ) ? $text : '',
				'count' => max( 1, min( 500, (int) $text ) ),
				'number' => '' === $text ? '' : absint( $text ),
				'product', 'post', 'page' => ctype_digit( $text ) && (int) $text > 0 && get_post_type( absint( $text ) ) === $type ? absint( $text ) : 0,
				'product_cat', 'category' => ctype_digit( $text ) && (int) $text > 0 && term_exists( absint( $text ), $type ) ? absint( $text ) : 0,
				'url' => esc_url_raw( $text, array( 'http', 'https', 'tel', 'mailto' ) ),
				'email' => sanitize_email( $text ),
				'area' => sanitize_textarea_field( $text ),
				'rich' => wp_kses_post( $text ),
				'color' => \JaamStore\Meta::populated( sanitize_hex_color( $text ) ) ?? $field['initial'] ?? '',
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
				'embed' => $trust_embed ? trim( $text ) : self::embed_kses( $text ),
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
			if ( is_string( $value ) && in_array( $type, array( 'count', 'number', 'product', 'post', 'page', 'product_cat', 'category' ), true ) ) {
				$value = Normalizer::latin( $value );
			}
			// Reject overflow before PHP silently clamps the submitted value to PHP_INT_MAX.
			if ( in_array( $type, array( 'number', 'product', 'post', 'page', 'product_cat', 'category' ), true ) && is_string( $value ) ) {
				$digits = ltrim( $value, '0' );
				if ( '' !== $digits && (string) (int) $digits !== $digits ) {
					return false;
				}
			}
			if ( 'layout' === $type ) {
				if ( ! ThemeOptions\FrameSchema::valid( $value, $field['rules'] ) ) {
					return false;
				}
			} elseif ( 'rows' === $type || 'multi' === $type ) {
				if ( ! is_array( $value ) || ! array_is_list( $value ) ) {
					return false;
				}
				foreach ( $value as $row ) {
					if ( 'rows' === $type ? ! self::valid( $field['rules'], $row ) : ( ! is_string( $row ) || ! isset( $field['rules'][ $row ] ) ) ) {
						return false;
					}
				}
			} elseif ( in_array( $type, array( 'section', 'group' ), true ) ) {
				if ( ! self::valid( $field['rules'], $value ) ) {
					return false;
				}
			} elseif ( 'toggle' === $type ) {
				if ( ! is_bool( $value ) ) {
					return false;
				}
			} elseif ( ! is_string( $value ) && ! is_int( $value ) ) {
				return false;
			} elseif ( in_array( $type, array( 'product', 'post', 'page', 'product_cat', 'category' ), true ) && '' !== $value && ! ctype_digit( (string) $value ) ) {
				return false;
			} elseif ( 'select' === $type && ! isset( $field['rules'][ $value ] ) ) {
				return false;
			} elseif ( 'email' === $type && '' !== $value && ! is_email( (string) $value ) ) {
				return false;
			} elseif ( 'url' === $type && '' !== $value && ! esc_url_raw( (string) $value, array( 'http', 'https', 'tel', 'mailto' ) ) ) {
				return false;
			} elseif ( 'count' === $type && ( ! ctype_digit( (string) $value ) || (int) $value < 1 || (int) $value > 500 ) ) {
				return false;
			} elseif ( 'number' === $type && '' !== $value && ! ctype_digit( (string) $value ) ) {
				return false;
			}
		}
		return true;
	}

	private static function embed_kses( string $html ): string {
		return wp_kses(
			$html,
			array(
				'a'    => array(
					'href'           => true,
					'target'         => true,
					'rel'            => true,
					'referrerpolicy' => true,
					'title'          => true,
					'class'          => true,
					'style'          => true,
				),
				'img'  => array(
					'src'            => true,
					'alt'            => true,
					'title'          => true,
					'code'           => true,
					'width'          => true,
					'height'         => true,
					'class'          => true,
					'style'          => true,
					'referrerpolicy' => true,
					'loading'        => true,
					'decoding'       => true,
				),
				'div'  => array(
					'class' => true,
					'style' => true,
				),
				'span' => array(
					'class' => true,
					'style' => true,
				),
			),
			array( 'https' ),
		);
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
		$json = static fn( $value ) => wp_json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_HEX_AMP );
		printf(
			'<div class="jaam-fields" data-schema="%s"><input type="hidden" disabled name="jaam[%s]" value="%s"></div>',
			esc_attr( $json( $schema ) ),
			esc_attr( $key ),
			esc_attr( $json( $data ) ),
		);
	}
}
