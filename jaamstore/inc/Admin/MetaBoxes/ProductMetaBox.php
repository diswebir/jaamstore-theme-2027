<?php
/**
 * متاباکس کلاسیک صفحه ویرایش محصول — «تنظیمات نمایشی و مشخصات جم استور».
 *
 * پلن فاز ۲ گام ۲: نام کوتاه، زیرعنوان، حالت استعلامی، رنگ‌بندی (پالت ۲۰ رنگه
 * + Color Picker)، گارانتی، اقلام همراه و جدول سریع مشخصات فنی گروه‌بندی‌شده.
 *
 * @package JaamStore
 * @subpackage Admin\MetaBoxes
 */

declare( strict_types=1 );

namespace JaamStore\Admin\MetaBoxes;

use JaamStore\Admin\ThemeOptions\OptionsSchema;
use JaamStore\Catalog\AttributeMapper;

/**
 * Product meta box.
 */
class ProductMetaBox {

	use FieldRenderer;

	/**
	 * Register.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'add_meta_boxes_product', array( __CLASS__, 'add_box' ) );
		add_action( 'save_post_product', array( __CLASS__, 'save' ), 10 );
	}

	/**
	 * Add box.
	 *
	 * @return void
	 */
	public static function add_box(): void {
		add_meta_box(
			'jaam-product-settings',
			__( 'تنظیمات نمایشی و مشخصات جم استور', 'jaamstore' ),
			array( __CLASS__, 'render' ),
			'product',
			'normal',
			'high'
		);
	}

	/**
	 * Meta.
	 *
	 * @param int    $id Value.
	 * @param string $key Key.
	 */
	private static function meta( int $id, string $key ) {
		$value = get_post_meta( $id, $key, true );
		return false === $value ? '' : $value;
	}

