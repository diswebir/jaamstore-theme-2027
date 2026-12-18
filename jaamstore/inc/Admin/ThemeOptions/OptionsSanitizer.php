<?php
/**
 * سانیتایز تنظیمات قالب جم‌استور.
 *
 * پاک‌سازی ورودی فرم پنل و JSON درون‌ریزی؛ تفکیک‌شده از OptionsSchema (فاساد).
 *
 * @package JaamStore
 * @subpackage Admin\ThemeOptions
 */

declare( strict_types=1 );

namespace JaamStore\Admin\ThemeOptions;

use JaamStore\UI\Icons;

/**
 * Options sanitizer.
 */
final class OptionsSanitizer {

	/**
	 * Text.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function text( $value ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( function_exists( 'sanitize_text_field' ) ) {
			return sanitize_text_field( $value );
		}
		return trim( strip_tags( $value ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- مسیر جایگزین فقط وقتی sanitize_text_field در دسترس نیست.
	}

	/**
	 * Textarea.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function textarea( $value ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( function_exists( 'wp_kses_post' ) ) {
			return wp_kses_post( $value );
		}
		return trim( strip_tags( $value ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- مسیر جایگزین فقط وقتی wp_kses_post در دسترس نیست.
	}

	/** URL کامل یا مسیر داخلی (/shop?...)؛ رشته خالی مجاز است. */
	/**
	 * Url.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function url( $value ): string {
		$value = trim( is_scalar( $value ) ? (string) $value : '' );
		if ( '' === $value ) {
			return '';
		}
		// فاصله داخل URL (مثل پارامتر جستجوی فارسی) حذف نمی‌شود که URL بشکند؛ %20 می‌شود.
		$value = str_replace( ' ', '%20', $value );
		if ( function_exists( 'sanitize_url' ) ) {
			return sanitize_url( $value );
		}
		if ( function_exists( 'esc_url' ) ) {
			return esc_url( $value );
		}
		return str_replace( array( '"', "'", '<', '>', ' ' ), '', $value );
	}

	/**
	 * Key.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function key( $value ): string {
		$value = trim( is_scalar( $value ) ? (string) $value : '' );
		if ( function_exists( 'sanitize_key' ) ) {
			return sanitize_key( $value );
		}
		return strtolower( preg_replace( '/[^a-zA-Z0-9_\-]/', '', $value ) );
	}

	/** رشته امن از ورودی خام: آرایه/آبجکت هرگز cast نمی‌شود (هشدار Array to string). */
	/**
	 * Scalar string.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function scalar_string( $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Bool value.
	 *
	 * @param array<mixed> $input Input.
	 * @param string       $key Key.
	 * @param int          $default_value Default value.
	 * @param bool         $from_form From form.
	 * @return int
	 */
	private static function bool_value( array $input, string $key, int $default_value, bool $from_form ): int {
		if ( array_key_exists( $key, $input ) ) {
			$value = $input[ $key ];
			if ( is_bool( $value ) ) {
				return $value ? 1 : 0;
			}
			if ( is_array( $value ) || is_object( $value ) ) {
				// مقدار بدشکل (دستکاری POST) مثل غایب رفتار می‌کند.
				return $from_form ? 0 : $default_value;
			}
			if ( is_numeric( $value ) ) {
				return (int) $value ? 1 : 0;
			}
			return in_array( (string) $value, array( '1', 'true', 'on', 'yes' ), true ) ? 1 : 0;
		}
		return $from_form ? 0 : $default_value;
	}

	/**
	 * عدد صحیح با پشتیبانی از ارقام فارسی/عربی (۱۲ ← 12)؛ ورودی غیرعددی پیش‌فرض.
	 * قبلاً «۱۲» غیرعددی حساب می‌شد و بی‌صدا پیش‌فرض (یا ۰) می‌گرفت.
	 */
	/**
	 * Int value.
	 *
	 * @param mixed $value Value.
	 * @param int   $default_value Default value.
	 * @return int
	 */
	private static function int_value( $value, int $default_value = 0 ): int {
		if ( is_string( $value ) && function_exists( 'mb_strlen' ) ) {
			$value = \JaamStore\Catalog\Normalizer::latin_digits( $value );
		}
		return is_numeric( $value ) ? (int) $value : $default_value;
	}

	/** شناسه دیتابیس: هرگز منفی ذخیره نمی‌شود. */
	/**
	 * Id value.
	 *
	 * @param mixed $value Value.
	 * @return int
	 */
	private static function id_value( $value ): int {
		return max( 0, self::int_value( $value ) );
	}

