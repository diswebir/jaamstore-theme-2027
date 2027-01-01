<?php
declare(strict_types=1);
namespace JaamStore\Catalog;

use JaamStore\Admin\Fields;
use JaamStore\Admin\ThemeOptions\{StudioPresets, Swatches};

/** Resolve native Woo option values, never translated captions, for cart submissions. */
final class VariationOptions {
	/** @return array<string,mixed> */
	public static function config( \WC_Product $product ): array {
		if ( ! $product->is_type( 'variable' ) ) {
			return array();
		}
		$config = jaam_settings( 'variants' );
		$rules  = $config['rules'];
		unset( $config['rules'] );
		$custom = $product->get_meta( '_jaam_option_samples' );
		foreach ( $product->get_attributes() as $attr ) {
			if ( ! $attr instanceof \WC_Product_Attribute || ! $attr->get_variation() ) {
				continue;
			}
			$name      = (string) $attr->get_name();
			$label     = (string) wc_attribute_label( $name, $product );
			$norm_name = Normalizer::lower( rawurldecode( $name ) );
			$attr_keys = array( Normalizer::lower( rawurldecode( $label ) ), $norm_name );
			$kind      = $config['default'];
			foreach ( $rules as $rule ) {
				$rule_attr  = Normalizer::lower( rawurldecode( (string) $rule['attribute'] ) );
				$rule_title = Normalizer::lower( rawurldecode( (string) $rule['title'] ) );
				if ( $norm_name === $rule_attr || ( 'local' === $rule['attribute'] && ! $attr->is_taxonomy() && $norm_name === $rule_title ) ) {
					$kind = $rule['kind'];
					break;
				}
			}
			$options = array();
			$values  = $attr->is_taxonomy() ? get_the_terms( $product->get_id(), $name ) : $attr->get_options();
			foreach ( is_array( $values ) ? $values : array() as $value ) {
				$term       = $value instanceof \WP_Term;
				$slug       = $term ? $value->slug : (string) $value;
				$title      = $term ? $value->name : $slug;
				$value_keys = array( Normalizer::lower( rawurldecode( $title ) ), Normalizer::lower( rawurldecode( $slug ) ) );
				$raw        = $term ? get_term_meta( $value->term_id, '_jaam_swatch', true ) : array();
				$raw        = is_array( $raw ) ? $raw : array();
				foreach ( is_array( $custom ) ? $custom : array() as $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}
					$row_attr  = is_scalar( $row['attribute'] ?? null ) ? Normalizer::lower( rawurldecode( (string) $row['attribute'] ) ) : '';
					$row_title = is_scalar( $row['title'] ?? null ) ? Normalizer::lower( rawurldecode( (string) $row['title'] ) ) : '';
					if ( '' !== $row_attr && '' !== $row_title && in_array( $row_attr, $attr_keys, true ) && in_array( $row_title, $value_keys, true ) ) {
						$raw = array_filter(
							$row,
							static fn( $v ): bool => is_scalar( $v ) && '' !== trim( (string) $v )
						) + $raw;
						break;
					}
				}
				if ( $raw ) {
					$item             = Fields::clean( Swatches::decoration(), $raw );
					$item['image']    = StudioPresets::url( $item['image'] );
					$options[ $slug ] = $item;
				}
			}
			$config['attributes'][ 'attribute_' . sanitize_title( $name ) ] = compact( 'kind', 'options', 'label' );
		}
		return $config;
	}
}
