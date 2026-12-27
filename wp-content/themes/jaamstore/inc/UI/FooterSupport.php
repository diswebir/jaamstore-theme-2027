<?php
declare(strict_types=1);
namespace JaamStore\UI;

use JaamStore\Catalog\Normalizer;
use JaamStore\Meta;

/** Build configuration, formatting and view data for the five footer support layouts. */
final class FooterSupport {

	/**
	 * Map supported footer support design keys to translated admin labels.
	 *
	 * @return array<string,string>
	 */
	public static function styles(): array {
		return array(
			'minimal'   => __( 'طرح ۱ — مینیمال تمیز + ردیف دکمه‌های گرد شبکه‌ها', 'jaamstore' ),
			'card'      => __( 'طرح ۲ — کارت پشتیبانی + شبکه‌های ۲×۲ با آیکون رنگی', 'jaamstore' ),
			'contrast'  => __( 'طرح ۳ — دکمه تماس پرکنتراست + چیپ‌های جمع‌وجور', 'jaamstore' ),
			'editorial' => __( 'طرح ۴ — فهرست ادیتوریال بی‌کادر + آیدی شبکه‌ها', 'jaamstore' ),
			'dock'      => __( 'طرح ۵ — کپسولی مدرن + ساعات کاری + کپی + داک شبکه‌ها', 'jaamstore' ),
		);
	}

	/**
	 * Return social channel metadata and per-style fallback labels.
	 *
	 * @return array<string,array{slug:string,icon:string,full:string,card:string,chip:string,editorial:string,dock:string}>
	 */
	private static function social_defs(): array {
		return array(
			'instagram' => array(
				'slug'      => 'ig',
				'icon'      => 'instagram',
				'full'      => __( 'اینستاگرام جم استور', 'jaamstore' ),
				'card'      => __( 'اینستاگرام', 'jaamstore' ),
				'chip'      => __( 'اینستاگرام', 'jaamstore' ),
				'editorial' => __( 'اینستاگرام', 'jaamstore' ),
				'dock'      => __( 'اینستا', 'jaamstore' ),
			),
			'bale'      => array(
				'slug'      => 'bale',
				'icon'      => 'bale',
				'full'      => __( 'پیام‌رسان بله جم استور', 'jaamstore' ),
				'card'      => __( 'پیام‌رسان بله', 'jaamstore' ),
				'chip'      => __( 'بله', 'jaamstore' ),
				'editorial' => __( 'بله', 'jaamstore' ),
				'dock'      => __( 'بله', 'jaamstore' ),
			),
			'telegram'  => array(
				'slug'      => 'tg',
				'icon'      => 'telegram',
				'full'      => __( 'تلگرام جم استور', 'jaamstore' ),
				'card'      => __( 'تلگرام', 'jaamstore' ),
				'chip'      => __( 'تلگرام', 'jaamstore' ),
				'editorial' => __( 'تلگرام', 'jaamstore' ),
				'dock'      => __( 'تلگرام', 'jaamstore' ),
			),
			'whatsapp'  => array(
				'slug'      => 'wa',
				'icon'      => 'whatsapp',
				'full'      => __( 'واتساپ پشتیبانی', 'jaamstore' ),
				'card'      => __( 'واتساپ', 'jaamstore' ),
				'chip'      => __( 'واتساپ', 'jaamstore' ),
				'editorial' => __( 'واتساپ', 'jaamstore' ),
				'dock'      => __( 'واتساپ', 'jaamstore' ),
			),
			'eitaa'     => array(
				'slug'      => 'eitaa',
				'icon'      => 'eitaa',
				'full'      => __( 'ایتا جم استور', 'jaamstore' ),
				'card'      => __( 'ایتا', 'jaamstore' ),
				'chip'      => __( 'ایتا', 'jaamstore' ),
				'editorial' => __( 'ایتا', 'jaamstore' ),
				'dock'      => __( 'ایتا', 'jaamstore' ),
			),
			'rubika'    => array(
				'slug'      => 'rubika',
				'icon'      => 'rubika',
				'full'      => __( 'روبیکا جم استور', 'jaamstore' ),
				'card'      => __( 'روبیکا', 'jaamstore' ),
				'chip'      => __( 'روبیکا', 'jaamstore' ),
				'editorial' => __( 'روبیکا', 'jaamstore' ),
				'dock'      => __( 'روبیکا', 'jaamstore' ),
			),
		);
	}

