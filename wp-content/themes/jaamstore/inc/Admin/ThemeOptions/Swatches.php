<?php
declare(strict_types=1);
namespace JaamStore\Admin\ThemeOptions;

use JaamStore\Admin\Fields;

/** Woo terms keep their native slug and type. Presentation is theme metadata. */
final class Swatches {
	/** @return array<string,mixed> */
	public static function decoration(): array {
		return array(
			'color'   => array(
				'type'  => 'color',
				'label' => __( 'رنگ اصلی • انتخاب از پالت', 'jaamstore' ),
			),
			'second'  => array(
				'type'  => 'color',
				'label' => __( 'رنگ دوم • اختیاری برای مدل دورنگ', 'jaamstore' ),
			),
			'image'   => array(
				'type'  => 'image',
				'label' => __( 'تصویر یا نمونه بافت', 'jaamstore' ),
			),
			'caption' => array( 'label' => __( 'برچسب کوتاه گزینه', 'jaamstore' ) ),
			'hint'    => array( 'label' => __( 'راهنمای گزینه', 'jaamstore' ) ),
		);
	}

	/** @return array<string,string> */
	public static function types(): array {
		return array(
			'auto'   => __( 'خودکار بر اساس تصویر و رنگ', 'jaamstore' ),
			'color'  => __( 'پالت رنگ', 'jaamstore' ),
			'image'  => __( 'تصویر و بافت', 'jaamstore' ),
			'label'  => __( 'دکمه متنی • سایز، حافظه، گارانتی', 'jaamstore' ),
			'select' => __( 'فهرست کشویی ووکامرس', 'jaamstore' ),
		);
	}

	/**
	 * @param array<string,string> $attributes
	 * @return array<string,mixed>
	 */
	public static function fields( array $attributes ): array {
		return array(
			'layout'  => array(
				'type'    => 'select',
				'label'   => __( 'جایگاه و طرح انتخابگر تنوع محصول', 'jaamstore' ),
				'initial' => 'middle',
				'rules'   => array(
					'middle' => __( 'طرح ۱: ستون وسط (دایره‌های فشرده + چیپ ویژگی‌ها) • پیشنهادی', 'jaamstore' ),
					'buybox' => __( 'طرح ۲: داخل باکس خرید (دایره‌های فشرده + منوی کشویی)', 'jaamstore' ),
				),
			),
			'default' => array(
				'type'    => 'select',
				'label'   => __( 'نوع پیش‌فرض انتخاب ویژگی', 'jaamstore' ),
				'initial' => 'auto',
				'rules'   => self::types(),
			),
			'shape'   => array(
				'type'    => 'select',
				'label'   => __( 'شکل نمونه‌ها', 'jaamstore' ),
				'initial' => 'round',
				'rules'   => array(
					'round'  => __( 'دایره', 'jaamstore' ),
					'soft'   => __( 'گوشه گرد', 'jaamstore' ),
					'square' => __( 'مربع', 'jaamstore' ),
				),
			),
			'size'    => array(
				'type'    => 'select',
				'label'   => __( 'اندازه نمونه‌ها', 'jaamstore' ),
				'initial' => 'medium',
				'rules'   => array(
					'small'  => __( 'کوچک', 'jaamstore' ),
					'medium' => __( 'متوسط', 'jaamstore' ),
					'large'  => __( 'بزرگ', 'jaamstore' ),
				),
			),
			'stock'   => array(
				'type'    => 'select',
				'label'   => __( 'ترکیب ناموجود در داده‌های بارگذاری‌شده', 'jaamstore' ),
				'initial' => 'show',
				'rules'   => array(
					'show'    => __( 'نمایش وضعیت با انتخاب', 'jaamstore' ),
					'disable' => __( 'غیرفعال', 'jaamstore' ),
					'hide'    => __( 'مخفی', 'jaamstore' ),
				),
			),
			'gallery' => array(
				'type'    => 'toggle',
				'initial' => true,
				'label'   => __( 'تغییر تصویر اصلی و بزرگ‌نمایی با تنوع', 'jaamstore' ),
			),
			'sku'     => array(
				'type'    => 'toggle',
				'initial' => true,
				'label'   => __( 'به‌روزرسانی شناسه کالا', 'jaamstore' ),
			),
			'summary' => array(
				'type'    => 'toggle',
				'initial' => true,
				'label'   => __( 'خلاصه انتخاب‌ها و راهنمای گزینه', 'jaamstore' ),
			),
			'clear'   => array(
				'type'    => 'toggle',
				'initial' => true,
				'label'   => __( 'لغو انتخاب با کلیک دوباره', 'jaamstore' ),
			),
			'rules'   => array(
				'type'  => 'rows',
				'label' => __( 'نوع نمایش هر ویژگی • اولین قانون منطبق اعمال می‌شود', 'jaamstore' ),
				'rules' => array(
					'attribute' => array(
						'type'    => 'select',
						'label'   => __( 'ویژگی سراسری ووکامرس', 'jaamstore' ),
						'initial' => 'local',
						'rules'   => array( 'local' => __( 'ویژگی اختصاصی محصول', 'jaamstore' ) ) + $attributes,
					),
					'title'     => array( 'label' => __( 'نام دقیق ویژگی اختصاصی (در حالت اختصاصی)', 'jaamstore' ) ),
					'kind'      => array(
						'type'    => 'select',
						'initial' => 'auto',
						'label'   => __( 'نوع نمایش', 'jaamstore' ),
						'rules'   => self::types(),
					),
				),
			),
		);
	}

