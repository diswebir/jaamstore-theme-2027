<?php
declare(strict_types=1);
namespace JaamStore\Admin\MetaBoxes;

use JaamStore\Admin\Fields;
use JaamStore\Admin\ThemeOptions\OptionsSchema;
use JaamStore\Meta;

/** Manage WooCommerce attribute groups and bulk-add them on products. */
final class AttributeGroups {
	public const PAGE_SLUG      = 'jaam-attribute-groups';
	private const LOCK          = 'jaam_options_write_lock';
	private const NONCE         = 'jaam_attr_groups';
	private static string $hook = '';

	/** Normalize an attribute taxonomy slug for reliable Persian/encoded matching. */
	public static function normalize_slug( string $slug ): string {
		return rawurldecode( strtolower( trim( $slug ) ) );
	}

	/** Fingerprint saved theme options for optimistic concurrency checks. */
	private static function revision(): string {
		return hash( 'sha256', serialize( get_option( OptionsSchema::KEY, array() ) ) );
	}

	/** Return all registered WooCommerce global product attributes. */
	/** @return array<string,array{id:int,slug:string,label:string,norm:string}> */
	public static function all_attributes(): array {
		$items = array();
		if ( ! function_exists( 'wc_get_attribute_taxonomies' ) ) {
			return $items;
		}
		foreach ( wc_get_attribute_taxonomies() as $attr ) {
			$slug = wc_attribute_taxonomy_name( (string) $attr->attribute_name );
			if ( '' === $slug ) {
				continue;
			}
			$items[ $slug ] = array(
				'id'    => (int) $attr->attribute_id,
				'slug'  => $slug,
				'label' => Meta::populated( (string) $attr->attribute_label ) ?? (string) $attr->attribute_name,
				'norm'  => self::normalize_slug( $slug ),
			);
		}
		return $items;
	}