	/** اعتبارسنجی مقدار تصویر ذخیره‌شده (store:/fallback:/رسانه/URL). */
	/**
	 * Sanitize image value.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function sanitize_image_value( $value ): string {
		if ( is_numeric( $value ) ) {
			$id = (int) $value;
			return $id > 0 ? (string) $id : '';
		}
		$value = trim( self::scalar_string( $value ) );
		if ( '' === $value ) {
			return '';
		}
		if ( 0 === strpos( $value, 'store:' ) ) {
			$slug = substr( $value, strlen( 'store:' ) );
			return '' !== StudioPresets::store_url( $slug ) ? 'store:' . $slug : '';
		}
		if ( 0 === strpos( $value, 'fallback:' ) ) {
			$file = substr( $value, strlen( 'fallback:' ) );
			return '' !== StudioPresets::fallback_url( $file ) ? 'fallback:' . $file : '';
		}
		if ( preg_match( '#^/#', $value ) || preg_match( '#^https?://#i', $value ) ) {
			return self::url( $value );
		}
		// اسلاگ استودیویی خام.
		if ( '' !== StudioPresets::store_url( $value ) ) {
			return 'store:' . $value;
		}
		return '';
	}

	/**
	 * Sanitize icon.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function sanitize_icon( $value ): string {
		$value = trim( self::scalar_string( $value ) );
		if ( '' === $value ) {
			return '';
		}
		$normalized = Icons::normalize_name( $value );
		return Icons::has( $normalized ) ? $normalized : '';
	}

	/** سقف ردیف هر تکرارگر (ایمپورت JSON یا POST دستکاری‌شده آپشن را باد نمی‌کند). */
	private const MAX_ROWS = 200;

