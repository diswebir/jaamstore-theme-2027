<?php
/**
 * jaamstore — نگاشت هوشمند ویژگی‌های ووکامرس به برند، حافظه، رم و رنگ
 *
 * اولویت اول با نگاشت دستی ادمین در «تب ۵ داشبورد جم استور» است؛
 * در غیر این صورت، تشخیص هوشمند فارسی (برند، حافظه داخلی، رم، رنگ)
 * روی نام/نامک ویژگی‌ها انجام می‌شود. گروه‌بندی مشخصات فنی نیز از
 * «مدیریت گروه‌های مشخصات فنی» خوانده می‌شود.
 *
 * @package JaamStore
 */

namespace JaamStore\Catalog;

use JaamStore\Admin\ThemeOptions\OptionsSchema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AttributeMapper {

	/**
	 * نقش‌های کلیدی کاتالوگ.
	 */
	public const ROLES = array( 'brand', 'storage', 'ram', 'color' );

	/**
	 * ثبت هوک‌ها.
	 */
	public static function register(): void {
		// در حال حاضر بدون هوک سراسری؛ تمام متدها از ProductAdapter و قالب‌ها صدا زده می‌شوند.
	}

	/* ==========================================================================
	   نگاشت نقش ← ویژگی
	   ========================================================================== */

	/**
	 * نگاشت انتخابی ادمین (تب ۵): نقش => نامک ویژگی ووکامرس.
	 *
	 * @return array<string, string>
	 */
	public static function manual_map(): array {
		return array(
			'brand'   => (string) OptionsSchema::get( 'shop.map_brand', '' ),
			'storage' => (string) OptionsSchema::get( 'shop.map_storage', '' ),
			'ram'     => (string) OptionsSchema::get( 'shop.map_ram', '' ),
			'color'   => (string) OptionsSchema::get( 'shop.map_color', '' ),
		);
	}

	/**
	 * نامک ویژگی مؤثر برای یک نقش (دستی یا تشخیص هوشمند).
	 *
	 * @param string                $role  one of ROLES.
	 * @param array<string, string> $names نام/نامک ویژگی‌های موجود محصول یا سایت.
	 * @return string
	 */
	public static function resolve_role( string $role, array $names = array() ): string {
		$manual = self::manual_map();

		if ( ! empty( $manual[ $role ] ) ) {
			return $manual[ $role ];
		}

		foreach ( $names as $name ) {
			if ( self::matches_role( $role, (string) $name ) ) {
				return (string) $name;
			}
		}

		return '';
	}

	/**
	 * تشخیص هوشمند فارسی: آیا نام ویژگی با نقش موردنظر می‌خواند؟
	 *
	 * @param string $role نقش.
	 * @param string $name نام یا نامک ویژگی.
	 * @return bool
	 */
	public static function matches_role( string $role, string $name ): bool {
		$normalized = Normalizer::normalize_search( $name );

		$needles = array(
			'brand'   => array( 'برند', 'شرکت سازنده', 'سازنده', 'brand', 'manufacturer' ),
			'storage' => array( 'حافظه داخلی', 'ظرفیت', 'حافظه', 'storage', 'internal' ),
			'ram'     => array( 'حافظه رم', 'رم', 'ram', 'memory' ),
			'color'   => array( 'رنگ بندی', 'رنگبندی', 'رنگ', 'color', 'colour' ),
		);

		if ( 'storage' === $role ) {
			// «حافظه رم» نباید به عنوان حافظه داخلی شناخته شود.
			if ( str_contains( $normalized, 'رم' ) && ! str_contains( $normalized, 'داخلی' ) ) {
				return false;
			}
		}

		foreach ( $needles[ $role ] ?? array() as $needle ) {
			$needle_norm = Normalizer::normalize_search( $needle );
			if ( $needle_norm && str_contains( $normalized, $needle_norm ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * نگاشت کامل یک محصول: نقش‌ها + رنگ‌ها.
	 *
	 * @param \WC_Product $product محصول.
	 * @return array{brand: string, storage: string, ram: string, colors: array<int, array{0: string, 1: string}>, attributes: array<string, string>}
	 */
	public static function map_product( \WC_Product $product ): array {
		$attributes = self::product_attributes( $product );
		$names      = array_keys( $attributes );

		$map = array(
			'brand'   => self::resolve_role( 'brand', $names ),
			'storage' => self::resolve_role( 'storage', $names ),
			'ram'     => self::resolve_role( 'ram', $names ),
			'color'   => self::resolve_role( 'color', $names ),
		);

		$brand = '';
		if ( $map['brand'] && isset( $attributes[ $map['brand'] ] ) ) {
			$brand = $attributes[ $map['brand'] ];
		}
		if ( '' === $brand ) {
			$brand = self::brand_from_context( $product );
		}

		$storage = '';
		if ( $map['storage'] && isset( $attributes[ $map['storage'] ] ) ) {
			$storage = Normalizer::capacity( $attributes[ $map['storage'] ], array(), 'storage' );
			if ( '' === $storage ) {
				$storage = self::normalize_capacity( $attributes[ $map['storage'] ], 'storage' );
			}
		}
		if ( '' === $storage ) {
			$storage = Normalizer::capacity( $product->get_name(), self::custom_specs( $product ), 'storage' );
		}

		$ram = '';
		if ( $map['ram'] && isset( $attributes[ $map['ram'] ] ) ) {
			$ram = Normalizer::capacity( $attributes[ $map['ram'] ], array(), 'ram' );
			if ( '' === $ram ) {
				$ram = self::normalize_capacity( $attributes[ $map['ram'] ], 'ram' );
			}
		}
		if ( '' === $ram ) {
			$ram = Normalizer::capacity( $product->get_name(), self::custom_specs( $product ), 'ram' );
		}

		// رنگ‌ها: ویژگی رنگ + انتخابگر کلاسیک متاباکس.
		$colors = array();
		if ( $map['color'] && isset( $attributes[ $map['color'] ] ) ) {
			$colors = Normalizer::color_list( $attributes[ $map['color'] ] );
		}

		$meta_colors = get_post_meta( $product->get_id(), '_jaam_colors', true );
		if ( is_array( $meta_colors ) ) {
			foreach ( $meta_colors as $hex ) {
				if ( is_string( $hex ) && preg_match( '/^#[0-9a-f]{6}$/', $hex ) ) {
					$colors[] = array( $hex, '' );
				}
			}
		}

		// حذف تکراری بر اساس کد رنگ.
		$unique = array();
		foreach ( $colors as $pair ) {
			$unique[ $pair[0] ] = $pair;
		}

		return array(
			'brand'      => $brand,
			'storage'    => $storage,
			'ram'        => $ram,
			'colors'     => array_values( $unique ),
			'attributes' => $attributes,
		);
	}

	/**
	 * ویژگی‌های محصول (سراسری pa_* و سفارشی) به صورت نام => مقدار.
	 *
	 * @param \WC_Product $product محصول.
	 * @return array<string, string>
	 */
	public static function product_attributes( \WC_Product $product ): array {
		$out = array();

		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! is_object( $attribute ) || ! method_exists( $attribute, 'get_name' ) ) {
				continue;
			}

			$raw_name = (string) $attribute->get_name();
			$label    = function_exists( 'wc_attribute_label' )
				? wc_attribute_label( $raw_name, $product )
				: $raw_name;

			$is_taxonomy = function_exists( 'taxonomy_is_product_attribute' )
				&& taxonomy_is_product_attribute( $raw_name );

			$values = array();

			// ویژگی‌های سراسری (pa_*): get_options() شناسه ترم برمی‌گرداند؛
			// get_terms() نام واقعی ترم‌ها را می‌دهد (وگرنه عدد خام نمایش داده می‌شود).
			if ( $is_taxonomy && method_exists( $attribute, 'get_terms' ) ) {
				$terms = $attribute->get_terms();
				if ( is_array( $terms ) ) {
					foreach ( $terms as $term ) {
						if ( is_object( $term ) && method_exists( $term, 'get_name' ) ) {
							$values[] = $term->get_name();
						} elseif ( is_object( $term ) && isset( $term->name ) ) {
							$values[] = (string) $term->name;
						}
					}
				}
			}

			if ( ! $values && method_exists( $attribute, 'get_options' ) ) {
				foreach ( (array) $attribute->get_options() as $option ) {
					if ( is_object( $option ) && method_exists( $option, 'get_name' ) ) {
						$values[] = $option->get_name();
					} elseif ( $is_taxonomy && is_numeric( $option ) ) {
						$term = get_term( (int) $option, $raw_name );
						if ( $term && ! is_wp_error( $term ) && isset( $term->name ) ) {
							$values[] = (string) $term->name;
						}
					} elseif ( is_object( $option ) && isset( $option->name ) ) {
						$values[] = (string) $option->name;
					} else {
						$values[] = (string) $option;
					}
				}
			}

			if ( $values ) {
				$out[ $label ] = implode( '، ', $values );
			}
		}

		return $out;
	}

	/**
	 * نرمال‌سازی مقادیر ظرفیت («۲۵۶ گیگ»، «1TB»، «۱ ترابایت» ← عدد).
	 */
	private static function normalize_capacity( string $value, string $field ): string {
		$latin = Normalizer::latin( $value );

		if ( str_contains( $latin, 'TB' ) || str_contains( $value, 'ترابایت' ) ) {
			return '1';
		}

		if ( preg_match( '/(\d+)/', $latin, $m ) ) {
			$number = (int) $m[1];
			if ( $field === 'ram' && $number > 0 && $number <= 64 ) {
				return (string) $number;
			}
			if ( $field === 'storage' && $number > 0 ) {
				return (string) $number;
			}
		}

		return '';
	}

	/**
	 * تشخیص خودکار برند از نام دسته‌بندی یا عنوان محصول.
	 *
	 * @param \WC_Product $product محصول.
	 * @return string
	 */
	public static function brand_from_context( \WC_Product $product ): string {
		// ۱) تکسونومی استاندارد برند ووکامرس (در صورت فعال بودن).
		if ( taxonomy_exists( 'product_brand' ) ) {
			$brand_terms = wp_get_post_terms( $product->get_id(), 'product_brand', array( 'fields' => 'names' ) );
			if ( is_array( $brand_terms ) && $brand_terms ) {
				$brand_name = trim( (string) reset( $brand_terms ) );
				if ( '' !== $brand_name ) {
					return $brand_name;
				}
			}
		}

		// ۲) تشخیص خودکار از نام دسته‌بندی یا عنوان محصول.
		$title = $product->get_name();

		$terms  = wp_get_post_terms( $product->get_id(), 'product_cat', array( 'fields' => 'names' ) );
		$catstr = is_array( $terms ) ? implode( ' ', $terms ) : '';
		$hay    = $title . ' ' . $catstr;

		$brands = array(
			'اپل'      => '/اپل|iphone|apple|آیفون|air\s*pod/iu',
			'سامسونگ'  => '/سامسونگ|samsung|گلکسی|galaxy/iu',
			'شیائومی'  => '/شیائومی|شیایومی|xiaomi|redmi|ردمی|poco|پوکو/iu',
			'آنر'      => '/آنر|هانر|honor/iu',
			'هواوی'    => '/هواوی|هواووی|huawei/iu',
			'موتورولا' => '/موتورولا|motorola|موتو/iu',
			'نوکیا'    => '/نوکیا|nokia/iu',
			'اوپو'     => '/اوپو|oppo/iu',
			'ویوو'     => '/ویوو|vivo/iu',
			'ایسر'     => '/ایسر|acer/iu',
			'ایسوس'    => '/ایسوس|asus/iu',
			'لنوو'     => '/لنوو|lenovo/iu',
			'انکر'     => '/انکر|anker/iu',
			'تسکو'     => '/تسکو|tesco|tsco/iu',
		);

		foreach ( $brands as $brand => $pattern ) {
			if ( preg_match( $pattern, $hay ) ) {
				return $brand;
			}
		}

		return '';
	}

	/* ==========================================================================
	   گروه‌های مشخصات فنی
	   ========================================================================== */

	/**
	 * گروه‌های پیکربندی‌شده (نام گروه => کلیدهای جداشده با ویرگول).
	 *
	 * @return array<int, array{name: string, keys: string}>
	 */
	public static function configured_groups(): array {
		$groups = OptionsSchema::get( 'shop.spec_groups', array() );

		if ( ! is_array( $groups ) || empty( $groups ) ) {
			$groups = array(
				array( 'name' => 'صفحه‌نمایش و طراحی', 'keys' => 'اندازه نمایشگر,نوع نمایشگر,وضوح تصویر,ابعاد,وزن,جنس بدنه' ),
				array( 'name' => 'سخت‌افزار و حافظه', 'keys' => 'تراشه,پردازنده,گرافیک,حافظه داخلی,حافظه رم,سیستم عامل' ),
				array( 'name' => 'دوربین', 'keys' => 'دوربین اصلی,دوربین سلفی' ),
				array( 'name' => 'باتری و شارژ', 'keys' => 'باتری,قابلیت شارژ,شارژر,ظرفیت' ),
				array( 'name' => 'ارتباطات و امکانات', 'keys' => 'شبکه ارتباطی,تعداد سیم کارت,درگاه اتصال,بلوتوث,حسگرها' ),
			);
		}

		return $groups;
	}

	/**
	 * گروه‌بندی کامل ویژگی‌های یک محصول برای آکاردئون مشخصات و جدول مقایسه.
	 *
	 * ویژگی‌های جدید خارج از فهرست به صورت خودکار در «سایر مشخصات» قرار
	 * می‌گیرند و گروه‌های خالی مخفی می‌شوند.
	 *
	 * @param array<string, string> $specs ویژگی‌های محصول (کلید => مقدار).
	 * @return array<int, array{name: string, rows: array<int, array{0: string, 1: string}}>
	 */
	public static function group_specs( array $specs ): array {
		$groups = self::configured_groups();
		$bucket = array();
		$used   = array();

		foreach ( $groups as $group ) {
			$name = (string) ( $group['name'] ?? '' );
			$keys = array_filter( array_map( 'trim', explode( ',', (string) ( $group['keys'] ?? '' ) ) ) );
			$rows = array();

			foreach ( $keys as $key ) {
				if ( isset( $specs[ $key ] ) && '' !== (string) $specs[ $key ] ) {
					$rows[] = array( $key, (string) $specs[ $key ] );
					$used[ $key ] = true;
				}
			}

			if ( $rows ) {
				$bucket[] = array(
					'name' => $name,
					'rows' => $rows,
				);
			}
		}

		// سایر مشخصات: هر ویژگی جدیدی که در هیچ گروهی نیست.
		$extra = array();
		foreach ( $specs as $key => $value ) {
			if ( isset( $used[ $key ] ) || '' === (string) $value ) {
				continue;
			}
			$extra[] = array( (string) $key, (string) $value );
		}

		if ( $extra ) {
			$bucket[] = array(
				'name' => 'سایر مشخصات',
				'rows' => $extra,
			);
		}

		return $bucket;
	}

	/**
	 * ادغام منابع ویژگی: ویژگی‌های ووکامرس + جدول کلاسیک متاباکس محصول.
	 *
	 * @param \WC_Product $product محصول.
	 * @return array<string, string>
	 */
	public static function merged_specs( \WC_Product $product ): array {
		$specs = self::product_attributes( $product );

		foreach ( self::custom_specs( $product ) as $key => $value ) {
			$specs[ $key ] = $value;
		}

		// گارانتی و اقلام همراه (متاباکس کلاسیک).
		$warranty = get_post_meta( $product->get_id(), '_jaam_warranty', true );
		if ( $warranty ) {
			$specs['گارانتی'] = $warranty;
		}
		$in_box = get_post_meta( $product->get_id(), '_jaam_in_box', true );
		if ( $in_box ) {
			$specs['اقلام همراه'] = $in_box;
		}

		return $specs;
	}

	/**
	 * جدول مشخصات فنی متاباکس کلاسیک محصول.
	 *
	 * @param \WC_Product $product محصول.
	 * @return array<string, string>
	 */
	public static function custom_specs( \WC_Product $product ): array {
		$rows = get_post_meta( $product->get_id(), '_jaam_custom_specs', true );
		$specs = array();

		foreach ( (array) $rows as $row ) {
			if ( ! empty( $row['key'] ) ) {
				$specs[ (string) $row['key'] ] = (string) ( $row['value'] ?? '' );
			}
		}

		return $specs;
	}
}