	/**
	 * Render.
	 *
	 * @param mixed $post Post.
	 * @return void
	 */
	public static function render( $post ): void {
		$id = (int) $post->ID;
		wp_nonce_field( 'jaam_product_meta', 'jaam_product_nonce' );

		$i    = new self();
		$html = '<div class="jaam-metabox">';

		$html .= '<h4 class="jaam-sub-title">' . esc_html__( 'عنوان کارت و وضعیت فروش', 'jaamstore' ) . '</h4>';
		$html .= $i->field_text( '_jaam_short_name', __( 'نام کوتاه نمایشی در کارت', 'jaamstore' ), self::safe_str( self::meta( $id, '_jaam_short_name' ) ), array(), __( 'اختیاری؛ خالی بماند یعنی ساخت خودکار از عنوان کامل محصول. مثال: آیفون ۱۷ پرو مکس', 'jaamstore' ) );
		$html .= $i->field_text( '_jaam_caption', __( 'زیرعنوان کوتاه کارت', 'jaamstore' ), self::safe_str( self::meta( $id, '_jaam_caption' ) ), array(), __( 'اختیاری؛ خالی بماند یعنی تولید خودکار از حافظه/رم. مثال: ۲۵۶ گیگابایت | رم ۸ گیگابایت', 'jaamstore' ) );
		$html .= $i->field_select(
			'_jaam_price_mode',
			__( 'حالت نمایش قیمت و خرید', 'jaamstore' ),
			self::safe_str( self::meta( $id, '_jaam_price_mode' ) ),
			array(
				'auto'          => 'خودکار استاندارد (موجود+قیمت ← خرید؛ موجود بی‌قیمت ← استعلام؛ ناموجود ← ناموجود)',
				'force_inquiry' => 'اجبار به استعلام قیمت تلفنی',
			)
		);

		$html .= '<h4 class="jaam-sub-title">' . esc_html__( 'رنگ‌بندی محصول', 'jaamstore' ) . '</h4>';
		$html .= '<p class="description">' . esc_html__( 'علاوه بر رنگ‌های این بخش، ویژگی رنگ ووکامرس هم به‌صورت خودکار خوانده می‌شود و هر دو با هم نمایش داده می‌شوند. روی هر رنگ پالت کلیک کنید تا به لیست اضافه شود.', 'jaamstore' ) . '</p>';
		$html .= '<div class="jaam-palette" data-jaam-palette="jaam-product-colors">';
		foreach ( AttributeMapper::color_palette() as $pair ) {
			$html .= '<button type="button" data-hex="' . esc_attr( $pair[1] ) . '" data-name="' . esc_attr( $pair[0] ) . '" title="' . esc_attr( $pair[0] ) . '" style="background:' . esc_attr( $pair[1] ) . '" aria-label="' . esc_attr( $pair[0] ) . '"></button>';
		}
		$html .= '</div>';

		$colors = self::meta( $id, '_jaam_colors' );
		$colors = is_array( $colors ) ? $colors : array();
		$html  .= $i->repeater(
			'jaam-product-colors',
			__( 'رنگ‌های محصول', 'jaamstore' ),
			$colors,
			static function ( string $idx, array $row ) use ( $i ): string {
				$name = isset( $row['name'] ) ? self::safe_str( $row['name'] ?? '' ) : '';
				$hex  = isset( $row['hex'] ) ? self::safe_str( $row['hex'] ?? '' ) : '';
				if ( '' === $hex && '' !== $name ) {
					$hex = AttributeMapper::color_to_hex( $name );
				}
				if ( '' === $hex ) {
					$hex = '#242630';
				}
				$base      = '_jaam_colors[' . $idx . ']';
				$row_html  = '<div class="jaam-field jaam-color-row">';
				$row_html .= '<input type="text" name="' . esc_attr( $base . '[name]' ) . '" class="jaam-color-name" value="' . esc_attr( $name ) . '" placeholder="' . esc_attr__( 'نام رنگ (مثل مشکی)', 'jaamstore' ) . '" data-jaam-item-title-source="1">';
				$row_html .= '<input type="color" name="' . esc_attr( $base . '[hex]' ) . '" class="jaam-color-hex" value="' . esc_attr( $hex ) . '">';
				$row_html .= '<span></span></div>';
				return $row_html;
			},
			__( 'افزودن رنگ دلخواه', 'jaamstore' ),
			array(
				'name' => '',
				'hex'  => '#242630',
			)
		);

		$html .= '<h4 class="jaam-sub-title">' . esc_html__( 'گارانتی و اقلام همراه', 'jaamstore' ) . '</h4>';
		$html .= $i->field_text( '_jaam_warranty', __( 'گارانتی محصول', 'jaamstore' ), self::safe_str( self::meta( $id, '_jaam_warranty' ) ), array(), __( 'نمایش در تب «درباره محصول». مثال: گارانتی ۱۸ ماهه شرکتی + کد فعال‌سازی همتا', 'jaamstore' ) );
		$html .= $i->field_text( '_jaam_in_box', __( 'اقلام همراه کالا', 'jaamstore' ), self::safe_str( self::meta( $id, '_jaam_in_box' ) ), array(), __( 'مثال: کابل USB-C، دفترچه راهنما، سوزن سیم‌کارت', 'jaamstore' ) );

		$html .= '<h4 class="jaam-sub-title">' . esc_html__( 'مشخصات فنی سریع', 'jaamstore' ) . '</h4>';
		$html .= '<p class="description">' . esc_html__( 'می‌توانید مشخصات را از تب استاندارد «ویژگی‌ها»ی ووکامرس هم وارد کنید (برای فیلترها بهتر است)؛ قالب هر دو منبع را ادغام می‌کند و ویژگی ووکامرس اولویت دارد.', 'jaamstore' ) . '</p>';

		$group_options      = array( 'سایر مشخصات' => 'سایر مشخصات' );
		$shop_options       = function_exists( 'jaam_option' ) ? jaam_option( 'shop', 'spec_groups', null ) : null;
		$groups_for_options = is_array( $shop_options ) && $shop_options ? $shop_options : AttributeMapper::default_spec_groups();
		foreach ( $groups_for_options as $group ) {
			if ( isset( $group['name'] ) && '' !== self::safe_str( $group['name'] ?? '' ) ) {
				$group_options[ self::safe_str( $group['name'] ?? '' ) ] = self::safe_str( $group['name'] ?? '' );
			}
		}

		$custom_specs = self::meta( $id, '_jaam_custom_specs' );
		$custom_specs = is_array( $custom_specs ) ? $custom_specs : array();
		$html        .= $i->repeater(
			'jaam-product-specs',
			__( 'ردیف‌های مشخصات فنی', 'jaamstore' ),
			$custom_specs,
			static function ( string $idx, array $row ) use ( $i, $group_options ): string {
				$base  = '_jaam_custom_specs[' . $idx . ']';
				$group = isset( $row['group'] ) ? self::safe_str( $row['group'] ?? '' ) : 'سایر مشخصات';
				if ( ! isset( $group_options[ $group ] ) ) {
					$group_options_local           = $group_options;
					$group_options_local[ $group ] = $group;
				} else {
					$group_options_local = $group_options;
				}
				return '<div class="jaam-repeater-body jaam-spec-row" style="display:contents">'
					. $i->field_select( $base . '[group]', __( 'گروه', 'jaamstore' ), $group, $group_options_local )
					. $i->repeater_text( $base . '[key]', __( 'نام مشخصه', 'jaamstore' ), self::safe_str( $row['key'] ?? '' ), true )
					. $i->field_text( $base . '[value]', __( 'مقدار', 'jaamstore' ), self::safe_str( $row['value'] ?? '' ) )
					. '</div>';
			},
			__( 'افزودن مشخصه', 'jaamstore' ),
			array(
				'group' => 'سایر مشخصات',
				'key'   => '',
				'value' => '',
			)
		);

		$html .= '</div>';
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی FieldRenderer داخلی قالب با escape کامل.
	}

