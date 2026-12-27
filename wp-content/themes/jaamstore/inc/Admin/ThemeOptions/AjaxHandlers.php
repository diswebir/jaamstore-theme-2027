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
		if ( 'lookup' === $op ) {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'edit_products' ) && ! current_user_can( 'manage_woocommerce' )
				&& ! ( 'image' === sanitize_key( $_POST['kind'] ?? '' ) && current_user_can( 'upload_files' ) ) ) {
				wp_send_json_error( __( 'دسترسی غیرمجاز', 'jaamstore' ), 403 );
			}
			$id = filter_var( wp_unslash( $_POST['id'] ?? 0 ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) );
			if ( false === $id ) {
				wp_send_json_success( array() );
			}
			self::lookup( sanitize_key( $_POST['kind'] ?? '' ), $id, sanitize_text_field( wp_unslash( $_POST['q'] ?? '' ) ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'دسترسی غیرمجاز', 'jaamstore' ), 403 );
		}
		if ( 'index' === $op ) {
			self::index( max( 1, absint( $_POST['page'] ?? 1 ) ) );
		}
		if ( in_array( $op, array( 'font_upload', 'font_rename', 'font_update', 'font_face_delete', 'font_delete' ), true ) ) {
			self::fonts( $op );
		}
		$schema = OptionsSchema::fields();
		$saved  = (array) get_option( OptionsSchema::KEY, array() );
		if ( 'export' === $op ) {
			$export = array();
			foreach ( $schema as $key => $fields ) {
				$export[ $key ] = jaam_settings( $key );
			}
			wp_send_json_success(
				array(
					'version'  => 6,
					'settings' => $export,
				)
			);
		}
		// A stale request-local option cache must not overwrite another tab.
		$base_revision = hash( 'sha256', serialize( $saved ) );
		$key           = sanitize_key( $_POST['tab'] ?? '' );
		$json          = (string) filter_var( wp_unslash( $_POST['json'] ?? '' ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^[^\x00]*$/uD' ) ) );
		if ( strlen( $json ) > self::MAX_BYTES ) {
			wp_send_json_error( __( 'حداکثر حجم یک مگابایت است.', 'jaamstore' ), 413 );
		}
		$data = json_decode( $json, true, 32 );
		if ( 'import' === $op && in_array( $data['version'] ?? null, array( 1, 2, 3, 4, 5, 6 ), true ) && is_array( $data['settings'] ?? null ) ) {
			$changes = $data['settings'];
			if ( 1 === $data['version'] ) {
				foreach ( array( 'appearance', 'labels', 'placements' ) as $section ) {
					$changes[ $section ] = jaam_settings( $section );
				}
			}
			if ( $data['version'] < 3 ) {
				foreach ( array( 'masthead', 'footbuilder' ) as $section ) {
					$changes[ $section ] = jaam_settings( $section );
				}
			}
			if ( 3 === $data['version'] ) {
				foreach ( array( 'masthead', 'footbuilder' ) as $section ) {
					if ( is_array( $changes[ $section ] ?? null ) ) {
						$changes[ $section ] += array_intersect_key( jaam_settings( $section ), FrameSchema::variants() );
					}
				}
			}
			if ( $data['version'] < 5 ) {
				$changes['typography'] = jaam_settings( 'typography' );
			}
			if ( $data['version'] < 6 ) {
				$changes['variants'] = jaam_settings( 'variants' );
			}
			if ( is_array( $changes['variants'] ?? null ) && ! array_key_exists( 'layout', $changes['variants'] ) ) {
				$changes['variants']['layout'] = jaam_settings( 'variants' )['layout'];
			}
			// New frame fields are optional when reading backups from older releases.
			$frame_fields = array_flip( array( 'html', 'announce_text', 'announce_url' ) );
			foreach ( array( 'masthead', 'footbuilder' ) as $section ) {
				if ( ! is_array( $changes[ $section ] ?? null ) ) {
					continue;
				}
				$defaults             = Fields::clean( $schema[ $section ] );
				$changes[ $section ] += array_intersect_key( $defaults, $frame_fields );
				foreach ( array_keys( FrameSchema::variants() ) as $variant ) {
					$variant_defaults = $defaults[ $variant ] ?? array();
					if ( is_array( $changes[ $section ][ $variant ] ?? null ) && is_array( $variant_defaults ) ) {
						$changes[ $section ][ $variant ] += array_intersect_key( $variant_defaults, $frame_fields );
					}
				}
			}
			if ( is_array( $changes['appearance'] ?? null ) && ! array_key_exists( 'cards', $changes['appearance'] ) ) {
				$changes['appearance']['cards'] = jaam_settings( 'appearance' )['cards'];
			}
			if ( is_array( $changes['brand'] ?? null ) ) {
				$brand_defaults   = jaam_settings( 'brand' );
				$changes['brand'] = $changes['brand'] + array_intersect_key(
					$brand_defaults,
					array_flip( array( 'footer_trust' ) )
				);
				if ( is_array( $changes['brand']['footer_trust'] ?? null ) && is_array( $brand_defaults['footer_trust'] ?? null ) ) {
					$changes['brand']['footer_trust'] = $changes['brand']['footer_trust'] + $brand_defaults['footer_trust'];
				}
			}
			if ( is_array( $changes['contact'] ?? null ) ) {
				$contact_defaults   = jaam_settings( 'contact' );
				$changes['contact'] = $changes['contact'] + array_intersect_key(
					$contact_defaults,
					array_flip( array( 'phone_alt', 'hours', 'bale', 'footer_support' ) )
				);
				if ( is_array( $changes['contact']['footer_support'] ?? null ) && is_array( $contact_defaults['footer_support'] ?? null ) ) {
					$changes['contact']['footer_support'] = $changes['contact']['footer_support'] + $contact_defaults['footer_support'];
				}
			}
			if ( is_array( $changes['header']['mega'] ?? null ) ) {
				foreach ( $changes['header']['mega'] as $idx => $mega_row ) {
					if ( is_array( $mega_row ) ) {
						$changes['header']['mega'][ $idx ] = $mega_row + array(
							'in_bar'    => true,
							'heading'   => '',
							'promo_cta' => '',
						);
					}
				}
			}
			if ( array_diff_key( $schema, $changes ) ) {
				wp_send_json_error( __( 'پشتیبان ناقص است.', 'jaamstore' ) );
			}
		} elseif ( 'import_menu' === $op ) {
			$changes = array( 'header' => \JaamStore\Navigation\DefaultMegaMenu::build_for_site() );
		} elseif ( 'bulk' === $op && is_array( $data ) && $data ) {
			$changes = $data;
		} elseif ( isset( $schema[ $key ] ) && in_array( $op, array( 'save', 'reset' ), true ) ) {
			$changes = array( $key => $data );
		} else {
			wp_send_json_error( __( 'درخواست یا فایل نامعتبر است.', 'jaamstore' ) );
		}
		foreach ( $changes as $tab => $values ) {
			if ( ! isset( $schema[ $tab ] ) || ( 'reset' !== $op && ! Fields::valid( $schema[ $tab ], $values ) ) ) {
				wp_send_json_error( __( 'ساختار داده‌ها معتبر نیست.', 'jaamstore' ) );
			}
			$saved[ $tab ] = Fields::clean( $schema[ $tab ], 'reset' === $op ? array() : $values, current_user_can( 'unfiltered_html' ) );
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
						'version'  => 6,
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
		if ( 1 !== $locked ) {
			wp_send_json_error( __( 'ذخیره دیگری در جریان است.', 'jaamstore' ), 409 );
		}
		try {
			wp_cache_delete( OptionsSchema::KEY, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			$submitted = sanitize_text_field( wp_unslash( $_POST['revision'] ?? '' ) );
			$stale     = ! hash_equals( $base_revision, $submitted ) || ! hash_equals( self::revision(), $submitted );
			$ok        = false;
			if ( ! $stale ) {
				update_option( OptionsSchema::KEY, $saved, false );
				// Respond only for the exact snapshot verified while holding the lease.
				$ok = get_option( OptionsSchema::KEY ) === $saved;
				if ( $ok && 'import_menu' === $op ) {
					\JaamStore\Navigation\DefaultMegaMenu::import_wp_menus();
					\JaamStore\Navigation\MegaMenuResolver::invalidate();
				}
			}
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
				'revision' => hash( 'sha256', serialize( $saved ) ),
			)
		);
	}

	private static function lookup( string $kind, int $id, string $q ): void {
		$items = array();
		if ( 'image' === $kind ) {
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

	private static function index( int $page ): void {
		if ( 1 === $page ) {
			\JaamStore\Catalog\IndexStore::invalidate();
			if ( taxonomy_exists( 'product_cat' ) ) {
				clean_taxonomy_cache( 'product_cat' );
				delete_transient( 'wc_term_counts' );
			}
		}
		wp_send_json_success( \JaamStore\Catalog\ProductIndex::batch( $page ) );
	}

	private static function fonts( string $op ): void {
		check_ajax_referer( 'jaam_admin', 'nonce' );
		$family = sanitize_key( wp_unslash( $_POST['family'] ?? '' ) );
		$face   = sanitize_key( wp_unslash( $_POST['face'] ?? '' ) );
		$name   = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		$weight = sanitize_key( wp_unslash( $_POST['weight'] ?? 'auto' ) );
		$style  = sanitize_key( wp_unslash( $_POST['style'] ?? 'auto' ) );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$file   = isset( $_FILES['font'] ) && is_array( $_FILES['font'] ) ? $_FILES['font'] : null;
		$result = match ( $op ) {
			'font_upload' => null !== $file ? CustomFonts::upload( $file, $name, $family, $weight, $style ) : array(
				'ok'     => false,
				'status' => 400,
				'error'  => __( 'هیچ فایل فونتی ارسال نشده است.', 'jaamstore' ),
			),
			'font_rename' => CustomFonts::rename_family( $family, $name ),
			'font_update' => CustomFonts::update_face( $family, $face, $weight, $style ),
			'font_face_delete' => CustomFonts::delete_face( $family, $face ),
			'font_delete' => CustomFonts::delete_family( $family ),
			default => array(
				'ok'     => false,
				'status' => 400,
				'error'  => __( 'درخواست نامعتبر است.', 'jaamstore' ),
			),
		};
		if ( ! $result['ok'] ) {
			wp_send_json_error( $result['error'] ?? __( 'عملیات فونت ناموفق بود.', 'jaamstore' ), (int) ( $result['status'] ?? 400 ) );
		}
		$removed = 'font_delete' === $op || ( 'font_face_delete' === $op && ! empty( $result['removed_family'] ) );
		if ( $removed ) {
			self::clear_deleted_font( $family );
		}
		wp_send_json_success(
			array(
				'fonts'          => $result['fonts'] ?? CustomFonts::admin_payload(),
				'css'            => CustomFonts::css(),
				'stacks'         => Typography::stacks(),
				'choices'        => Typography::choices(),
				'family_id'      => $result['family_id'] ?? $family,
				'face_id'        => $result['face_id'] ?? $face,
				'removed_family' => $removed,
				'revision'       => self::revision(),
				'typography'     => $removed ? jaam_settings( 'typography' ) : null,
			)
		);
	}

	/** Reset any saved typography selection that referenced a deleted custom font. */
	private static function clear_deleted_font( string $family_id ): void {
		global $wpdb;
		$owner = time() . ':' . wp_generate_uuid4();
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value < %s",
				self::LOCK,
				(string) ( time() - 60 ),
			)
		);
		$locked = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')",
				self::LOCK,
				$owner,
			)
		);
		if ( 1 !== $locked ) {
			return;
		}
		try {
			wp_cache_delete( OptionsSchema::KEY, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			$saved = (array) get_option( OptionsSchema::KEY, array() );
			if ( ! is_array( $saved['typography'] ?? null ) ) {
				return;
			}
			$changed = false;
			foreach ( $saved['typography'] as $slot => $settings ) {
				if ( is_array( $settings ) && ( $settings['family'] ?? '' ) === $family_id ) {
					$saved['typography'][ $slot ]['family'] = 'auto';
					$changed                                = true;
				}
			}
			if ( $changed ) {
				update_option( OptionsSchema::KEY, $saved, false );
			}
		} finally {
			$wpdb->delete(
				$wpdb->options,
				array(
					'option_name'  => self::LOCK,
					'option_value' => $owner,
				)
			);
		}
	}
}