	/** Register after WooCommerce creates attribute taxonomies. */
	public static function register(): void {
		add_action(
			'admin_init',
			static function () {
				if ( ! function_exists( 'wc_get_attribute_taxonomy_names' ) ) {
					return;
				}
				foreach ( wc_get_attribute_taxonomy_names() as $tax ) {
					self::bind( $tax );
				}
			}
		);
	}

	/** Attach classic form hooks for one registered product attribute. */
	public static function bind( string $tax ): void {
		add_action(
			$tax . '_add_form_fields',
			static function () use ( $tax ) {
							echo '<div class="form-field">';
							self::editor( $tax, 0 );
							echo '</div>';
			}
		);
					add_action(
						$tax . '_edit_form_fields',
						static function ( $term ) use ( $tax ) {
							echo '<tr class="form-field"><td colspan="2">';
							self::editor( $tax, $term->term_id );
							echo '</td></tr>';
						}
					);
		foreach ( array( 'created_', 'edited_' ) as $prefix ) {
			add_action(
				$prefix . $tax,
				static function ( $id ) use ( $tax, $prefix ) {
					self::save( $tax, $id, 'edited_' === $prefix );
				}
			);
		}
	}

	private static function editor( string $tax, int $id ): void {
		wp_nonce_field( 'jaam_swatch_' . $tax . '_' . $id, 'jaam_swatch_nonce', false );
		echo '<h3>' . esc_html__( 'نمونه رنگ و تصویر جم استور', 'jaamstore' ) . '</h3>';
		$raw = $id ? get_term_meta( $id, '_jaam_swatch', true ) : array();
		Fields::render( 'swatch', self::decoration(), Fields::clean( self::decoration(), is_array( $raw ) ? $raw : array() ) );
	}

	private static function save( string $tax, int $id, bool $edit ): void {
		$target = absint( $_POST['tag_ID'] ?? 0 );
		$nonce  = sanitize_text_field( wp_unslash( $_POST['jaam_swatch_nonce'] ?? '' ) );
		if ( ( $edit ? $id !== $target : 0 !== $target ) || ! wp_verify_nonce( $nonce, 'jaam_swatch_' . $tax . '_' . $target ) || ! current_user_can( 'edit_term', $id ) ) {
			return;
		}
		$json   = filter_var( wp_unslash( $_POST['jaam']['swatch'] ?? '' ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^\s*\{.*\}\s*$/suD' ) ) );
		$values = json_decode( (string) $json, true );
		if ( Fields::valid( self::decoration(), $values ) ) {
			update_term_meta( $id, '_jaam_swatch', wp_slash( Fields::clean( self::decoration(), $values ) ) );
		}
	}
}
