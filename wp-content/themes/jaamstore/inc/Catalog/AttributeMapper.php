<?php
declare(strict_types=1);
namespace JaamStore\Catalog;

use JaamStore\Meta;

use JaamStore\Admin\ThemeOptions\OptionsSchema;

/** Map WooCommerce attributes to catalog roles. */
final class AttributeMapper {

	private const ALIASES = array(
		'brand'   => array( 'برند', 'شرکت سازنده', 'brand', 'productbrand' ),
		'ram'     => array( 'رم', 'حافظه رم', 'ram' ),
		'storage' => array( 'حافظه داخلی', 'حافظه', 'ظرفیت', 'storage' ),
		'color'   => array( 'رنگ', 'رنگ بندی', 'color', 'colour' ),
	);

	private static function normalize( string $name ): string {
		$name  = strtr(
			rawurldecode( strtolower( $name ) ),
			array(
				'ي' => 'ی',
				'ك' => 'ک',
			)
		);
		$clean = preg_replace( '/^pa_|[\s‌_-]+/u', '', $name );
		return is_string( $clean ) ? $clean : $name;
	}

	/**
	 * @param array<string,mixed> $settings
	 */
	private static function role( string $name, string $label, array $settings ): ?string {
		foreach ( self::ALIASES as $role => $aliases ) {
			if ( 'auto' !== $settings[ $role ] && $settings[ $role ] === $name ) {
				return $role;
			}
		}
		$names = array( self::normalize( $name ), self::normalize( $label ) );
		foreach ( self::ALIASES as $role => $aliases ) {
			if (
				'auto' === $settings[ $role ] &&
				array_intersect( $names, array_map( array( self::class, 'normalize' ), $aliases ) )
			) {
				return $role;
			}
		}
		return null;
	}

	private static function brand( \WC_Product $product, string $attribute ): string {
		$manual = trim( Meta::text( $product->get_meta( '_jaam_manual_brand' ) ) );
		if ( '' !== $manual ) {
			return $manual;
		}
		if ( taxonomy_exists( 'product_brand' ) ) {
			$brands = get_the_terms( $product->get_id(), 'product_brand' );
			if ( is_array( $brands ) && $brands ) {
				return self::canonical_brand( $brands[0]->name );
			}
		}
		if ( '' !== trim( $attribute ) ) {
			return self::canonical_brand( $attribute );
		}
		return self::canonical_brand( $product->get_name(), true );
	}

	private static function canonical_brand( string $value, bool $title = false ): string {
		$dictionary = array(
			'mobo'     => 'موبو',
			'موبو'     => 'موبو',
			'apple'    => 'اپل',
			'iphone'   => 'اپل',
			'macbook'  => 'اپل',
			'airpod'   => 'اپل',
			'samsung'  => 'سامسونگ',
			'galaxy'   => 'سامسونگ',
			'xiaomi'   => 'شیائومی',
			'redmi'    => 'شیائومی',
			'poco'     => 'پوکو',
			'motorola' => 'موتورولا',
			'honor'    => 'آنر',
			'huawei'   => 'هواوی',
		);
		// Only match entire labels in brand fields: e.g. Apple Tree is a distinct brand.
		$tokens = $title ? explode( ' ', Normalizer::search( $value ) ) : explode( '|', str_replace( array( '،', ',', '/' ), '|', $value ) );
		foreach ( $tokens as $token ) {
			if ( ! $title ) {
				$token = Normalizer::search( $token );
			}
			if ( isset( $dictionary[ $token ] ) ) {
				return $dictionary[ $token ];
			}
		}
		return $title ? '' : trim( $value );
	}

