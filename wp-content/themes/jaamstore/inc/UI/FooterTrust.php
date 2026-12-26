<?php
declare(strict_types=1);
namespace JaamStore\UI;

use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\Meta;

/** Build configuration and normalized view data for footer trust and payment badges. */
final class FooterTrust {

	/**
	 * Map supported footer trust design keys to translated admin labels.
	 *
	 * @return array<string,string>
	 */
	public static function styles(): array {
		return array(
			'dark'  => __( 'طرح ۳ — دارک پرمیوم (Dark Trust Vault)', 'jaamstore' ),
			'bento' => __( 'طرح ۵ — بنتو نامتقارن (Bento Trust & Payment Deck)', 'jaamstore' ),
		);
	}

	/**
	 * Define editor controls for the footer_trust group under the brand tab.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function schema_fields(): array {
		return array(
			'enabled'    => array(
				'label'   => __( 'نمایش بخش نمادهای اعتماد و پرداخت در فوتر', 'jaamstore' ),
				'type'    => 'toggle',
				'initial' => true,
			),
			'style'      => array(
				'label'   => __( 'طرح نمایشی بخش نمادها در فوتر', 'jaamstore' ),
				'type'    => 'select',
				'initial' => 'dark',
				'rules'   => self::styles(),
			),
			'eyebrow'    => array(
				'label'   => __( 'برچسب بالای عنوان (طرح ۳)', 'jaamstore' ),
				'type'    => 'text',
				'initial' => __( 'مجوزهای رسمی', 'jaamstore' ),
			),
			'heading'    => array(
				'label'   => __( 'عنوان اصلی (طرح ۳)', 'jaamstore' ),
				'type'    => 'text',
				'initial' => __( 'با خیال راحت خرید کنید', 'jaamstore' ),
			),
			'subtitle'   => array(
				'label'   => __( 'توضیح کوتاه (طرح ۳)', 'jaamstore' ),
				'type'    => 'text',
				'initial' => __( 'نمادهای اعتماد و درگاه‌های پرداخت تأییدشده', 'jaamstore' ),
			),
			'show_check' => array(
				'label'   => __( 'نمایش نشان تأیید سبز روی کارت‌ها (طرح ۵)', 'jaamstore' ),
				'type'    => 'toggle',
				'initial' => true,
			),
			'seals'      => array(
				'label'   => __( 'نمادهای اعتماد (اینماد، ترب، زوبین و…)', 'jaamstore' ),
				'type'    => 'rows',
				'initial' => array(),
				'rules'   => array(
					'title'   => array(
						'label'   => __( 'عنوان نماد (مثال: اینماد)', 'jaamstore' ),
						'type'    => 'text',
						'initial' => '',
					),
					'kind'    => array(
						'label'   => __( 'نوع نماد', 'jaamstore' ),
						'type'    => 'select',
						'initial' => 'image',
						'rules'   => array(
							'image' => __( 'عکس و لینک', 'jaamstore' ),
							'embed' => __( 'کد یا اسکریپت (مثل اینماد)', 'jaamstore' ),
						),
					),
					'image'   => array(
						'label'   => __( 'تصویر نماد (برای حالت عکس و لینک)', 'jaamstore' ),
						'type'    => 'image',
						'initial' => '',
					),
					'url'     => array(
						'label'   => __( 'لینک مقصد (اختیاری)', 'jaamstore' ),
						'type'    => 'url',
						'initial' => '',
					),
					'code'    => array(
						'label'   => __( 'کد یا اسکریپت نماد (برای حالت کد/اسکریپت)', 'jaamstore' ),
						'type'    => 'embed',
						'initial' => '',
					),
					'new_tab' => array(
						'label'   => __( 'باز شدن لینک در تب جدید', 'jaamstore' ),
						'type'    => 'toggle',
						'initial' => true,
					),
				),
			),
			'payments'   => array(
				'label'   => __( 'درگاه‌های پرداخت امن (زرین‌پال، بانک پارسیان و…)', 'jaamstore' ),
				'type'    => 'rows',
				'initial' => array(),
				'rules'   => array(
					'title'    => array(
						'label'   => __( 'عنوان درگاه (مثال: پرداخت کاملاً ایمن با زرین‌پال)', 'jaamstore' ),
						'type'    => 'text',
						'initial' => '',
					),
					'subtitle' => array(
						'label'   => __( 'توضیح کوتاه (طرح ۵)', 'jaamstore' ),
						'type'    => 'text',
						'initial' => '',
					),
					'badge'    => array(
						'label'   => __( 'برچسب کوتاه (مثال: درگاه رسمی / SSL امن)', 'jaamstore' ),
						'type'    => 'text',
						'initial' => '',
					),
					'image'    => array(
						'label'   => __( 'لوگوی درگاه', 'jaamstore' ),
						'type'    => 'image',
						'initial' => '',
					),
					'url'      => array(
						'label'   => __( 'لینک درگاه یا گواهی (اختیاری)', 'jaamstore' ),
						'type'    => 'url',
						'initial' => '',
					),
					'new_tab'  => array(
						'label'   => __( 'باز شدن لینک در تب جدید', 'jaamstore' ),
						'type'    => 'toggle',
						'initial' => true,
					),
				),
			),
		);
	}

	/**
	 * Return saved footer_trust settings merged with safe defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function settings(): array {
		$defaults = array();
		foreach ( self::schema_fields() as $key => $field ) {
			$defaults[ $key ] = $field['initial'];
		}
		$brand = jaam_settings( 'brand' );
		$saved = is_array( $brand['footer_trust'] ?? null ) ? $brand['footer_trust'] : array();
		return array_replace( $defaults, array_intersect_key( $saved, $defaults ) );
	}

	/**
	 * Assemble normalized view data for both footer trust designs.
	 *
	 * @return array<string,mixed>
	 */
	public static function data(): array {
		$cfg    = self::settings();
		$styles = self::styles();
		$style  = isset( $styles[ (string) $cfg['style'] ] ) ? (string) $cfg['style'] : 'dark';

		$seals = array();
		foreach ( is_array( $cfg['seals'] ?? null ) ? $cfg['seals'] : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$title = trim( (string) ( $row['title'] ?? '' ) );
			$kind  = 'embed' === ( $row['kind'] ?? '' ) ? 'embed' : 'image';
			if ( 'embed' === $kind ) {
				$code = trim( (string) ( $row['code'] ?? '' ) );
				if ( '' === $code ) {
					continue;
				}
				$seals[] = array(
					'kind'    => 'embed',
					'title'   => $title,
					'code'    => $code,
					'image'   => '',
					'url'     => '',
					'new_tab' => false,
				);
			} else {
				$image = (string) StudioPresets::url( (string) ( $row['image'] ?? '' ) );
				if ( '' === $image ) {
					continue;
				}
				$seals[] = array(
					'kind'    => 'image',
					'title'   => $title,
					'code'    => '',
					'image'   => $image,
					'url'     => trim( (string) ( $row['url'] ?? '' ) ),
					'new_tab' => ! empty( $row['new_tab'] ),
				);
			}
		}

		$payments = array();
		foreach ( is_array( $cfg['payments'] ?? null ) ? $cfg['payments'] : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$title = trim( (string) ( $row['title'] ?? '' ) );
			$image = (string) StudioPresets::url( (string) ( $row['image'] ?? '' ) );
			if ( '' === $title && '' === $image ) {
				continue;
			}
			$payments[] = array(
				'title'    => $title,
				'subtitle' => trim( (string) ( $row['subtitle'] ?? '' ) ),
				'badge'    => trim( (string) ( $row['badge'] ?? '' ) ),
				'image'    => $image,
				'url'      => trim( (string) ( $row['url'] ?? '' ) ),
				'new_tab'  => ! empty( $row['new_tab'] ),
			);
		}

		$tiles = $seals;
		foreach ( $payments as $payment ) {
			if ( '' === $payment['image'] ) {
				continue;
			}
			$tiles[] = array(
				'kind'    => 'image',
				'title'   => $payment['title'],
				'code'    => '',
				'image'   => $payment['image'],
				'url'     => $payment['url'],
				'new_tab' => $payment['new_tab'],
			);
		}

		return array(
			'enabled'    => ! empty( $cfg['enabled'] ),
			'style'      => $style,
			'eyebrow'    => Meta::populated( (string) ( $cfg['eyebrow'] ?? '' ) ) ?? '',
			'heading'    => Meta::populated( (string) ( $cfg['heading'] ?? '' ) ) ?? '',
			'subtitle'   => Meta::populated( (string) ( $cfg['subtitle'] ?? '' ) ) ?? '',
			'show_check' => ! empty( $cfg['show_check'] ),
			'seals'      => $seals,
			'payments'   => $payments,
			'tiles'      => $tiles,
		);
	}
}
