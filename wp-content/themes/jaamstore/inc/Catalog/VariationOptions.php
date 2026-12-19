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
			$name  = $attr->get_name();
			$label = wc_attribute_label( $name, $product );
			$kind  = $config['default'];
			foreach ( $rules as $rule ) {
				if ( $name === $rule['attribute'] || ( 'local' === $rule['attribute'] && ! $attr->is_taxonomy() && $name === $rule['title'] ) ) {
					$kind = $rule['kind'];
					break;
				}
			}
			$options = array();
			$values  = $attr->is_taxonomy() ? get_the_terms( $product->get_id(), $name ) : $attr->get_options();
			foreach ( is_array( $values ) ? $values : array() as $value ) {
				$term  = $value instanceof \WP_Term;
				$slug  = $term ? $value->slug : (string) $value;
				$title = $term ? $value->name : $slug;
				$raw   = $term ? get_term_meta( $value->term_id, '_jaam_swatch', true ) : array();
				$raw   = is_array( $raw ) ? $raw : array();
				foreach ( is_array( $custom ) ? $custom : array() as $row ) {
					if ( is_array( $row ) && in_array( $row['attribute'] ?? '', array( $label, $name, rawurldecode( $name ) ), true ) && in_array( $row['title'] ?? '', array( $title, $slug, rawurldecode( $slug ) ), true ) ) {
						$raw = array_filter( $row, 'is_scalar' ) + $raw;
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