	/**
	 * Define editor controls for the footer_support group under the contact tab.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function schema_fields(): array {
		return array(
			'style'           => array(
				'label'   => __( 'طرح نمایشی ستون پشتیبانی فوتر', 'jaamstore' ),
				'type'    => 'select',
				'initial' => 'minimal',
				'rules'   => self::styles(),
			),
			'heading'         => array(
				'label'   => __( 'عنوان ستون (خالی = از متن‌های فروشگاه)', 'jaamstore' ),
				'type'    => 'text',
				'initial' => '',
			),
			'show_mobile'     => array(
				'label'   => __( 'نمایش موبایل مشاوره', 'jaamstore' ),
				'type'    => 'toggle',
				'initial' => true,
			),
			'show_phone'      => array(
				'label'   => __( 'نمایش تلفن دفتر فروش', 'jaamstore' ),
				'type'    => 'toggle',
				'initial' => true,
			),
			'show_phone_alt'  => array(
				'label'   => __( 'نمایش تلفن پشتیبانی دوم', 'jaamstore' ),
				'type'    => 'toggle',
				'initial' => false,
			),
			'show_email'      => array(
				'label'   => __( 'نمایش ایمیل', 'jaamstore' ),
				'type'    => 'toggle',
				'initial' => true,
			),
			'show_address'    => array(
				'label'   => __( 'نمایش نشانی فروشگاه', 'jaamstore' ),
				'type'    => 'toggle',
				'initial' => true,
			),
			'show_hours'      => array(
				'label'   => __( 'نمایش ساعات کاری (طرح ۵)', 'jaamstore' ),
				'type'    => 'toggle',
				'initial' => true,
			),
			'show_copy'       => array(
				'label'   => __( 'نمایش دکمه کپی سریع (طرح ۵)', 'jaamstore' ),
				'type'    => 'toggle',
				'initial' => true,
			),
			'show_socials'    => array(
				'label'   => __( 'نمایش شبکه‌های اجتماعی و پیام‌رسان‌ها', 'jaamstore' ),
				'type'    => 'toggle',
				'initial' => true,
			),
			'show_map'        => array(
				'label'   => __( 'نمایش لینک مسیریابی نقشه', 'jaamstore' ),
				'type'    => 'toggle',
				'initial' => false,
			),
			'format_digits'   => array(
				'label'   => __( 'نمایش فارسی و فاصله‌گذاری شماره‌ها', 'jaamstore' ),
				'type'    => 'toggle',
				'initial' => true,
			),
			'mobile_label'    => array(
				'label'   => __( 'برچسب موبایل مشاوره (خالی = پیش‌فرض هر طرح)', 'jaamstore' ),
				'type'    => 'text',
				'initial' => '',
			),
			'phone_label'     => array(
				'label'   => __( 'برچسب تلفن دفتر فروش (خالی = پیش‌فرض هر طرح)', 'jaamstore' ),
				'type'    => 'text',
				'initial' => '',
			),
			'phone_alt_label' => array(
				'label'   => __( 'برچسب تلفن پشتیبانی دوم (خالی = پشتیبانی دوم)', 'jaamstore' ),
				'type'    => 'text',
				'initial' => '',
			),
			'email_label'     => array(
				'label'   => __( 'برچسب ایمیل (خالی = ایمیل)', 'jaamstore' ),
				'type'    => 'text',
				'initial' => '',
			),
			'address_label'   => array(
				'label'   => __( 'برچسب نشانی فروشگاه (خالی = نشانی)', 'jaamstore' ),
				'type'    => 'text',
				'initial' => '',
			),
			'hours_text'      => array(
				'label'   => __( 'متن کوتاه ساعات کاری در طرح ۵ (خالی = فیلد ساعات کاری بالا)', 'jaamstore' ),
				'type'    => 'text',
				'initial' => '',
			),
			'map_label'       => array(
				'label'   => __( 'برچسب لینک مسیریابی (خالی = مسیریابی)', 'jaamstore' ),
				'type'    => 'text',
				'initial' => '',
			),
			'instagram_label' => array(
				'label'   => __( 'برچسب اینستاگرام (خالی = پیش‌فرض هر طرح)', 'jaamstore' ),
				'type'    => 'text',
				'initial' => '',
			),
			'bale_label'      => array(
				'label'   => __( 'برچسب پیام‌رسان بله (خالی = پیش‌فرض هر طرح)', 'jaamstore' ),
				'type'    => 'text',
				'initial' => '',
			),
			'telegram_label'  => array(
				'label'   => __( 'برچسب تلگرام (خالی = پیش‌فرض هر طرح)', 'jaamstore' ),
				'type'    => 'text',
				'initial' => '',
			),
			'whatsapp_label'  => array(
				'label'   => __( 'برچسب واتساپ (خالی = پیش‌فرض هر طرح)', 'jaamstore' ),
				'type'    => 'text',
				'initial' => '',
			),
			'eitaa_label'     => array(
				'label'   => __( 'برچسب ایتا (خالی = پیش‌فرض هر طرح)', 'jaamstore' ),
				'type'    => 'text',
				'initial' => '',
			),
			'rubika_label'    => array(
				'label'   => __( 'برچسب روبیکا (خالی = پیش‌فرض هر طرح)', 'jaamstore' ),
				'type'    => 'text',
				'initial' => '',
			),
		);
	}

	/**
	 * Convert ASCII digits to Persian numerals when enabled.
	 */
	public static function persian_digits( string $value ): string {
		return strtr(
			$value,
			array(
				'0' => '۰',
				'1' => '۱',
				'2' => '۲',
				'3' => '۳',
				'4' => '۴',
				'5' => '۵',
				'6' => '۶',
				'7' => '۷',
				'8' => '۸',
				'9' => '۹',
			)
		);
	}