	/**
	 * Collect product attribute values and grouped specifications.
	 *
	 * @return array<string,mixed>
	 */
	public static function read( \WC_Product $product ): array {
		$settings  = jaam_settings( 'shop' );
		$roles     = array_fill_keys( array_keys( self::ALIASES ), '' );
		$colors    = array();
		$color_key = '';
		static $compiled;
		if ( ( $compiled['source'] ?? null ) !== $settings['groups'] ) {
			$groups    = array();
			$mapping   = array();
			$positions = array();
			foreach ( $settings['groups'] as $group ) {
				if ( ! $group['title'] ) {
					continue;
				}
				$groups[ $group['title'] ] = array();
				foreach ( array_values( $group['attributes'] ) as $pos => $key ) {
					$norm_key                 = rawurldecode( strtolower( (string) $key ) );
					$mapping[ $norm_key ]   ??= $group['title'];
					$positions[ $norm_key ] ??= $pos;
				}
			}
			$compiled = array(
				'source'    => $settings['groups'],
				'groups'    => $groups,
				'mapping'   => $mapping,
				'positions' => $positions,
			);
		}
		['groups' => $groups, 'mapping' => $mapping, 'positions' => $positions] = $compiled;
		$ordered = array();
		$seq     = 0;
		foreach ( $product->get_attributes() as $attr ) {
			if (
				! ( $attr instanceof \WC_Product_Attribute ) ||
				( ! $attr->get_visible() && ! $attr->get_variation() )
			) {
				continue;
			}
			$name = Meta::text( $attr->get_name() );
			if ( '' === $name ) {
				continue;
			}
			$label = Meta::text( wc_attribute_label( $name, $product ) );
			$value = Meta::text( $product->get_attribute( $name ) );
			if ( '' === $value ) {
				continue;
			}
			if ( $attr->get_visible() ) {
				$norm_name            = rawurldecode( strtolower( $name ) );
				$target               = $mapping[ $norm_name ] ?? 'سایر مشخصات';
				$ordered[ $target ][] = array(
					'order' => $positions[ $norm_name ] ?? PHP_INT_MAX,
					'seq'   => $seq++,
					'label' => $label,
					'value' => $value,
				);
			}
			$role = self::role( $name, $label, $settings );
			if ( $role ) {
				$roles[ $role ] = $value;
			}
			if ( 'color' === $role ) {
				$color_key = sanitize_title( $name );
				if ( taxonomy_exists( $name ) ) {
					$terms = get_the_terms( $product->get_id(), $name );
					if ( is_array( $terms ) && $terms ) {
						if ( function_exists( 'update_termmeta_cache' ) ) {
							$term_ids = array();
							foreach ( $terms as $term ) {
								if ( $term instanceof \WP_Term ) {
									$term_ids[] = (int) $term->term_id;
								}
							}
							if ( $term_ids ) {
								update_termmeta_cache( $term_ids );
							}
						}
						foreach ( $terms as $term ) {
							if ( ! ( $term instanceof \WP_Term ) ) {
								continue;
							}
							$sample = get_term_meta( $term->term_id, '_jaam_swatch', true );
							$hex    = is_array( $sample ) ? sanitize_hex_color( Meta::text( $sample['color'] ?? '' ) ) : '';
							if ( $hex ) {
								$colors[ $term->name ] = array(
									'title' => $term->name,
									'color' => $hex,
								);
							}
						}
					}
				}
			}
		}
		foreach ( $ordered as $group_title => $entries ) {
			usort(
				$entries,
				static function ( array $a, array $b ): int {
					$cmp = $a['order'] <=> $b['order'];
					return 0 !== $cmp ? $cmp : ( $a['seq'] <=> $b['seq'] );
				}
			);
			foreach ( $entries as $entry ) {
				$groups[ $group_title ][ $entry['label'] ] = $entry['value'];
			}
		}
		foreach ( Meta::rows( $product->get_meta( '_jaam_custom_specs' ), array( 'title', 'value', 'group' ) ) as $spec ) {
			if ( '' === $spec['title'] ) {
				continue;
			}
			$groups[ \JaamStore\Meta::populated( $spec['group'] ) ?? 'سایر مشخصات' ][ $spec['title'] ] = $spec['value'];
			$role = self::role( $spec['title'], $spec['title'], $settings );
			if ( $role && ! $roles[ $role ] ) {
				$roles[ $role ] = $spec['value'];
			}
		}
		$roles['brand'] = self::brand( $product, $roles['brand'] );
		foreach ( array(
			'storage' => 'حافظه(?: داخلی)?|ظرفیت',
			'ram'     => 'رم|ram',
		) as $key => $pattern ) {
			if (
				! $roles[ $key ] &&
				'auto' === $settings[ $key ] &&
				preg_match(
					'/(?:' . $pattern . ')\s*:?\s*(\d+\s*(?:gb|tb|گیگابایت|ترابایت|گیگ)?)/iu',
					Normalizer::latin( $product->get_name() ),
					$match,
				)
			) {
				$roles[ $key ] = trim( $match[1] );
			}
			$allow_bare            = 1 === preg_match( '/^\d{1,4}(?:\s*[,،\/|]\s*\d{1,4})*$/D', trim( Normalizer::latin( $roles[ $key ] ) ) );
			$roles[ $key . '_gb' ] = Normalizer::capacities( $roles[ $key ], $allow_bare );
		}
		static $color_patterns;
		if ( null === $color_patterns ) {
			$color_patterns = array();
			foreach ( OptionsSchema::COLORS as $title => $color ) {
				$stem = preg_replace( '/ای$/u', '', self::normalize( $title ) );
				if ( is_string( $stem ) && '' !== $stem ) {
					$color_patterns[] = array(
						'stem'  => $stem,
						'color' => $color,
						'shade' => 'تیره' === $title,
					);
				}
			}
			usort(
				$color_patterns,
				static function ( array $a, array $b ): int {
					if ( $a['shade'] !== $b['shade'] ) {
						return $a['shade'] ? 1 : -1;
					}
					return strlen( $b['stem'] ) <=> strlen( $a['stem'] );
				}
			);
		}
		$parts = preg_split( '/[,،|]/u', $roles['color'] );
		foreach ( is_array( $parts ) ? $parts : array() as $part ) {
			$trimmed = trim( $part );
			if ( '' === $trimmed ) {
				continue;
			}
			$norm_part = self::normalize( $trimmed );
			foreach ( $color_patterns as $entry ) {
				if ( str_contains( $norm_part, $entry['stem'] ) ) {
					$colors[ $trimmed ] ??= array(
						'title' => $trimmed,
						'color' => $entry['color'],
					);
					break;
				}
			}
		}
		foreach ( Meta::rows( $product->get_meta( '_jaam_colors' ), array( 'title', 'color' ) ) as $item ) {
			if ( preg_match( '/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/iD', $item['color'] ) ) {
				$colors[ $item['title'] ] = $item;
			}
		}
		foreach ( Meta::rows( $product->get_meta( '_jaam_option_samples' ), array( 'attribute', 'title', 'color' ) ) as $item ) {
			if ( $color_key && ( sanitize_title( $item['attribute'] ) === $color_key || 'color' === self::role( $item['attribute'], $item['attribute'], $settings ) ) && $item['title'] && preg_match( '/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/iD', $item['color'] ) ) {
				$colors[ $item['title'] ] = array(
					'title' => $item['title'],
					'color' => $item['color'],
				);
			}
		}
		return $roles + array(
			'groups'    => array_filter( $groups ),
			'colors'    => array_values( $colors ),
			'color_key' => $color_key,
		);
	}
}