	/** Sanitize رنگ‌ها: ردیف معتبر [name, hex]؛ hex نامعتبر از روی نام پالت حدس زده می‌شود. */
	/**
	 * Sanitize colors.
	 *
	 * @param mixed $rows Rows.
	 * @return array
	 */
	public static function sanitize_colors( $rows ): array {
		if ( ! is_array( $rows ) ) {
			return array();
		}
		$out = array();
		foreach ( $rows as $row ) {
			if ( is_string( $row ) ) {
				$row = array(
					'name' => $row,
					'hex'  => '',
				);
			}
			if ( ! is_array( $row ) ) {
				continue;
			}
			$name = isset( $row['name'] ) ? trim( self::safe_str( $row['name'] ?? '' ) ) : '';
			$hex  = isset( $row['hex'] ) ? trim( self::safe_str( $row['hex'] ?? '' ) ) : '';
			$name = function_exists( 'sanitize_text_field' ) ? sanitize_text_field( $name ) : trim( strip_tags( $name ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- مسیر جایگزین فقط وقتی sanitize_text_field در دسترس نیست.
			if ( '' !== $hex && ! preg_match( '/^#[0-9a-fA-F]{6}$/', $hex ) ) {
				$hex = '';
			}
			if ( '' === $hex && '' !== $name ) {
				$hex = AttributeMapper::color_to_hex( $name );
			}
			if ( '' === $hex ) {
				continue;
			}
			if ( '' === $name ) {
				$name = strtolower( $hex );
			}
			$out[] = array(
				'name' => $name,
				'hex'  => strtolower( $hex ),
			);
		}
		return $out;
	}

	/** Sanitize مشخصات سریع: ردیف‌های [group, key, value] غیرخالی. */
	/**
	 * Sanitize custom specs.
	 *
	 * @param mixed $rows Rows.
	 * @return array
	 */
	public static function sanitize_custom_specs( $rows ): array {
		if ( ! is_array( $rows ) ) {
			return array();
		}
		$clean_text = static function ( $value ): string {
			$value = is_scalar( $value ) ? (string) $value : '';
			return function_exists( 'sanitize_text_field' ) ? sanitize_text_field( $value ) : trim( strip_tags( $value ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- مسیر جایگزین فقط وقتی sanitize_text_field در دسترس نیست.
		};
		$out        = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$group = isset( $row['group'] ) ? $clean_text( $row['group'] ) : 'سایر مشخصات';
			$key   = isset( $row['key'] ) ? $clean_text( $row['key'] ) : '';
			$value = isset( $row['value'] ) ? $clean_text( $row['value'] ) : '';
			if ( '' === $key || '' === $value ) {
				continue;
			}
			$out[] = array(
				'group' => '' !== $group ? $group : 'سایر مشخصات',
				'key'   => $key,
				'value' => $value,
			);
		}
		return $out;
	}

	/**
	 * Sanitize price mode.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function sanitize_price_mode( $value ): string {
		return 'force_inquiry' === $value ? 'force_inquiry' : 'auto';
	}

	/**
	 * Save.
	 *
	 * @param int $post_id Post id.
	 * @return void
	 */
	public static function save( int $post_id ): void {
		if ( ! isset( $_POST['jaam_product_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['jaam_product_nonce'] ) ), 'jaam_product_meta' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( function_exists( 'wp_is_post_autosave' ) && wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$short_name = isset( $_POST['_jaam_short_name'] ) && ! is_array( $_POST['_jaam_short_name'] ) ? sanitize_text_field( wp_unslash( $_POST['_jaam_short_name'] ) ) : '';
		$caption    = isset( $_POST['_jaam_caption'] ) && ! is_array( $_POST['_jaam_caption'] ) ? sanitize_text_field( wp_unslash( $_POST['_jaam_caption'] ) ) : '';
		$price_mode = isset( $_POST['_jaam_price_mode'] ) && ! is_array( $_POST['_jaam_price_mode'] ) ? sanitize_text_field( wp_unslash( $_POST['_jaam_price_mode'] ) ) : 'auto';
		$colors     = isset( $_POST['_jaam_colors'] ) && is_array( $_POST['_jaam_colors'] ) ? self::sanitize_colors( wp_unslash( $_POST['_jaam_colors'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- پاک‌سازی تک‌تک فیلدها در sanitize_colors انجام می‌شود.
		$warranty   = isset( $_POST['_jaam_warranty'] ) && ! is_array( $_POST['_jaam_warranty'] ) ? sanitize_text_field( wp_unslash( $_POST['_jaam_warranty'] ) ) : '';
		$in_box     = isset( $_POST['_jaam_in_box'] ) && ! is_array( $_POST['_jaam_in_box'] ) ? sanitize_text_field( wp_unslash( $_POST['_jaam_in_box'] ) ) : '';

		update_post_meta( $post_id, '_jaam_short_name', $short_name );
		update_post_meta( $post_id, '_jaam_caption', $caption );
		update_post_meta( $post_id, '_jaam_price_mode', self::sanitize_price_mode( $price_mode ) );
		update_post_meta( $post_id, '_jaam_colors', $colors );
		update_post_meta( $post_id, '_jaam_warranty', $warranty );
		update_post_meta( $post_id, '_jaam_in_box', $in_box );

		$specs = isset( $_POST['_jaam_custom_specs'] ) && is_array( $_POST['_jaam_custom_specs'] ) ? self::sanitize_custom_specs( wp_unslash( $_POST['_jaam_custom_specs'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- پاک‌سازی تک‌تک فیلدها در sanitize_custom_specs انجام می‌شود.
		update_post_meta( $post_id, '_jaam_custom_specs', $specs );
	}
}