	/**
	 * Format Iranian mobile and landline numbers for readable RTL display.
	 */
	public static function format_phone( string $raw, bool $persian = true ): string {
		$latin  = Normalizer::latin( trim( $raw ) );
		$digits = (string) preg_replace( '/\D+/', '', $latin );
		if ( 12 === strlen( $digits ) && str_starts_with( $digits, '98' ) ) {
			$digits = '0' . substr( $digits, 2 );
		}
		if ( 11 === strlen( $digits ) && str_starts_with( $digits, '09' ) ) {
			$formatted = substr( $digits, 0, 4 ) . ' ' . substr( $digits, 4, 3 ) . ' ' . substr( $digits, 7 );
		} elseif ( 11 === strlen( $digits ) && str_starts_with( $digits, '0' ) ) {
			$formatted = substr( $digits, 0, 3 ) . ' ' . substr( $digits, 3, 4 ) . ' ' . substr( $digits, 7 );
		} elseif ( 8 === strlen( $digits ) ) {
			$formatted = substr( $digits, 0, 4 ) . ' ' . substr( $digits, 4 );
		} else {
			$formatted = $latin;
		}
		return $persian ? self::persian_digits( $formatted ) : $formatted;
	}

	/**
	 * Extract a readable @handle or phone label from a social/messenger URL.
	 */
	public static function handle( string $key, string $url, bool $persian = true ): string {
		$path = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
		if ( 'whatsapp' === $key ) {
			parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
			$digits = (string) preg_replace( '/\D+/', '', (string) ( $query['phone'] ?? '' ) );
			if ( '' === $digits && '' !== $path ) {
				$candidate = (string) preg_replace( '/\D+/', '', basename( $path ) );
				if ( strlen( $candidate ) >= 10 ) {
					$digits = $candidate;
				}
			}
			if ( '' !== $digits ) {
				if ( 12 === strlen( $digits ) && str_starts_with( $digits, '989' ) ) {
					return self::format_phone( '0' . substr( $digits, 2 ), $persian );
				}
				return '+' . $digits;
			}
			return '';
		}
		$segment = basename( $path );
		if ( ( '' !== $segment && ! str_contains( $segment, '.' ) ) || ( 'instagram' === $key && '' !== $segment ) ) {
			return '@' . rawurldecode( $segment );
		}
		return '';
	}

	/**
	 * Return saved footer_support settings merged with safe defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function settings(): array {
		$defaults = array();
		foreach ( self::schema_fields() as $key => $field ) {
			$defaults[ $key ] = $field['initial'];
		}
		$contact = jaam_settings( 'contact' );
		$saved   = is_array( $contact['footer_support'] ?? null ) ? $contact['footer_support'] : array();
		return array_replace( $defaults, array_intersect_key( $saved, $defaults ) );
	}

	/** Return the footer support heading, falling back to general labels. */
	public static function heading(): string {
		$custom = trim( (string) ( self::settings()['heading'] ?? '' ) );
		return '' !== $custom ? $custom : jaam_label( 'general', 'support' );
	}

