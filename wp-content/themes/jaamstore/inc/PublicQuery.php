<?php
declare(strict_types=1);
namespace JaamStore;

/** Read-only URL parameters for public listings and navigation. */
final class PublicQuery {
	/**
	 * Return scalar values without WordPress request slashes.
	 *
	 * @return array<string,string>
	 */
	public static function values(): array {
		$values = filter_input_array( INPUT_GET, FILTER_UNSAFE_RAW );
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			parse_str( (string) filter_var( wp_unslash( $_SERVER['QUERY_STRING'] ?? '' ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^[^\x00]*$/D' ) ) ), $values );
		}
		return is_array( $values ) ? array_filter( $values, 'is_string' ) : array();
	}

	/** Sanitize a single plain-text parameter. */
	public static function text( string $key ): string {
		return sanitize_text_field( self::values()[ $key ] ?? '' );
	}
}