	/** اجرای sanitize روی ردیف‌های تکرارگر و بازشماری آن‌ها. */
	/**
	 * Sanitize rows.
	 *
	 * @param mixed    $rows Rows.
	 * @param callable $row_sanitizer Row sanitizer.
	 * @return array<mixed>
	 */
	private static function sanitize_rows( $rows, callable $row_sanitizer ): array {
		if ( ! is_array( $rows ) ) {
			return array();
		}
		$out = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$clean = call_user_func( $row_sanitizer, $row );
			if ( null !== $clean ) {
				$out[] = $clean;
				if ( count( $out ) >= self::MAX_ROWS ) {
					break;
				}
			}
		}
		return $out;
	}

	/** ورودی اصلی sanitize یک تب. $from_form=true یعنی چک‌باکس غایب = خاموش. */
	/**
	 * Sanitize section.
	 *
	 * @param string       $section Section.
	 * @param array<mixed> $input Input.
	 * @param bool         $from_form From form.
	 * @return array<mixed>
	 */
	public static function sanitize_section( string $section, array $input, bool $from_form = true ): array {
		switch ( $section ) {
			case 'general':
				return self::sanitize_general( $input, $from_form );
			case 'contact':
				return self::sanitize_contact( $input );
			case 'header':
				return self::sanitize_header( $input, $from_form );
			case 'homepage':
				return self::sanitize_homepage( $input, $from_form );
			case 'shop':
				return self::sanitize_shop( $input );
			case 'orders':
				return self::sanitize_orders( $input );
			case 'tools':
				return array();
		}
		return array();
	}

	/** Sanitize کل ساختار (درون‌ریزی JSON). null اگر ورودی معتبر نباشد. */
	/**
	 * Sanitize all.
	 *
	 * @param mixed $input Input.
	 * @return array<mixed>|null
	 */
	public static function sanitize_all( $input ) {
		if ( ! is_array( $input ) ) {
			return null;
		}
		$out = array();
		foreach ( OptionsSchema::sections() as $section => $title ) {
			$out[ $section ] = isset( $input[ $section ] ) && is_array( $input[ $section ] )
				? self::sanitize_section( $section, $input[ $section ], false )
				: OptionsDefaults::defaults()[ $section ];
		}
		return $out;
	}

	/**
	 * Sanitize general.
	 *
	 * @param array<mixed> $input Input.
	 * @param bool         $from_form From form.
	 * @return array<mixed>
	 */
	private static function sanitize_general( array $input, bool $from_form ): array {
		$default = OptionsDefaults::defaults()['general'];
		// لوگو/فاوآیکون مقدار تصویرند (store:/fallback:/شناسه رسانه/URL) نه URL خام؛
		// شناسه رسانه لوگو از مقدار عددی مشتق می‌شود تا logo_id (مصرف در اسکیما) معنادار بماند.
		$logo    = isset( $input['logo_url'] ) ? self::sanitize_image_value( $input['logo_url'] ) : $default['logo_url'];
		$favicon = isset( $input['favicon_url'] ) ? self::sanitize_image_value( $input['favicon_url'] ) : $default['favicon_url'];
		$logo_id = is_numeric( $logo ) ? (int) $logo : ( '' === $logo && isset( $input['logo_id'] ) ? self::int_value( $input['logo_id'] ) : 0 );
		return array(
			'brand_name'           => isset( $input['brand_name'] ) ? self::text( $input['brand_name'] ) : $default['brand_name'],
			'logo_url'             => $logo,
			'logo_id'              => $logo_id,
			'favicon_url'          => $favicon,
			'footer_about'         => isset( $input['footer_about'] ) ? self::textarea( $input['footer_about'] ) : $default['footer_about'],
			'copyright_text'       => isset( $input['copyright_text'] ) ? self::text( $input['copyright_text'] ) : $default['copyright_text'],
			'back_to_top'          => self::bool_value( $input, 'back_to_top', (int) $default['back_to_top'], $from_form ),
			'catalog_note_enabled' => self::bool_value( $input, 'catalog_note_enabled', (int) $default['catalog_note_enabled'], $from_form ),
			'catalog_note_text'    => isset( $input['catalog_note_text'] ) ? self::text( $input['catalog_note_text'] ) : $default['catalog_note_text'],
		);
	}

	/**
	 * Sanitize contact.
	 *
	 * @param array<mixed> $input Input.
	 * @return array<mixed>
	 */
	private static function sanitize_contact( array $input ): array {
		$default = OptionsDefaults::defaults()['contact'];
		$email   = isset( $input['email'] ) ? trim( self::scalar_string( $input['email'] ) ) : $default['email'];
		if ( function_exists( 'sanitize_email' ) ) {
			$email = sanitize_email( $email );
		}
		return array(
			'mobile'           => isset( $input['mobile'] ) ? self::text( $input['mobile'] ) : $default['mobile'],
			'phone'            => isset( $input['phone'] ) ? self::text( $input['phone'] ) : $default['phone'],
			'email'            => $email,
			'address'          => isset( $input['address'] ) ? self::textarea( $input['address'] ) : $default['address'],
			'postal_code'      => isset( $input['postal_code'] ) ? self::text( $input['postal_code'] ) : $default['postal_code'],
			'maps_url'         => isset( $input['maps_url'] ) ? self::url( $input['maps_url'] ) : $default['maps_url'],
			'social_instagram' => isset( $input['social_instagram'] ) ? self::url( $input['social_instagram'] ) : $default['social_instagram'],
			'social_telegram'  => isset( $input['social_telegram'] ) ? self::url( $input['social_telegram'] ) : $default['social_telegram'],
			'social_whatsapp'  => isset( $input['social_whatsapp'] ) ? self::url( $input['social_whatsapp'] ) : $default['social_whatsapp'],
			'social_eita'      => isset( $input['social_eita'] ) ? self::url( $input['social_eita'] ) : $default['social_eita'],
			'social_rubika'    => isset( $input['social_rubika'] ) ? self::url( $input['social_rubika'] ) : $default['social_rubika'],
		);
	}

	/**
	 * Sanitize header.
	 *
	 * @param array<mixed> $input Input.
	 * @param bool         $from_form From form.
	 * @return array<mixed>
	 */
	private static function sanitize_header( array $input, bool $from_form ): array {
		$default = OptionsDefaults::defaults()['header'];

		$suggestions = isset( $input['search_suggestions'] )
			? self::sanitize_rows(
				$input['search_suggestions'],
				static function ( array $row ): array {
					return array(
						'label' => isset( $row['label'] ) ? self::text( $row['label'] ) : '',
						'query' => isset( $row['query'] ) ? self::text( $row['query'] ) : '',
						'url'   => isset( $row['url'] ) ? self::url( $row['url'] ) : '',
					);
				}
			)
			: $default['search_suggestions'];
		$suggestions = array_values(
			array_filter(
				$suggestions,
				static function ( array $row ): bool {
					return '' !== $row['label'] || '' !== $row['query'];
				}
			)
		);

		$desktop_bar = isset( $input['desktop_bar_items'] )
			? self::sanitize_rows(
				$input['desktop_bar_items'],
				static function ( array $row ) use ( $from_form ): array {
					return array(
						'label'   => isset( $row['label'] ) ? self::text( $row['label'] ) : '',
						'url'     => isset( $row['url'] ) ? self::url( $row['url'] ) : '',
						'enabled' => self::bool_value( $row, 'enabled', 1, $from_form ),
					);
				}
			)
			: $default['desktop_bar_items'];
		// ردیف کاملاً خالی (افزوده‌شده و رها‌شده در UI) ذخیره نمی‌شود.
		$desktop_bar = array_values(
			array_filter(
				$desktop_bar,
				static function ( array $row ): bool {
					return '' !== $row['label'] || '' !== $row['url'];
				}
			)
		);

		$megamenu = isset( $input['megamenu'] )
			? self::sanitize_rows(
				$input['megamenu'],
				static function ( array $row ) use ( $from_form ): array {
					$columns     = isset( $row['columns'] )
					? self::sanitize_rows(
						$row['columns'],
						static function ( array $column ): array {
							$links = isset( $column['links'] )
								? self::sanitize_rows(
									$column['links'],
									static function ( array $link_row ): array {
										return array(
											'label' => isset( $link_row['label'] ) ? self::text( $link_row['label'] ) : '',
											'url'   => isset( $link_row['url'] ) ? self::url( $link_row['url'] ) : '',
										);
									}
								)
								: array();
							$links = array_values(
								array_filter(
									$links,
									static function ( array $l ): bool {
										return '' !== $l['label'] || '' !== $l['url'];
									}
								)
							);
							return array(
								'title' => isset( $column['title'] ) ? self::text( $column['title'] ) : '',
								'links' => $links,
							);
						}
					)
					: array();
					$columns     = array_values(
						array_filter(
							$columns,
							static function ( array $c ): bool {
								return '' !== $c['title'] || array() !== $c['links'];
							}
						)
					);
					$promo_in    = isset( $row['promo'] ) && is_array( $row['promo'] ) ? $row['promo'] : array();
					$promo_style = isset( $promo_in['style'] ) ? self::key( $promo_in['style'] ) : '';
					if ( ! in_array( $promo_style, array( 'promo-phones', 'promo-gear', 'promo-mac', 'promo-used', 'promo-journal' ), true ) ) {
						$promo_style = 'promo-phones';
					}
					$mode = isset( $row['mode'] ) ? self::key( $row['mode'] ) : 'auto';
					return array(
						'enabled'          => self::bool_value( $row, 'enabled', 1, $from_form ),
						'title'            => isset( $row['title'] ) ? self::text( $row['title'] ) : '',
						'icon'             => isset( $row['icon'] ) ? self::sanitize_icon( $row['icon'] ) : '',
						'href'             => isset( $row['href'] ) ? self::url( $row['href'] ) : '',
						'mode'             => 'manual' === $mode ? 'manual' : 'auto',
						'auto_category_id' => isset( $row['auto_category_id'] ) ? self::id_value( $row['auto_category_id'] ) : 0,
						'columns'          => $columns,
						'promo'            => array(
							'label' => isset( $promo_in['label'] ) ? self::text( $promo_in['label'] ) : '',
							'title' => isset( $promo_in['title'] ) ? self::text( $promo_in['title'] ) : '',
							'image' => isset( $promo_in['image'] ) ? self::sanitize_image_value( $promo_in['image'] ) : '',
							'style' => $promo_style,
							'href'  => isset( $promo_in['href'] ) ? self::url( $promo_in['href'] ) : '',
						),
					);
				}
			)
			: $default['megamenu'];
		// گروه کاملاً خالی (بدون عنوان/ستون/پرومو) رندر نمی‌شود و ذخیره هم نمی‌شود.
		$megamenu = array_values(
			array_filter(
				$megamenu,
				static function ( array $g ): bool {
					$promo = isset( $g['promo'] ) && is_array( $g['promo'] ) ? $g['promo'] : array();
					return '' !== ( $g['title'] ?? '' )
					|| array() !== ( $g['columns'] ?? array() )
					|| '' !== ( $promo['title'] ?? '' )
					|| '' !== ( $promo['image'] ?? '' )
					|| '' !== ( $promo['label'] ?? '' );
				}
			)
		);

		return array(
			'search_placeholder' => isset( $input['search_placeholder'] ) ? self::text( $input['search_placeholder'] ) : $default['search_placeholder'],
			'search_suggestions' => $suggestions,
			'desktop_bar_items'  => $desktop_bar,
			'megamenu'           => $megamenu,
		);
	}

	/**
	 * Sanitize rail.
	 *
	 * @param array<mixed> $input Input.
	 * @param array<mixed> $default_value Default value.
	 * @param bool         $from_form From form.
	 * @return array<mixed>
	 */
	private static function sanitize_rail( array $input, array $default_value, bool $from_form ): array {
		$source = isset( $input['source'] ) ? self::key( $input['source'] ) : (string) $default_value['source'];
		if ( ! in_array( $source, array( 'manual', 'featured', 'sale', 'latest_category' ), true ) ) {
			$source = 'featured';
		}
		$manual_ids = array();
		if ( isset( $input['manual_ids'] ) && is_array( $input['manual_ids'] ) ) {
			$seen_ids = array();
			foreach ( $input['manual_ids'] as $row ) {
				$id = 0;
				if ( is_array( $row ) && isset( $row['product_id'] ) ) {
					$id = self::id_value( $row['product_id'] );
				} elseif ( is_numeric( $row ) ) {
					$id = (int) $row;
				}
				// dedupe با حفظ ترتیب + سقف ۲۰۰ (واردسازی JSON عظیم دیتابیس را باد نمی‌کند).
				if ( $id > 0 && ! isset( $seen_ids[ $id ] ) ) {
					$seen_ids[ $id ] = true;
					$manual_ids[]    = $id;
					if ( count( $manual_ids ) >= 200 ) {
						break;
					}
				}
			}
		} elseif ( isset( $default_value['manual_ids'] ) ) {
			$manual_ids = array_map( 'intval', (array) $default_value['manual_ids'] );
		}
		$count = isset( $input['count'] ) ? self::int_value( $input['count'], (int) $default_value['count'] ) : (int) $default_value['count'];
		if ( $count < 1 ) {
			$count = 1;
		}
		if ( $count > 50 ) {
			$count = 50;
		}
		return array(
			'enabled'     => self::bool_value( $input, 'enabled', isset( $default_value['enabled'] ) ? (int) $default_value['enabled'] : 1, $from_form ),
			'title'       => isset( $input['title'] ) ? self::text( $input['title'] ) : (string) $default_value['title'],
			'icon'        => isset( $input['icon'] ) ? self::sanitize_icon( $input['icon'] ) : self::sanitize_icon( $default_value['icon'] ?? '' ),
			'url'         => isset( $input['url'] ) ? self::url( $input['url'] ) : (string) $default_value['url'],
			'count'       => $count,
			'source'      => $source,
			'category_id' => isset( $input['category_id'] ) ? self::id_value( $input['category_id'] ) : (int) $default_value['category_id'],
			'manual_ids'  => $manual_ids,
		);
	}

	/**
	 * Sanitize homepage.
	 *
	 * @param array<mixed> $input Input.
	 * @param bool         $from_form From form.
	 * @return array<mixed>
	 */
	private static function sanitize_homepage( array $input, bool $from_form ): array {
		$default = OptionsDefaults::defaults()['homepage'];

		$sections_order = isset( $input['sections_order'] )
			? self::sanitize_rows(
				$input['sections_order'],
				static function ( array $row ) use ( $from_form ): array {
					return array(
						'key'     => isset( $row['key'] ) ? self::key( $row['key'] ) : '',
						'label'   => isset( $row['label'] ) ? self::text( $row['label'] ) : '',
						'enabled' => self::bool_value( $row, 'enabled', 1, $from_form ),
					);
				}
			)
			: $default['sections_order'];
		// فقط کلیدهای شناخته‌شده، بدون تکرار؛ بخش جاافتاده با پیش‌فرض به انتها اضافه می‌شود.
		$known_sections = array();
		foreach ( $default['sections_order'] as $default_section ) {
			$known_sections[ $default_section['key'] ] = $default_section;
		}
		$clean_sections = array();
		$seen_sections  = array();
		foreach ( $sections_order as $section_row ) {
			$skey = $section_row['key'];
			if ( ! isset( $known_sections[ $skey ] ) || isset( $seen_sections[ $skey ] ) ) {
				continue;
			}
			$seen_sections[ $skey ] = true;
			if ( '' === $section_row['label'] ) {
				$section_row['label'] = $known_sections[ $skey ]['label'];
			}
			$clean_sections[] = $section_row;
		}
		foreach ( $known_sections as $skey => $default_section ) {
			if ( ! isset( $seen_sections[ $skey ] ) ) {
				// بخش جاافتاده: در درون‌ریزی JSON با پیش‌فرض فعال برمی‌گردد؛ اما در فرم
				// یعنی ادمین ردیف را حذف کرده — خاموش اضافه می‌شود تا حذف در UI بی‌اثر نشود.
				if ( $from_form ) {
					$default_section['enabled'] = 0;
				}
				$clean_sections[] = $default_section;
			}
		}
		$sections_order = $clean_sections;

		$slides = isset( $input['slides'] )
			? self::sanitize_rows(
				$input['slides'],
				static function ( array $row ): array {
					return array(
						'title'       => isset( $row['title'] ) ? self::text( $row['title'] ) : '',
						'subtitle'    => isset( $row['subtitle'] ) ? self::text( $row['subtitle'] ) : '',
						'button_text' => isset( $row['button_text'] ) ? self::text( $row['button_text'] ) : '',
						'url'         => isset( $row['url'] ) ? self::url( $row['url'] ) : '',
						'icon'        => isset( $row['icon'] ) ? self::sanitize_icon( $row['icon'] ) : '',
						'image'       => isset( $row['image'] ) ? self::sanitize_image_value( $row['image'] ) : '',
						'background'  => isset( $row['background'] ) ? self::text( $row['background'] ) : '',
						'alt'         => isset( $row['alt'] ) ? self::text( $row['alt'] ) : '',
					);
				}
			)
			: $default['slides'];
		$slides = array_values(
			array_filter(
				$slides,
				static function ( array $s ): bool {
					return '' !== $s['title'] || '' !== $s['subtitle'] || '' !== $s['image'] || '' !== $s['button_text'] || '' !== $s['url'];
				}
			)
		);

		$banner       = static function ( $row, array $fallback ): array {
			if ( ! is_array( $row ) ) {
				return $fallback;
			}
			return array(
				'title'        => isset( $row['title'] ) ? self::text( $row['title'] ) : $fallback['title'],
				'mobile_label' => isset( $row['mobile_label'] ) ? self::text( $row['mobile_label'] ) : $fallback['mobile_label'],
				'image'        => isset( $row['image'] ) ? self::sanitize_image_value( $row['image'] ) : $fallback['image'],
				'url'          => isset( $row['url'] ) ? self::url( $row['url'] ) : $fallback['url'],
				'background'   => isset( $row['background'] ) ? self::text( $row['background'] ) : $fallback['background'],
			);
		};
		$side_in      = isset( $input['side_banners'] ) && is_array( $input['side_banners'] ) ? $input['side_banners'] : array();
		$side_banners = array(
			'top'    => $banner( isset( $side_in['top'] ) ? $side_in['top'] : null, $default['side_banners']['top'] ),
			'bottom' => $banner( isset( $side_in['bottom'] ) ? $side_in['bottom'] : null, $default['side_banners']['bottom'] ),
		);

		$cat_in    = isset( $input['category_row'] ) && is_array( $input['category_row'] ) ? $input['category_row'] : array();
		$cat_items = isset( $cat_in['items'] )
			? self::sanitize_rows(
				$cat_in['items'],
				static function ( array $row ) use ( $from_form ): array {
					$style       = isset( $row['style'] ) ? self::key( $row['style'] ) : '';
					$allowed_orb = array( 'orange', 'air', 'graphite', 'buds', 'speaker', 'battery', 'plug', 'blue' );
					return array(
						'label' => isset( $row['label'] ) ? self::text( $row['label'] ) : '',
						'url'   => isset( $row['url'] ) ? self::url( $row['url'] ) : '',
						'image' => isset( $row['image'] ) ? self::sanitize_image_value( $row['image'] ) : '',
						'style' => in_array( $style, $allowed_orb, true ) ? $style : 'orange',
						'cord'  => self::bool_value( $row, 'cord', 0, $from_form ),
					);
				}
			)
			: $default['category_row']['items'];
		$cat_items = array_values(
			array_filter(
				$cat_items,
				static function ( array $r ): bool {
					return '' !== $r['label'] || '' !== $r['url'] || '' !== $r['image'];
				}
			)
		);

		$rail1_in = isset( $input['rail1'] ) && is_array( $input['rail1'] ) ? $input['rail1'] : $default['rail1'];
		$rail2_in = isset( $input['rail2'] ) && is_array( $input['rail2'] ) ? $input['rail2'] : $default['rail2'];

		$dec_in     = isset( $input['decision'] ) && is_array( $input['decision'] ) ? $input['decision'] : array();
		$compare_in = isset( $dec_in['compare'] ) && is_array( $dec_in['compare'] ) ? $dec_in['compare'] : $default['decision']['compare'];
		$price_in   = isset( $dec_in['price'] ) && is_array( $dec_in['price'] ) ? $dec_in['price'] : $default['decision']['price'];

		$brands_in    = isset( $input['brands'] ) && is_array( $input['brands'] ) ? $input['brands'] : $default['brands'];
		$brands_items = isset( $brands_in['items'] )
			? self::sanitize_rows(
				$brands_in['items'],
				static function ( array $row ): array {
					return array(
						'label'       => isset( $row['label'] ) ? self::text( $row['label'] ) : '',
						'url'         => isset( $row['url'] ) ? self::url( $row['url'] ) : '',
						'category_id' => isset( $row['category_id'] ) ? self::id_value( $row['category_id'] ) : 0,
					);
				}
			)
			: $default['brands']['items'];
		$brands_items = array_values(
			array_filter(
				$brands_items,
				static function ( array $r ): bool {
					return '' !== $r['label'] || '' !== $r['url'] || $r['category_id'] > 0;
				}
			)
		);

		$mag_in    = isset( $input['magazine'] ) && is_array( $input['magazine'] ) ? $input['magazine'] : $default['magazine'];
		$mag_count = isset( $mag_in['count'] ) ? self::int_value( $mag_in['count'], (int) $default['magazine']['count'] ) : (int) $default['magazine']['count'];
		if ( $mag_count < 1 ) {
			$mag_count = 1;
		}
		if ( $mag_count > 12 ) {
			$mag_count = 12;
		}

		$benefits = isset( $input['benefits'] )
			? self::sanitize_rows(
				$input['benefits'],
				static function ( array $row ): array {
					return array(
						'icon'  => isset( $row['icon'] ) ? self::sanitize_icon( $row['icon'] ) : '',
						'title' => isset( $row['title'] ) ? self::text( $row['title'] ) : '',
						'text'  => isset( $row['text'] ) ? self::text( $row['text'] ) : '',
						'url'   => isset( $row['url'] ) ? self::url( $row['url'] ) : '',
					);
				}
			)
			: $default['benefits'];
		$benefits = array_values(
			array_filter(
				$benefits,
				static function ( array $r ): bool {
					return '' !== $r['title'] || '' !== $r['text'] || '' !== $r['icon'] || '' !== $r['url'];
				}
			)
		);

		return array(
			'sections_order' => $sections_order,
			'slides'         => $slides,
			'side_banners'   => $side_banners,
			'category_row'   => array(
				'enabled' => self::bool_value( $cat_in, 'enabled', 1, $from_form ),
				'mode'    => isset( $cat_in['mode'] ) && 'manual' === self::key( $cat_in['mode'] ) ? 'manual' : 'auto',
				'items'   => $cat_items,
			),
			'rail1'          => self::sanitize_rail( $rail1_in, $default['rail1'], $from_form ),
			'decision'       => array(
				'enabled' => self::bool_value( $dec_in, 'enabled', 1, $from_form ),
				'compare' => array(
					'title'     => isset( $compare_in['title'] ) ? self::text( $compare_in['title'] ) : $default['decision']['compare']['title'],
					'text'      => isset( $compare_in['text'] ) ? self::text( $compare_in['text'] ) : $default['decision']['compare']['text'],
					'link_text' => isset( $compare_in['link_text'] ) ? self::text( $compare_in['link_text'] ) : $default['decision']['compare']['link_text'],
					'image1'    => isset( $compare_in['image1'] ) ? self::sanitize_image_value( $compare_in['image1'] ) : $default['decision']['compare']['image1'],
					'image2'    => isset( $compare_in['image2'] ) ? self::sanitize_image_value( $compare_in['image2'] ) : $default['decision']['compare']['image2'],
					'url'       => isset( $compare_in['url'] ) ? self::url( $compare_in['url'] ) : $default['decision']['compare']['url'],
				),
				'price'   => array(
					'title'     => isset( $price_in['title'] ) ? self::text( $price_in['title'] ) : $default['decision']['price']['title'],
					'text'      => isset( $price_in['text'] ) ? self::text( $price_in['text'] ) : $default['decision']['price']['text'],
					'link_text' => isset( $price_in['link_text'] ) ? self::text( $price_in['link_text'] ) : $default['decision']['price']['link_text'],
					'image'     => isset( $price_in['image'] ) ? self::sanitize_image_value( $price_in['image'] ) : $default['decision']['price']['image'],
					'url'       => isset( $price_in['url'] ) ? self::url( $price_in['url'] ) : $default['decision']['price']['url'],
				),
			),
			'brands'         => array(
				'enabled'            => self::bool_value( $brands_in, 'enabled', 1, $from_form ),
				'title'              => isset( $brands_in['title'] ) ? self::text( $brands_in['title'] ) : $default['brands']['title'],
				'url'                => isset( $brands_in['url'] ) ? self::url( $brands_in['url'] ) : $default['brands']['url'],
				'mode'               => isset( $brands_in['mode'] ) && 'manual' === self::key( $brands_in['mode'] ) ? 'manual' : 'auto',
				'parent_category_id' => isset( $brands_in['parent_category_id'] ) ? self::id_value( $brands_in['parent_category_id'] ) : 0,
				'items'              => $brands_items,
			),
			'rail2'          => self::sanitize_rail( $rail2_in, $default['rail2'], $from_form ),
			'magazine'       => array(
				'enabled'     => self::bool_value( $mag_in, 'enabled', 1, $from_form ),
				'title'       => isset( $mag_in['title'] ) ? self::text( $mag_in['title'] ) : $default['magazine']['title'],
				'count'       => $mag_count,
				'category_id' => isset( $mag_in['category_id'] ) ? self::id_value( $mag_in['category_id'] ) : 0,
				'url'         => isset( $mag_in['url'] ) ? self::url( $mag_in['url'] ) : $default['magazine']['url'],
			),
			'benefits'       => $benefits,
		);
	}

	/**
	 * Sanitize shop.
	 *
	 * @param array<mixed> $input Input.
	 * @return array<mixed>
	 */
	private static function sanitize_shop( array $input ): array {
		$default   = OptionsDefaults::defaults()['shop'];
		$map_in    = isset( $input['attribute_map'] ) && is_array( $input['attribute_map'] ) ? $input['attribute_map'] : array();
		$map_field = static function ( string $field ) use ( $map_in, $default ): string {
			if ( ! isset( $map_in[ $field ] ) ) {
				return (string) $default['attribute_map'][ $field ];
			}
			$value = trim( self::scalar_string( $map_in[ $field ] ) );
			if ( '' === $value ) {
				return '';
			}
			// نگاشت می‌تواند نامک تاکسونومی (pa_brand) یا نام نمایشی فارسی ویژگی باشد؛
			// هر دو با sanitize_text_field نگه داشته می‌شوند تا AttributeMapper تطبیق دهد.
			return self::text( $value );
		};

		$spec_groups = isset( $input['spec_groups'] )
			? self::sanitize_rows(
				$input['spec_groups'],
				static function ( array $row ): array {
					$keys     = array();
					$raw_keys = '';
					if ( isset( $row['keys_text'] ) ) {
						$raw_keys = self::scalar_string( $row['keys_text'] );
					} elseif ( isset( $row['keys'] ) && is_array( $row['keys'] ) ) {
						$raw_keys = implode( "\n", array_map( static fn( $k ) => self::scalar_string( $k ), $row['keys'] ) );
					} elseif ( isset( $row['keys'] ) ) {
						$raw_keys = self::scalar_string( $row['keys'] );
					}
					$split = preg_split( '/[\r\n،,]+/u', $raw_keys );
					foreach ( false === $split ? array() : $split as $key ) {
						// کلید مشخصات متن ساده است؛ HTML خام هرگز وارد آپشن نمی‌شود.
						$key = self::text( $key );
						if ( '' !== $key ) {
							$keys[] = $key;
						}
					}
					return array(
						'name' => isset( $row['name'] ) ? self::text( $row['name'] ) : '',
						'keys' => $keys,
					);
				}
			)
			: $default['spec_groups'];
		$spec_groups = array_values(
			array_filter(
				$spec_groups,
				static function ( array $group ): bool {
					return '' !== $group['name'];
				}
			)
		);
		// کلید مشخصه فقط در اولین گروهی می‌ماند که آمده است (داخل گروه و بین گروه‌ها)
		// تا AttributeMapper مشخصه را در دو گروه تکرار نکند.
		$seen_spec_keys = array();
		foreach ( $spec_groups as $gi => $group ) {
			$clean_keys = array();
			foreach ( $group['keys'] as $spec_key ) {
				if ( isset( $seen_spec_keys[ $spec_key ] ) ) {
					continue;
				}
				$seen_spec_keys[ $spec_key ] = true;
				$clean_keys[]                = $spec_key;
			}
			$spec_groups[ $gi ]['keys'] = $clean_keys;
		}

		$daily_in = isset( $input['daily_price'] ) && is_array( $input['daily_price'] ) ? $input['daily_price'] : array();
		$per_page = isset( $daily_in['per_page'] ) ? self::int_value( $daily_in['per_page'], 100 ) : 100;
		if ( $per_page < 1 ) {
			$per_page = 1;
		}
		if ( $per_page > 500 ) {
			$per_page = 500;
		}

		return array(
			'attribute_map' => array(
				'brand'   => $map_field( 'brand' ),
				'storage' => $map_field( 'storage' ),
				'ram'     => $map_field( 'ram' ),
				'color'   => $map_field( 'color' ),
			),
			'spec_groups'   => $spec_groups,
			'daily_price'   => array(
				'category_id' => isset( $daily_in['category_id'] ) ? self::id_value( $daily_in['category_id'] ) : 0,
				'per_page'    => $per_page,
				'banner_text' => isset( $daily_in['banner_text'] ) ? self::text( $daily_in['banner_text'] ) : '',
			),
		);
	}

	/* ---------------- برون‌ریزی / درون‌ریزی ---------------- */
	/**
	 * Sanitize orders.
	 *
	 * @param array<mixed> $input Input.
	 * @return array<mixed>
	 */
	private static function sanitize_orders( array $input ): array {
		$default = OptionsDefaults::defaults()['orders'];
		$mode    = isset( $input['mode'] ) ? self::key( $input['mode'] ) : (string) $default['mode'];
		return array(
			'mode'                 => 'online' === $mode ? 'online' : 'request',
			'buy_box_note'         => isset( $input['buy_box_note'] ) ? self::text( $input['buy_box_note'] ) : $default['buy_box_note'],
			'shipping_note'        => isset( $input['shipping_note'] ) ? self::text( $input['shipping_note'] ) : $default['shipping_note'],
			'checkout_notice_text' => isset( $input['checkout_notice_text'] ) ? self::textarea( $input['checkout_notice_text'] ) : $default['checkout_notice_text'],
			'success_message'      => isset( $input['success_message'] ) ? self::textarea( $input['success_message'] ) : $default['success_message'],
			'main_store_url'       => isset( $input['main_store_url'] ) ? self::url( $input['main_store_url'] ) : $default['main_store_url'],
		);
	}

	/**
	 * Export json.
	 *
	 * @return string
	 */
	public static function export_json(): string {
		$json = wp_json_encode( OptionsStorage::get_options(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
		return false === $json ? '{}' : $json;
	}

	/** درون‌ریزی: خروجی sanitize_all یا null اگر JSON معتبر نباشد. */
	/**
	 * Sanitize import.
	 *
	 * @param string $json Json.
	 * @return array<mixed>|null
	 */
	public static function sanitize_import( string $json ) {
		// سقف اندازه ورودی: JSON تنظیمات واقعی کمتر از چند ده کیلوبایت است.
		if ( strlen( $json ) > 1048576 ) {
			return null;
		}
		$decoded = json_decode( $json, true );
		if ( ! is_array( $decoded ) ) {
			return null;
		}
		if ( self::import_exceeds_limits( $decoded ) ) {
			return null;
		}
		return self::sanitize_all( $decoded );
	}

	/** سقف عمق (۲۴) و تعداد گره (۲۰۰۰۰) برای JSON درون‌ریزی — ورودی واقعی بسیار کوچک‌تر است. */
	/**
	 * Import exceeds limits.
	 *
	 * @param array<mixed> $value Value.
	 * @return bool
	 */
	private static function import_exceeds_limits( array $value ): bool {
		$stack = array( array( $value, 1 ) );
		$nodes = 0;
		while ( $stack ) {
			list( $node, $depth ) = array_pop( $stack );
			if ( $depth > 24 ) {
				return true;
			}
			if ( ++$nodes > 20000 ) {
				return true;
			}
			if ( is_array( $node ) ) {
				foreach ( $node as $child ) {
					if ( is_array( $child ) ) {
						$stack[] = array( $child, $depth + 1 );
					}
				}
			}
		}
		return false;
	}
}