	/**
	 * Read saved attribute groups normalized with canonical taxonomy slugs.
	 *
	 * @return list<array{title:string,attributes:list<string>}>
	 */
	public static function get_groups(): array {
		$options  = get_option( OptionsSchema::KEY, array() );
		$shop_raw = is_array( $options['shop'] ?? null ) ? $options['shop'] : array();
		$has_raw  = array_key_exists( 'groups', $shop_raw ) && is_array( $shop_raw['groups'] );
		$raw      = $has_raw ? $shop_raw['groups'] : jaam_settings( 'shop' )['groups'];
		$all      = self::all_attributes();
		$by_norm  = array();
		foreach ( $all as $slug => $meta ) {
			$by_norm[ $meta['norm'] ] = $slug;
		}
		$assigned = array();
		$groups   = array();
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$title = trim( sanitize_text_field( (string) ( $row['title'] ?? '' ) ) );
			if ( '' === $title ) {
				continue;
			}
			$attrs = array();
			if ( is_array( $row['attributes'] ?? null ) ) {
				foreach ( $row['attributes'] as $candidate ) {
					if ( ! is_string( $candidate ) ) {
						continue;
					}
					$norm = self::normalize_slug( $candidate );
					if ( ! isset( $by_norm[ $norm ] ) || isset( $assigned[ $norm ] ) ) {
						continue;
					}
					$assigned[ $norm ] = true;
					$attrs[]           = $by_norm[ $norm ];
				}
			}
			$groups[] = array(
				'title'      => $title,
				'attributes' => $attrs,
			);
		}
		return $groups;
	}

	/** Find the zero-based group index owning an attribute slug, or -1. */
	private static function find_group_index( string $slug ): int {
		$norm = self::normalize_slug( $slug );
		foreach ( self::get_groups() as $idx => $group ) {
			foreach ( $group['attributes'] as $member ) {
				if ( self::normalize_slug( $member ) === $norm ) {
					return $idx;
				}
			}
		}
		return -1;
	}

	/** Register WordPress and WooCommerce admin hooks. */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_notices', array( self::class, 'attributes_nav_banner' ) );
		add_action( 'woocommerce_after_add_attribute_fields', array( self::class, 'render_add_field' ) );
		add_action( 'woocommerce_after_edit_attribute_fields', array( self::class, 'render_edit_field' ) );
		add_action( 'woocommerce_attribute_added', array( self::class, 'handle_attribute_saved' ), 10, 2 );
		add_action( 'woocommerce_attribute_updated', array( self::class, 'handle_attribute_saved' ), 10, 3 );
		add_action( 'woocommerce_attribute_deleted', array( self::class, 'handle_attribute_deleted' ), 10, 2 );
		add_action( 'woocommerce_product_options_attributes', array( self::class, 'render_product_toolbar' ) );
		add_action( 'wp_ajax_jaam_save_attribute_groups', array( self::class, 'ajax_save_groups' ) );
		add_action( 'wp_ajax_jaam_add_attribute_group', array( self::class, 'ajax_add_group_to_product' ) );
	}

	/** Clear WooCommerce's attribute taxonomy caches before re-reading fresh DB state. */
	private static function invalidate_wc_attributes_cache(): void {
		delete_transient( 'wc_attribute_taxonomies' );
		if ( class_exists( '\WC_Cache_Helper' ) ) {
			\WC_Cache_Helper::invalidate_cache_group( 'woocommerce-attributes' );
		}
	}

	/** Add submenu item directly after WooCommerce Products -> Attributes. */
	public static function menu(): void {
		$hook = add_submenu_page(
			'edit.php?post_type=product',
			__( 'دسته‌بندی ویژگی‌های محصولات', 'jaamstore' ),
			__( 'دسته‌بندی ویژگی‌ها', 'jaamstore' ),
			'manage_product_terms',
			self::PAGE_SLUG,
			array( self::class, 'render_page' )
		);
		if ( is_string( $hook ) ) {
			self::$hook = $hook;
		}
	}

	/** Load dedicated CSS/JS only on attribute group, attribute, and product edit screens. */
	public static function assets( string $hook ): void {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		$is_groups_page = ( '' !== self::$hook && $hook === self::$hook ) || 'product_page_' . self::PAGE_SLUG === $screen->id;
		$is_wc_attrs    = 'product_page_product_attributes' === $screen->id;
		$is_product     = 'product' === $screen->post_type && 'post' === $screen->base;
		if ( ! $is_groups_page && ! $is_wc_attrs && ! $is_product ) {
			return;
		}
		$fonts_path = get_theme_file_path( 'assets/css/fonts.css' );
		wp_enqueue_style(
			'jaam-fonts',
			get_theme_file_uri( 'assets/css/fonts.css' ),
			array(),
			is_file( $fonts_path ) ? (string) filemtime( $fonts_path ) : '1'
		);
		$css_path = get_theme_file_path( 'assets/css/attribute-groups.css' );
		wp_enqueue_style(
			'jaam-attribute-groups',
			get_theme_file_uri( 'assets/css/attribute-groups.css' ),
			array( 'jaam-fonts' ),
			is_file( $css_path ) ? (string) filemtime( $css_path ) : '1'
		);
		if ( $is_wc_attrs ) {
			return;
		}
		$js_path = get_theme_file_path( 'assets/js/attribute-groups.js' );
		$deps    = $is_groups_page ? array( 'jquery', 'jquery-ui-sortable' ) : array( 'jquery' );
		wp_enqueue_script(
			'jaam-attribute-groups',
			get_theme_file_uri( 'assets/js/attribute-groups.js' ),
			$deps,
			is_file( $js_path ) ? (string) filemtime( $js_path ) : '1',
			true
		);
		$groups     = self::get_groups();
		$attributes = $is_groups_page ? array_values( self::all_attributes() ) : array();
		$payload    = array(
			'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
			'nonce'      => wp_create_nonce( self::NONCE ),
			'revision'   => $is_groups_page ? self::revision() : '',
			'mode'       => $is_groups_page ? 'manager' : 'product',
			'groups'     => $groups,
			'attributes' => $attributes,
			'i18n'       => array(
				'groupFallback'      => __( 'دسته جدید', 'jaamstore' ),
				'titlePlaceholder'   => __( 'مثلاً: طراحی بدنه، صفحه‌نمایش، پردازنده…', 'jaamstore' ),
				'countAttrs'         => __( 'ویژگی', 'jaamstore' ),
				'countGroups'        => __( 'دسته', 'jaamstore' ),
				'countAssigned'      => __( 'ویژگی دسته‌بندی‌شده', 'jaamstore' ),
				'countUnassigned'    => __( 'ویژگی بدون دسته', 'jaamstore' ),
				'emptyGroup'         => __( 'هنوز ویژگی‌ای به این دسته اضافه نشده است. از ستون کناری کلیک کنید یا ویژگی را به اینجا بکشید.', 'jaamstore' ),
				'noGroups'           => __( 'هیچ دسته‌بندی ویژگی تعریف نشده است. روی «دسته ویژگی جدید» کلیک کنید.', 'jaamstore' ),
				'noResults'          => __( 'ویژگی مطابق جستجو پیدا نشد.', 'jaamstore' ),
				'allAssigned'        => __( 'همه ویژگی‌ها دسته‌بندی شده‌اند.', 'jaamstore' ),
				'addBtn'             => __( 'افزودن به دسته فعال', 'jaamstore' ),
				'moveUp'             => __( 'انتقال به بالا', 'jaamstore' ),
				'moveDown'           => __( 'انتقال به پایین', 'jaamstore' ),
				'removeGroup'        => __( 'حذف دسته', 'jaamstore' ),
				'confirmDeleteGroup' => __( 'آیا از حذف این دسته ویژگی مطمئن هستید؟ ویژگی‌های داخل آن حذف نمی‌شوند و به فهرست «بدون دسته» منتقل می‌شوند.', 'jaamstore' ),
				'removeAttr'         => __( 'حذف از این دسته', 'jaamstore' ),
				'dragHint'           => __( 'جابه‌جایی با کشیدن', 'jaamstore' ),
				'toggleCollapse'     => __( 'باز / بسته کردن دسته', 'jaamstore' ),
				'saving'             => __( 'در حال ذخیره…', 'jaamstore' ),
				'saveChanges'        => __( 'ذخیره تغییرات', 'jaamstore' ),
				'saved'              => __( 'دسته‌بندی ویژگی‌ها با موفقیت ذخیره شد.', 'jaamstore' ),
				'saveError'          => __( 'خطا در ذخیره‌سازی تغییرات. لطفاً دوباره تلاش کنید.', 'jaamstore' ),
				'emptyTitleError'    => __( 'نام همه دسته‌ها باید تکمیل شود.', 'jaamstore' ),
				'unsavedBadge'       => __( 'تغییرات ذخیره‌نشده دارید', 'jaamstore' ),
				'savedBadge'         => __( 'همه تغییرات ذخیره شده است', 'jaamstore' ),
				'leaveConfirm'       => __( 'تغییرات ذخیره‌نشده‌ای در دسته‌بندی ویژگی‌ها دارید. آیا مطمئن هستید؟', 'jaamstore' ),
				'inGroupPrefix'      => __( 'در دسته:', 'jaamstore' ),
				'activeLabel'        => __( 'دسته فعال', 'jaamstore' ),
				'setActiveLabel'     => __( 'انتخاب به‌عنوان دسته فعال', 'jaamstore' ),
				'unassignedGroup'    => __( 'بدون دسته', 'jaamstore' ),
				'moveTo'             => __( 'انتقال به', 'jaamstore' ),
				'selectGroup'        => __( 'یک دسته ویژگی را انتخاب کنید.', 'jaamstore' ),
				'adding'             => __( 'در حال افزودن…', 'jaamstore' ),
				'addGroupBtn'        => __( 'افزودن دسته ویژگی', 'jaamstore' ),
				/* translators: 1: added attribute count, 2: group title. */
				'addedSummary'       => __( '%1$d ویژگی از دسته «%2$s» به محصول اضافه شد.', 'jaamstore' ),
				/* translators: 1: added attribute count, 2: group title, 3: skipped duplicate count. */
				'addedWithSkipped'   => __( '%1$d ویژگی از دسته «%2$s» اضافه شد (%3$d مورد از قبل در محصول بود).', 'jaamstore' ),
				/* translators: %s: group title. */
				'allAlreadyAdded'    => __( 'همه ویژگی‌های دسته «%s» از قبل روی این محصول ثبت شده‌اند.', 'jaamstore' ),
				/* translators: 1: group title, 2: total attribute count, 3: remaining attribute count. */
				'groupOptionFull'    => __( '%1$s (%2$d ویژگی • %3$d جدید)', 'jaamstore' ),
				/* translators: 1: group title, 2: total attribute count. */
				'groupOptionDone'    => __( '%1$s (%2$d ویژگی • همگی افزوده شده)', 'jaamstore' ),
				/* translators: %s: group title. */
				'groupOptionEmpty'   => __( '%s (بدون ویژگی)', 'jaamstore' ),
				'loadError'          => __( 'افزودن دسته ویژگی انجام نشد. لطفاً صفحه را تازه کنید و دوباره امتحان کنید.', 'jaamstore' ),
				'pickGroupFirst'     => __( 'ابتدا یک دسته ویژگی انتخاب کنید.', 'jaamstore' ),
			),
		);
		wp_localize_script( 'jaam-attribute-groups', 'JaamAttrGroups', $payload );
	}

	/** Print a quick switcher bar on the native WooCommerce attributes screen. */
	public static function attributes_nav_banner(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'product_page_product_attributes' !== $screen->id ) {
			return;
		}
		self::render_tabs( 'attributes' );
	}

	/** Render top tabs shared by WooCommerce Attributes and Attribute Groups pages. */
	private static function render_tabs( string $active ): void {
		$attrs_url  = admin_url( 'edit.php?post_type=product&page=product_attributes' );
		$groups_url = admin_url( 'edit.php?post_type=product&page=' . self::PAGE_SLUG );
		?>
		<div class="jaam-ag-nav" dir="rtl">
			<a href="<?php echo esc_url( $attrs_url ); ?>" class="<?php echo 'attributes' === $active ? 'is-active' : ''; ?>">
				<?php esc_html_e( 'ویژگی‌های محصول', 'jaamstore' ); ?>
			</a>
			<a href="<?php echo esc_url( $groups_url ); ?>" class="<?php echo 'groups' === $active ? 'is-active' : ''; ?>">
				<?php esc_html_e( 'دسته‌بندی ویژگی‌ها (گروه‌های مشخصات)', 'jaamstore' ); ?>
			</a>
		</div>
		<?php
	}

	/** Add group selector field to the WooCommerce "Add Attribute" form. */
	public static function render_add_field(): void {
		$groups = self::get_groups();
		wp_nonce_field( self::NONCE . '_attr_form', 'jaam_attr_group_nonce', false );
		echo '<input type="hidden" name="jaam_attr_group_rev" value="' . esc_attr( self::revision() ) . '">';
		?>
		<div class="form-field">
			<label for="jaam_attribute_group"><?php esc_html_e( 'دسته ویژگی (جم استور)', 'jaamstore' ); ?></label>
			<select name="jaam_attribute_group" id="jaam_attribute_group">
				<option value="-1"><?php esc_html_e( 'بدون دسته‌بندی', 'jaamstore' ); ?></option>
				<?php foreach ( $groups as $idx => $group ) : ?>
					<option value="<?php echo esc_attr( (string) $idx ); ?>"><?php echo esc_html( $group['title'] ); ?></option>
				<?php endforeach; ?>
			</select>
			<p class="description">
				<?php esc_html_e( 'این ویژگی در صفحه محصول زیر همین دسته نمایش داده می‌شود و هنگام افزودن دسته‌جمعی ویژگی‌ها به محصول نیز همراه همین گروه اضافه می‌شود.', 'jaamstore' ); ?>
			</p>
		</div>
		<?php
	}

	/** Add group selector field to the WooCommerce "Edit Attribute" form. */
	public static function render_edit_field(): void {
		$groups   = self::get_groups();
		$edit_id  = absint( $_GET['edit'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$selected = -1;
		if ( $edit_id && function_exists( 'wc_attribute_taxonomy_name_by_id' ) ) {
			$slug = wc_attribute_taxonomy_name_by_id( $edit_id );
			if ( '' !== $slug ) {
				$selected = self::find_group_index( $slug );
			}
		}
		wp_nonce_field( self::NONCE . '_attr_form', 'jaam_attr_group_nonce', false );
		echo '<input type="hidden" name="jaam_attr_group_rev" value="' . esc_attr( self::revision() ) . '">';
		?>
		<tr class="form-field">
			<th scope="row" valign="top">
				<label for="jaam_attribute_group"><?php esc_html_e( 'دسته ویژگی (جم استور)', 'jaamstore' ); ?></label>
			</th>
			<td>
				<select name="jaam_attribute_group" id="jaam_attribute_group">
					<option value="-1" <?php selected( $selected, -1 ); ?>><?php esc_html_e( 'بدون دسته‌بندی', 'jaamstore' ); ?></option>
					<?php foreach ( $groups as $idx => $group ) : ?>
						<option value="<?php echo esc_attr( (string) $idx ); ?>" <?php selected( $selected, $idx ); ?>><?php echo esc_html( $group['title'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="description">
					<?php esc_html_e( 'گروه نمایشی این ویژگی در مشخصات فنی محصول.', 'jaamstore' ); ?>
					<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=product&page=' . self::PAGE_SLUG ) ); ?>"><?php esc_html_e( 'مدیریت دسته‌بندی ویژگی‌ها', 'jaamstore' ); ?> ←</a>
				</p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Sync attribute group assignment after creating or updating a WC attribute.
	 *
	 * @param int                 $id       Attribute taxonomy ID.
	 * @param array<string,mixed> $data     Attribute data from WooCommerce.
	 * @param string              $old_slug Optional previous attribute slug on rename.
	 */
	public static function handle_attribute_saved( int $id, array $data, string $old_slug = '' ): void {
		$nonce = sanitize_text_field( wp_unslash( $_POST['jaam_attr_group_nonce'] ?? '' ) );
		if ( ! $nonce || ! wp_verify_nonce( $nonce, self::NONCE . '_attr_form' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! isset( $_POST['jaam_attribute_group'] ) ) {
			return;
		}
		$target_raw = sanitize_text_field( wp_unslash( $_POST['jaam_attribute_group'] ) );
		$target_idx = is_numeric( $target_raw ) ? (int) $target_raw : -1;
		$slug       = '';
		if ( ! empty( $data['attribute_name'] ) && function_exists( 'wc_attribute_taxonomy_name' ) ) {
			$slug = wc_attribute_taxonomy_name( (string) $data['attribute_name'] );
		} elseif ( function_exists( 'wc_attribute_taxonomy_name_by_id' ) ) {
			$slug = wc_attribute_taxonomy_name_by_id( $id );
		}
		if ( '' === $slug ) {
			return;
		}
		// WooCommerce fires added/updated hooks before clearing its attribute taxonomy cache.
		self::invalidate_wc_attributes_cache();
		$remove_norms = array( self::normalize_slug( $slug ) );
		if ( '' !== $old_slug && function_exists( 'wc_attribute_taxonomy_name' ) ) {
			$remove_norms[] = self::normalize_slug( wc_attribute_taxonomy_name( $old_slug ) );
		}
		$groups = self::get_groups();
		foreach ( $groups as $idx => $group ) {
			$groups[ $idx ]['attributes'] = array_values(
				array_filter(
					$group['attributes'],
					static fn( string $member ): bool => ! in_array( self::normalize_slug( $member ), $remove_norms, true )
				)
			);
		}
		if ( $target_idx >= 0 && isset( $groups[ $target_idx ] ) ) {
			$groups[ $target_idx ]['attributes'][] = $slug;
		}
		$expected = sanitize_text_field( wp_unslash( $_POST['jaam_attr_group_rev'] ?? '' ) );
		self::persist_groups( $groups, '' !== $expected ? $expected : null );
	}

	/** Cleanly remove deleted WooCommerce attributes from all saved groups. */
	public static function handle_attribute_deleted( int $id, string $name ): void {
		unset( $id );
		if ( '' === $name || ! function_exists( 'wc_attribute_taxonomy_name' ) ) {
			return;
		}
		self::invalidate_wc_attributes_cache();
		$norm    = self::normalize_slug( wc_attribute_taxonomy_name( $name ) );
		$groups  = self::get_groups();
		$changed = false;
		foreach ( $groups as $idx => $group ) {
			$filtered = array_values(
				array_filter(
					$group['attributes'],
					static fn( string $member ): bool => self::normalize_slug( $member ) !== $norm
				)
			);
			if ( count( $filtered ) !== count( $group['attributes'] ) ) {
				$groups[ $idx ]['attributes'] = $filtered;
				$changed                      = true;
			}
		}
		if ( $changed ) {
			self::persist_groups( $groups );
		}
	}

	/**
	 * Atomically update only jaamstore_options['shop']['groups'] under the shared write lock.
	 *
	 * @param list<array{title:string,attributes:list<string>}> $groups Cleaned group rows.
	 * @return array{ok:bool,status:int,message:string,revision:string,groups:list<array{title:string,attributes:list<string>}>}
	 */
	private static function persist_groups( array $groups, ?string $expected_revision = null ): array {
		global $wpdb;
		$owner = time() . ':' . wp_generate_uuid4();
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value < %s",
				self::LOCK,
				(string) ( time() - 60 )
			)
		);
		$locked = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')",
				self::LOCK,
				$owner
			)
		);
		if ( 1 !== $locked ) {
			return array(
				'ok'       => false,
				'status'   => 409,
				'message'  => __( 'ذخیره دیگری در جریان است. لحظه‌ای دیگر دوباره تلاش کنید.', 'jaamstore' ),
				'revision' => self::revision(),
				'groups'   => $groups,
			);
		}
		try {
			wp_cache_delete( OptionsSchema::KEY, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			$current_rev = self::revision();
			if ( null !== $expected_revision && '' !== $expected_revision && ! hash_equals( $current_rev, $expected_revision ) ) {
				return array(
					'ok'       => false,
					'status'   => 409,
					'message'  => __( 'تنظیمات در تب یا صفحه دیگری تغییر کرده است. لطفاً صفحه را تازه کنید.', 'jaamstore' ),
					'revision' => $current_rev,
					'groups'   => self::get_groups(),
				);
			}
			$saved   = get_option( OptionsSchema::KEY, array() );
			$saved   = is_array( $saved ) ? $saved : array();
			$shop    = is_array( $saved['shop'] ?? null ) ? $saved['shop'] : array();
			$all     = self::all_attributes();
			$by_norm = array();
			foreach ( $all as $slug => $meta ) {
				$by_norm[ $meta['norm'] ] = $slug;
			}
			$seen       = array();
			$clean_rows = array();
			foreach ( $groups as $row ) {
				$title = trim( sanitize_text_field( (string) $row['title'] ) );
				if ( '' === $title ) {
					continue;
				}
				$attrs = array();
				foreach ( $row['attributes'] as $candidate ) {
					$norm = self::normalize_slug( $candidate );
					if ( ! isset( $by_norm[ $norm ] ) || isset( $seen[ $norm ] ) ) {
						continue;
					}
					$seen[ $norm ] = true;
					$attrs[]       = $by_norm[ $norm ];
				}
				$clean_rows[] = array(
					'title'      => $title,
					'attributes' => $attrs,
				);
			}
			$shop['groups'] = $clean_rows;
			$saved['shop']  = $shop;
			update_option( OptionsSchema::KEY, $saved, false );
			$stored   = get_option( OptionsSchema::KEY );
			$verified = is_array( $stored ) && is_array( $stored['shop']['groups'] ?? null ) && count( $stored['shop']['groups'] ) === count( $clean_rows );
			return array(
				'ok'       => $verified,
				'status'   => $verified ? 200 : 500,
				'message'  => $verified ? __( 'دسته‌بندی ویژگی‌ها با موفقیت ذخیره شد.', 'jaamstore' ) : __( 'ذخیره در پایگاه داده تأیید نشد.', 'jaamstore' ),
				'revision' => self::revision(),
				'groups'   => $clean_rows,
			);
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

	/** Handle AJAX save from the Attribute Groups management page. */
	public static function ajax_save_groups(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'دسترسی غیرمجاز', 'jaamstore' ), 403 );
		}
		$raw_json = (string) wp_unslash( $_POST['groups'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( strlen( $raw_json ) > 524288 ) {
			wp_send_json_error( __( 'حجم داده‌های ارسالی بیش از حد مجاز است.', 'jaamstore' ), 413 );
		}
		$decoded = json_decode( $raw_json, true );
		if ( ! is_array( $decoded ) || ! array_is_list( $decoded ) ) {
			wp_send_json_error( __( 'ساختار دسته‌بندی‌ها معتبر نیست.', 'jaamstore' ), 400 );
		}
		$groups = array();
		foreach ( $decoded as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$title = trim( sanitize_text_field( (string) ( $row['title'] ?? '' ) ) );
			if ( '' === $title ) {
				wp_send_json_error( __( 'نام همه دسته‌ها باید تکمیل شود.', 'jaamstore' ), 400 );
			}
			$attrs = array();
			if ( is_array( $row['attributes'] ?? null ) ) {
				foreach ( $row['attributes'] as $attr_slug ) {
					if ( is_string( $attr_slug ) && '' !== trim( $attr_slug ) ) {
						$attrs[] = $attr_slug;
					}
				}
			}
			$groups[] = array(
				'title'      => $title,
				'attributes' => $attrs,
			);
		}
		$expected = sanitize_text_field( wp_unslash( $_POST['revision'] ?? '' ) );
		$result   = self::persist_groups( $groups, '' !== $expected ? $expected : null );
		if ( ! $result['ok'] ) {
			wp_send_json_error(
				array(
					'message'  => $result['message'],
					'revision' => $result['revision'],
				),
				$result['status']
			);
		}
		wp_send_json_success(
			array(
				'message'  => $result['message'],
				'revision' => $result['revision'],
				'groups'   => $result['groups'],
			)
		);
	}

	/** Render the bulk-add group toolbar inside the WooCommerce Product Attributes tab. */
	public static function render_product_toolbar(): void {
		$groups     = self::get_groups();
		$groups_url = admin_url( 'edit.php?post_type=product&page=' . self::PAGE_SLUG );
		?>
		<div class="jaam-attr-group-bar" id="jaam-attr-group-bar" dir="rtl">
			<div class="jaam-attr-group-bar__lead">
				<strong><?php esc_html_e( 'افزودن یک‌جای دسته ویژگی:', 'jaamstore' ); ?></strong>
				<a href="<?php echo esc_url( $groups_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'مدیریت دسته‌ها', 'jaamstore' ); ?> ↗</a>
			</div>
			<?php if ( $groups ) : ?>
				<div class="jaam-attr-group-bar__controls">
					<select id="jaam-attr-group-select" aria-label="<?php esc_attr_e( 'انتخاب دسته ویژگی', 'jaamstore' ); ?>">
						<option value=""><?php esc_html_e( '— انتخاب دسته ویژگی —', 'jaamstore' ); ?></option>
						<?php foreach ( $groups as $idx => $group ) : ?>
							<option value="<?php echo esc_attr( (string) $idx ); ?>">
								<?php echo esc_html( $group['title'] ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<label class="jaam-attr-group-bar__check">
						<input type="checkbox" id="jaam-attr-group-variation" value="1">
						<span><?php esc_html_e( 'استفاده برای متغیرها', 'jaamstore' ); ?></span>
					</label>
					<button type="button" class="button button-primary" id="jaam-add-attr-group-btn">
						<span class="jaam-btn-label"><?php esc_html_e( 'افزودن دسته ویژگی', 'jaamstore' ); ?></span>
					</button>
				</div>
				<div class="jaam-attr-group-bar__status" id="jaam-attr-group-status" role="status" aria-live="polite" hidden></div>
			<?php else : ?>
				<p class="jaam-attr-group-bar__empty">
					<?php esc_html_e( 'هنوز هیچ دسته ویژگی ساخته نشده است.', 'jaamstore' ); ?>
					<a href="<?php echo esc_url( $groups_url ); ?>"><?php esc_html_e( 'ایجاد اولین دسته ویژگی', 'jaamstore' ); ?> ←</a>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Handle AJAX bulk addition of all attributes from a selected group onto a product. */
	public static function ajax_add_group_to_product(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'edit_products' ) ) {
			wp_send_json_error( __( 'دسترسی غیرمجاز', 'jaamstore' ), 403 );
		}
		if ( ! function_exists( 'WC' ) || ! class_exists( '\WC_Product_Attribute' ) ) {
			wp_send_json_error( __( 'ووکامرس فعال نیست.', 'jaamstore' ), 400 );
		}
		$group_index = filter_var( wp_unslash( $_POST['group_index'] ?? '' ), FILTER_VALIDATE_INT );
		if ( false === $group_index || $group_index < 0 ) {
			wp_send_json_error( __( 'دسته ویژگی معتبر نیست.', 'jaamstore' ), 400 );
		}
		$groups = self::get_groups();
		if ( ! isset( $groups[ $group_index ] ) ) {
			wp_send_json_error( __( 'دسته ویژگی انتخاب‌شده پیدا نشد.', 'jaamstore' ), 404 );
		}
		$group          = $groups[ $group_index ];
		$offset         = absint( $_POST['offset'] ?? 0 );
		$product_type   = sanitize_key( wp_unslash( $_POST['product_type'] ?? 'simple' ) );
		$is_variation   = 'variable' === $product_type && '1' === sanitize_text_field( wp_unslash( $_POST['variation'] ?? '0' ) );
		$existing_input = isset( $_POST['existing'] ) ? wp_unslash( $_POST['existing'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$existing_raw   = is_array( $existing_input )
			? array_map( static fn( $val ): string => is_scalar( $val ) ? sanitize_text_field( (string) $val ) : '', $existing_input )
			: array();
		$existing_set   = array();
		foreach ( $existing_raw as $slug ) {
			if ( '' !== $slug ) {
				$existing_set[ self::normalize_slug( $slug ) ] = true;
			}
		}

		$view_path = WC()->plugin_path() . '/includes/admin/meta-boxes/views/html-product-attribute.php';
		if ( ! is_file( $view_path ) ) {
			wp_send_json_error( __( 'قالب ردیف ویژگی ووکامرس یافت نشد.', 'jaamstore' ), 500 );
		}

		$added   = array();
		$skipped = 0;
		$i       = $offset;
		ob_start();
		foreach ( $group['attributes'] as $taxonomy ) {
			$norm = self::normalize_slug( $taxonomy );
			if ( isset( $existing_set[ $norm ] ) ) {
				++$skipped;
				continue;
			}
			$attr_id = wc_attribute_taxonomy_id_by_name( $taxonomy );
			if ( ! $attr_id ) {
				continue;
			}
			$attribute = new \WC_Product_Attribute();
			$attribute->set_id( $attr_id );
			$attribute->set_name( $taxonomy );
			$attribute->set_position( $i );
			$attribute->set_visible( (bool) apply_filters( 'woocommerce_attribute_default_visibility', 1 ) );
			$attribute->set_variation( $is_variation );
			$metabox_class = array( 'taxonomy', $attribute->get_name() );
			include $view_path;
			$existing_set[ $norm ] = true;
			$added[]               = $taxonomy;
			++$i;
		}
		$html = (string) ob_get_clean();

		wp_send_json_success(
			array(
				'html'       => $html,
				'added'      => $added,
				'skipped'    => $skipped,
				'groupTitle' => $group['title'],
			)
		);
	}

	/** Render the dedicated Products -> Attribute Groups management page. */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_product_terms' ) ) {
			wp_die( esc_html__( 'شما دسترسی لازم برای مدیریت دسته‌بندی ویژگی‌ها را ندارید.', 'jaamstore' ) );
		}
		$attrs_url = admin_url( 'edit.php?post_type=product&page=product_attributes' );
		?>
		<div class="wrap jaam-ag-wrap" dir="rtl">
			<?php self::render_tabs( 'groups' ); ?>

			<header class="jaam-ag-hero">
				<div class="jaam-ag-hero__copy">
					<h1><?php esc_html_e( 'دسته‌بندی ویژگی‌های محصولات', 'jaamstore' ); ?></h1>
					<p><?php esc_html_e( 'ویژگی‌های ووکامرس را در گروه‌های مرتب (مثل طراحی بدنه، صفحه‌نمایش، پردازنده، حافظه) دسته‌بندی و مرتب‌سازی کنید. در ویرایش هر محصول می‌توانید با یک کلیک کل ویژگی‌های یک دسته را اضافه کنید.', 'jaamstore' ); ?></p>
					<div class="jaam-ag-stats" id="jaam-ag-stats" aria-live="polite"></div>
				</div>
				<div class="jaam-ag-hero__actions">
					<button type="button" class="button" id="jaam-ag-add-group">+ <?php esc_html_e( 'دسته ویژگی جدید', 'jaamstore' ); ?></button>
					<button type="button" class="button button-primary" id="jaam-ag-save">
						<span class="jaam-btn-label"><?php esc_html_e( 'ذخیره تغییرات', 'jaamstore' ); ?></span>
					</button>
					<span class="jaam-ag-dirty" id="jaam-ag-dirty"><?php esc_html_e( 'همه تغییرات ذخیره شده است', 'jaamstore' ); ?></span>
				</div>
			</header>

			<div class="jaam-ag-notice" id="jaam-ag-notice" role="status" aria-live="polite" hidden></div>

			<div class="jaam-ag-grid">
				<section class="jaam-ag-main" aria-label="<?php esc_attr_e( 'دسته‌های ویژگی', 'jaamstore' ); ?>">
					<div id="jaam-ag-groups" class="jaam-ag-groups"></div>
				</section>

				<aside class="jaam-ag-sidebar" aria-label="<?php esc_attr_e( 'بانک ویژگی‌های ووکامرس', 'jaamstore' ); ?>">
					<div class="jaam-ag-panel">
						<div class="jaam-ag-panel__head">
							<h2><?php esc_html_e( 'ویژگی‌های ووکامرس', 'jaamstore' ); ?></h2>
							<a href="<?php echo esc_url( $attrs_url ); ?>"><?php esc_html_e( 'مدیریت ویژگی‌ها', 'jaamstore' ); ?> ↗</a>
						</div>
						<p class="jaam-ag-panel__hint"><?php esc_html_e( 'ابتدا یک دسته را انتخاب (فعال) کنید؛ سپس روی «+» یا هر ویژگی بزنید تا به آن دسته اضافه شود، یا آن را بکشید و درون دسته رها کنید.', 'jaamstore' ); ?></p>
						<input type="search" id="jaam-ag-search" class="jaam-ag-search" placeholder="<?php esc_attr_e( 'جستجو بر اساس نام یا نامک (مثلاً cpu یا رم)…', 'jaamstore' ); ?>" autocomplete="off">
						<div class="jaam-ag-filters" role="tablist">
							<button type="button" class="is-active" data-filter="unassigned" role="tab" aria-selected="true"><?php esc_html_e( 'بدون دسته', 'jaamstore' ); ?></button>
							<button type="button" data-filter="all" role="tab" aria-selected="false"><?php esc_html_e( 'همه ویژگی‌ها', 'jaamstore' ); ?></button>
						</div>
						<div id="jaam-ag-pool" class="jaam-ag-pool"></div>
					</div>
				</aside>
			</div>
		</div>
		<?php
	}
}