	/**
	 * Assemble the normalized view data required by all five footer support layouts.
	 *
	 * @return array<string,mixed>
	 */
	public static function data(): array {
		$contact = jaam_settings( 'contact' );
		$cfg     = self::settings();
		$styles  = self::styles();
		$style   = isset( $styles[ (string) $cfg['style'] ] ) ? (string) $cfg['style'] : 'minimal';
		$persian = ! empty( $cfg['format_digits'] );

		$mobile_default = match ( $style ) {
			'card'     => __( 'مشاوره خرید و پشتیبانی', 'jaamstore' ),
			'contrast' => __( 'تماس مستقیم با مشاور خرید', 'jaamstore' ),
			'editorial', 'dock' => __( 'مشاوره', 'jaamstore' ),
			default    => __( 'مشاوره و پشتیبانی', 'jaamstore' ),
		};
		$phone_default = 'dock' === $style ? __( 'فروش', 'jaamstore' ) : __( 'دفتر فروش', 'jaamstore' );

		$direct = array();
		foreach ( array(
			'mobile'    => array( 'tel:', 'headset', 'show_mobile', 'mobile_label', $mobile_default ),
			'phone'     => array( 'tel:', 'phone', 'show_phone', 'phone_label', $phone_default ),
			'phone_alt' => array( 'tel:', 'phone', 'show_phone_alt', 'phone_alt_label', __( 'پشتیبانی دوم', 'jaamstore' ) ),
			'email'     => array( 'mailto:', 'mail', 'show_email', 'email_label', __( 'ایمیل', 'jaamstore' ) ),
		) as $key => [$prefix, $icon, $toggle, $label_key, $default_label] ) {
			$raw = trim( (string) ( $contact[ $key ] ?? '' ) );
			if ( empty( $cfg[ $toggle ] ) || '' === $raw ) {
				continue;
			}
			$is_email     = 'email' === $key;
			$custom_label = Meta::populated( (string) ( $cfg[ $label_key ] ?? '' ) );
			$direct[]     = array(
				'key'          => $key,
				'icon'         => $icon,
				'href'         => $is_email ? $prefix . $raw : $prefix . preg_replace( '/\s+/', '', $raw ),
				'raw'          => $raw,
				'shown'        => $is_email ? $raw : self::format_phone( $raw, $persian ),
				'label'        => $custom_label ?? $default_label,
				'custom_label' => null !== $custom_label,
				'is_email'     => $is_email,
			);
		}

		$primary   = null;
		$secondary = array();
		foreach ( $direct as $item ) {
			if ( null === $primary && ! $item['is_email'] ) {
				$primary = $item;
				continue;
			}
			$secondary[] = $item;
		}

		$socials = array();
		if ( ! empty( $cfg['show_socials'] ) ) {
			foreach ( self::social_defs() as $key => $def ) {
				$url = trim( (string) ( $contact[ $key ] ?? '' ) );
				if ( '' === $url ) {
					continue;
				}
				$custom_label = Meta::populated( (string) ( $cfg[ $key . '_label' ] ?? '' ) );
				$fallback_key = match ( $style ) {
					'card'      => 'card',
					'contrast'  => 'chip',
					'editorial' => 'editorial',
					'dock'      => 'dock',
					default     => 'full',
				};
				$handle        = self::handle( $key, $url, $persian );
				$display_label = $custom_label ?? $def[ $fallback_key ];
				$title         = '' !== $handle ? $def['card'] . ' ' . $handle : $def['full'];
				$socials[]     = array(
					'key'    => $key,
					'slug'   => $def['slug'],
					'icon'   => $def['icon'],
					'url'    => $url,
					'label'  => $display_label,
					'handle' => $handle,
					'title'  => $title,
				);
			}
		}

		$hours = '';
		if ( ! empty( $cfg['show_hours'] ) ) {
			$hours = Meta::populated( (string) ( $cfg['hours_text'] ?? '' ) ) ?? trim( (string) ( $contact['hours'] ?? '' ) );
		}

		$address_raw = trim( (string) ( $contact['address'] ?? '' ) );
		$address     = ! empty( $cfg['show_address'] ) && '' !== $address_raw ? array(
			'text'  => $address_raw,
			'label' => Meta::populated( (string) ( $cfg['address_label'] ?? '' ) ) ?? __( 'نشانی', 'jaamstore' ),
			'url'   => \JaamStore\Navigation\MegaMenuResolver::route( 'contact' ),
		) : null;

		$map_url = trim( (string) ( $contact['map'] ?? '' ) );
		$map     = ! empty( $cfg['show_map'] ) && '' !== $map_url ? array(
			'url'   => $map_url,
			'label' => Meta::populated( (string) ( $cfg['map_label'] ?? '' ) ) ?? __( 'مسیریابی', 'jaamstore' ),
		) : null;

		return array(
			'style'     => $style,
			'direct'    => $direct,
			'primary'   => $primary,
			'secondary' => $secondary,
			'address'   => $address,
			'socials'   => $socials,
			'hours'     => $hours,
			'show_copy' => ! empty( $cfg['show_copy'] ),
			'map'       => $map,
		);
	}
}
