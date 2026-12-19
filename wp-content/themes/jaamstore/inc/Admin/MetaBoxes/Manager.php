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
			'page'=>ServicePagesMetaBox::fields() + array( 'frame' => array( __( 'هدر و فوتر این برگه', 'jaamstore' ), \JaamStore\Admin\ThemeOptions\FrameSchema::overrides() ) ),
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
					if ( 'licenses' === $key && ! current_user_can( 'manage_options' ) ) {
						continue;
					}
					add_meta_box(
						'jaam-' . $key,
						$title,
						static function ( $post ) use ( $key, $fields ) {
							self::render( 'post', $post->ID, $key, $fields );
						},
						$type,
						'post' === $type ? 'side' : 'normal',
						'high'
					);
				}
			}
		);
		add_action(
			'save_post',
			static function ( $id, $post ) {
				if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
				|| wp_is_post_autosave( $id ) || wp_is_post_revision( $id ) || ! current_user_can( 'edit_post', $id ) ) {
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
					if ( current_user_can( 'manage_product_terms' ) && current_user_can( 'edit_term', $id ) ) {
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
			if ( 'page' === $type && 'frame' !== $key && sanitize_text_field( wp_unslash( $_POST['page_template'] ?? '' ) ) !== "page-templates/template-$key.php" ) {
				continue;
			}
			if ( 'licenses' === $key && ! current_user_can( 'manage_options' ) ) {
				continue;
			}
			$nonce = sanitize_text_field( wp_unslash( $_POST[ 'jaam_nonce_' . $key ] ?? '' ) );
			if ( ! $nonce || ! wp_verify_nonce( $nonce, 'jaam_' . $key ) ) {
				continue;
			}
			$target = 'post' === $kind
				? filter_var( wp_unslash( $_POST['post_ID'] ?? $id ), FILTER_VALIDATE_INT )
				: filter_var( wp_unslash( $_POST['tag_ID'] ?? $id ), FILTER_VALIDATE_INT );
			if ( $id !== $target ) {
				continue;
			}
			$raw   = filter_var( wp_unslash( $_POST['jaam'][ $key ] ?? '' ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^\s*\{.*\}\s*$/suD' ) ) );
			$input = json_decode( (string) $raw, true );
			if ( ! Fields::valid( $fields, $input ) ) {
				continue;
			}
			foreach ( Fields::clean( $fields, $input ) as $name => $value ) {
				update_metadata( $kind, $id, '_jaam_' . $name, wp_slash( is_bool( $value ) ? (int) $value : $value ) );
			}
		}
	}
}
