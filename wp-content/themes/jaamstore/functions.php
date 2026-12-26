<?php
declare(strict_types=1);
defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( string $class_name ): void {
		if ( ! str_starts_with( $class_name, 'JaamStore\\' ) ) {
			return;
		}
		$file = __DIR__ . '/inc/' . str_replace( '\\', '/', substr( $class_name, 10 ) ) . '.php';
		if ( is_file( $file ) ) {
			require_once $file;
		}
	}
);

function jaam_page_url( string $key ): string {
	$id = JaamStore\Setup\Permalinks::find( $key );
	return $id && get_post_status( $id ) === 'publish' ? (string) get_permalink( $id ) : '';
}

JaamStore\Bootstrap::boot();

/**
 * @return array<string,mixed>
 */
function jaam_settings( string $section ): array {
	static $sections = array();
	$generation      = did_action( 'update_option_jaamstore_options' ) + did_action( 'add_option_jaamstore_options' )
		+ did_action( 'delete_option_jaamstore_options' ) + did_action( 'deleted_post' ) + did_action( 'deleted_term' )
		+ did_action( 'update_option_jaamstore_custom_fonts' ) + did_action( 'add_option_jaamstore_custom_fonts' )
		+ did_action( 'delete_option_jaamstore_custom_fonts' );
	$key             = get_current_blog_id() . ':' . $generation . ':' . $section;
	if ( isset( $sections[ $key ] ) ) {
		return $sections[ $key ];
	}
	$schema           = JaamStore\Admin\ThemeOptions\OptionsSchema::fields();
	$options          = get_option( JaamStore\Admin\ThemeOptions\OptionsSchema::KEY, array() );
	$raw              = is_array( $options[ $section ] ?? null ) ? $options[ $section ] : array();
	$sections[ $key ] = JaamStore\Admin\Fields::clean( $schema[ $section ] ?? array(), $raw, true );
	return $sections[ $key ];
}

/** Keep action labels accessible when an editor clears a text field. */
function jaam_label( string $group, string $key ): string {
	$value = trim( jaam_settings( 'labels' )[ $group ][ $key ] );
	return '' !== $value ? $value : JaamStore\Admin\ThemeOptions\OptionsSchema::fields()['labels'][ $group ]['rules'][ $key ]['initial'];
}

/** Numeric choices are restricted to the options exposed by the classic editor. */
function jaam_dimension( string $key ): int {
	return (int) substr( jaam_settings( 'appearance' )[ $key ], 1 );
}

/** Render optional editor blocks without issuing queries for empty locations. */
function jaam_placement( string $position ): void {
	foreach ( jaam_settings( 'placements' )['items'] as $item ) {
		if ( ! $item['enabled'] || $position !== $item['position'] || ( $item['page'] && ! is_page( $item['page'] ) ) ) {
			continue;
		}
		$visible = match ( $item['scope'] ) {
			'all' => true,
			'home' => is_front_page(),
			'shop' => is_post_type_archive( 'product' ) || is_tax( array( 'product_cat', 'product_tag' ) ),
			'product' => is_singular( 'product' ),
			'blog' => is_singular( 'post' ) || ( is_home() && ! is_front_page() ) || is_category() || is_tag() || ( get_option( 'page_for_posts' ) && is_page( (int) get_option( 'page_for_posts' ) ) ),
			'search' => is_search(),
			'pages' => is_page(),
			'missing' => is_404(),
			default => false,
		};
		if ( $visible ) {
			get_template_part( 'template-parts/ui/placement', null, $item );
		}
	}
}
