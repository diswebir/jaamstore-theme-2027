<?php
declare( strict_types=1 );
/**
 * نگاشت هوشمند ویژگی‌های ووکامرس به برند، حافظه، رم، رنگ و گروه‌های مشخصات فنی.
 *
 * پلن فاز ۳ گام ۱: اولویت با نگاشت دستی تب ۵ پنل («تنظیمات فروشگاه») و سپس
 * تشخیص هوشمند فارسی روی نام/تاکسونومی ویژگی‌ها؛ ویژگی ناشناخته هرگز حذف
 * نمی‌شود و در گروه «سایر مشخصات» قرار می‌گیرد.
 *
 * قالب ورودی AttributeMapper، آرایه‌ای از ویژگی‌های نرمال‌شده است:
 *   [ ['taxonomy' => 'pa_brand'|'', 'name' => 'برند', 'terms' => ['اپل']] ]
 * که ProductAdapter از WC_Product_Attribute می‌سازد.
 *
 * این کلاس برای منطق خالصش بدون وردپرس قابل تست است.
 *
 * @package JaamStore
 * @subpackage Catalog
 */

namespace JaamStore\Catalog;

class AttributeMapper {

	/** ترجمه نام ویژگی‌های خام فروشگاه اصلی به برچسب نمایشی رفرنس (source-catalog.ts). */
	private const LABEL_TRANSLATIONS = [
		'RAM' => 'حافظه رم',
		'Chipset' => 'تراشه',
		'CPU' => 'پردازنده',
		'USB' => 'درگاه اتصال',
		'gps' => 'مکان‌یاب',
		'NFC' => 'ان‌اف‌سی',
		'نوع صفحه نمایش' => 'نوع نمایشگر',
		'دوربین پشت' => 'دوربین اصلی',
		'دوربین جلو' => 'دوربین سلفی',
		'بلوثوت' => 'بلوتوث',
		'جک 3.5 میلی متری هندزفری' => 'جک ۳٫۵ میلی‌متری هندزفری',
		'ریجستری' => 'رجیستری',
	];

	public static function translate_label( string $name ): string {
		return isset( self::LABEL_TRANSLATIONS[ $name ] ) ? self::LABEL_TRANSLATIONS[ $name ] : $name;
	}

	/** گروه‌های پیش‌فرض مشخصات فنی (specGroups در رفرنس). */
	public static function default_spec_groups(): array {
		return [
			[
				'name' => 'صفحه‌نمایش و طراحی',
				'keys' => [ 'اندازه نمایشگر', 'نوع نمایشگر', 'وضوح تصویر', 'ابعاد', 'ابعاد قاب', 'وزن', 'جنس بدنه', 'فرم صفحه نمایش', 'فرم صفحه', 'گوریلا گلس', 'بند', 'جنس بند', 'نوع قفل بند' ],
			],
			[
				'name' => 'سخت‌افزار و حافظه',
				'keys' => [ 'تراشه', 'پردازنده', 'گرافیک', 'حافظه داخلی', 'حافظه رم', 'سیستم عامل', 'سیستم عامل های سازگار' ],
			],
			[
				'name' => 'دوربین',
				'keys' => [ 'دوربین اصلی', 'دوربین سلفی' ],
			],
			[
				'name' => 'باتری و شارژ',
				'keys' => [ 'باتری', 'قابلیت شارژ', 'شارژر', 'ظرفیت', 'ولتاژ ورودی', 'شدت جریان ورودی', 'شدت جریان خروجی', 'توان خروجی' ],
			],
			[
				'name' => 'ارتباطات و امکانات',
				'keys' => [ 'شبکه ارتباطی', 'تعداد سیم کارت', 'درگاه اتصال', 'بلوتوث', 'حسگرها', 'مکان‌یاب', 'ان‌اف‌سی', 'جک ۳٫۵ میلی‌متری هندزفری', 'میکروفن', 'اسپیکر', 'قابلیت مکالمه' ],
			],
		];
	}

	/**
	 * گروه‌بندی مشخصات موجود (productGroups در رفرنس برای یک یا چند محصول).
	 * گروه خالی حذف می‌شود؛ کلیدهای ناشناخته در «سایر مشخصات» می‌آیند.
	 *
	 * @param array<string,string> $specs  نقشه برچسب=>مقدار
	 * @param array|null           $groups پیکربندی گروه‌ها از پنل (null = پیش‌فرض)
	 * @return array<int, array{name:string, keys:string[]}>
	 */
	public static function group_specs( array $specs, $groups = null ): array {
		if ( ! is_array( $groups ) || ! $groups ) {
			$groups = self::default_spec_groups();
		}
		$present = array_keys( $specs );
		$used = [];
		$out = [];

		foreach ( $groups as $group ) {
			$name = isset( $group['name'] ) ? (string) $group['name'] : '';
			$keys = isset( $group['keys'] ) && is_array( $group['keys'] ) ? $group['keys'] : [];
			$matched = [];
			foreach ( $keys as $key ) {
				// کلید در اولین گروهی که آمده می‌ماند؛ تکرار بین گروه‌ها حذف می‌شود.
				if ( in_array( $key, $present, true ) && ! in_array( $key, $used, true ) ) {
					$matched[] = $key;
					$used[] = $key;
				}
			}
			if ( $matched ) {
				$out[] = [ 'name' => $name, 'keys' => $matched ];
			}
		}

		$extra = [];
		foreach ( $present as $key ) {
			if ( ! in_array( $key, $used, true ) ) {
				$extra[] = $key;
			}
		}
		if ( $extra ) {
			$out[] = [ 'name' => 'سایر مشخصات', 'keys' => $extra ];
		}

		return $out;
	}

	/** پالت ۲۰ رنگه رفرنس: [واژه کلیدی فارسی/لاتین => کد هگز] (colors در catalog.ts). */
	public static function color_palette(): array {
		return [
			[ 'مشکی', '#242630' ],
			[ 'سرمه', '#253c60' ],
			[ 'تیره', '#455269' ],
			[ 'آبی', '#89bde5' ],
			[ 'نقره', '#c5c8cd' ],
			[ 'طوسی', '#9e9e9d' ],
			[ 'خاکستری', '#777e84' ],
			[ 'گرافیت', '#494a4d' ],
			[ 'مدادی', '#4a4a4d' ],
			[ 'بنفش', '#b6a4e1' ],
			[ 'یاسی', '#d3bbee' ],
			[ 'صورتی', '#f9adbf' ],
			[ 'زیتونی', '#909979' ],
			[ 'سبز', '#80c4a7' ],
			[ 'طلایی', '#ddbf83' ],
			[ 'نارنجی', '#ee782d' ],
			[ 'قرمز', '#c13645' ],
			[ 'زرد', '#fbdd62' ],
			[ 'سفید', '#f6f6f6' ],
			[ 'تیتانیوم', '#b6aa9c' ],
		];
	}

	/** تبدیل نام رنگ فارسی (مثل «تیتانیوم»، «سرمه‌ای»، «یاسی») به کد پالت؛ خالی اگر یافت نشد. */
	public static function color_to_hex( string $name ): string {
		$normalized = Normalizer::normalize_label( $name );
		foreach ( self::color_palette() as $pair ) {
			if ( false !== strpos( $normalized, Normalizer::normalize_label( $pair[0] ) ) ) {
				return $pair[1];
			}
		}
		return '';
	}

	/**
	 * ادغام رنگ‌های ویژگی ووکامرس و متاباکس محصول به [[hex، name]...] یکتا بر اساس hex.
	 * رنگ‌های متاباکس (با کد دلخواه Color Picker) اولویت نمایش دارند.
	 *
	 * @param string[] $attribute_color_names نام‌های رنگ از ویژگی رنگ ووکامرس
	 * @param array    $meta_colors           خروجی متاباکس: [['name'=>، 'hex'=>]...]
	 * @return array<int, array{0:string,1:string}>
	 */
	public static function merge_colors( array $attribute_color_names, array $meta_colors ): array {
		$result = [];

		foreach ( $meta_colors as $color ) {
			$hex = isset( $color['hex'] ) ? trim( (string) $color['hex'] ) : '';
			$name = isset( $color['name'] ) ? trim( (string) $color['name'] ) : $hex;
			if ( '' === $hex ) {
				$hex = self::color_to_hex( $name );
			}
			if ( '' === $hex ) {
				continue;
			}
			$result[ $hex ] = [ $hex, '' !== $name ? $name : $hex ];
		}

		foreach ( $attribute_color_names as $raw ) {
			$raw = trim( (string) $raw );
			if ( '' === $raw ) {
				continue;
			}
			$hex = self::color_to_hex( $raw );
			if ( '' === $hex || isset( $result[ $hex ] ) ) {
				continue;
			}
			$clean = trim( (string) preg_replace( '/[a-zA-Z()\-]/', '', $raw ) );
			$result[ $hex ] = [ $hex, '' !== $clean ? $clean : $raw ];
		}

		return array_values( $result );
	}

	/**
	 * نرمال‌سازی مقدار حافظه داخلی به گیگابایت استاندارد فیلتر.
	 * «۲۵۶ گیگابایت»←256، «1TB/۱ ترابایت»←1024، «512GB»←512؛ ناموفق ← ''.
	 */
	public static function normalize_storage_value( string $raw ): string {
		$value = Normalizer::latin_digits( trim( $raw ) );
		if ( '' === $value || ! preg_match( '/(\d+(?:\.\d+)?)/', $value, $m ) ) {
			return '';
		}
		$number = (float) $m[1];
		$is_tb = ( false !== stripos( $value, 'tb' ) || false !== strpos( $value, 'ترابایت' ) );
		$gb = $is_tb ? $number * 1024 : $number;
		return (string) (int) round( $gb );
	}

	/** نرمال‌سازی رم به عدد گیگابایت ('رم 8 گیگابایت'←'8'). */
	public static function normalize_ram_value( string $raw ): string {
		$value = Normalizer::latin_digits( trim( $raw ) );
		if ( preg_match( '/(\d+)/', $value, $m ) ) {
			return $m[1];
		}
		return '';
	}

	/**
	 * استخراج حافظه استاندارد (گیگابایت) از مشخصات و عنوان؛ به ترتیب:
	 * ویژگی نگاشت‌شده ← مشخصات «حافظه داخلی» ← عنوان (capacity رفرنس).
	 * برای TB عنوانی («۱ ترابایت») هم درست تبدیل می‌شود.
	 */
	public static function extract_storage( array $specs, string $name, string $mapped_value = '' ): string {
		if ( '' !== trim( $mapped_value ) ) {
			$normalized = self::normalize_storage_value( $mapped_value );
			if ( '' !== $normalized ) {
				return $normalized;
			}
		}
		if ( isset( $specs['حافظه داخلی'] ) ) {
			$normalized = self::normalize_storage_value( (string) $specs['حافظه داخلی'] );
			if ( '' !== $normalized ) {
				return $normalized;
			}
		}
		$latin_name = Normalizer::latin_digits( $name );
		if ( preg_match( '/حافظه(?:\s*داخلی)?\s*[:：]?\s*(\d+(?:\.\d+)?)\s*(ترابایت|tb|گیگ)/iu', $latin_name, $m ) ) {
			$is_tb = ( false !== stripos( $m[2], 'tb' ) || false !== strpos( $m[2], 'ترابایت' ) );
			return (string) (int) round( $is_tb ? (float) $m[1] * 1024 : (float) $m[1] );
		}
		if ( preg_match( '/حافظه(?:\s*داخلی)?\s*[:：]?\s*(\d+)|ظرفیت\s*(\d+)\s*گیگ/u', $latin_name, $m ) ) {
			if ( ! empty( $m[1] ) ) {
				return $m[1];
			}
			if ( ! empty( $m[2] ) ) {
				return $m[2];
			}
		}
		$from_capacity = Normalizer::capacity( $name, $specs, 'storage' );
		if ( '' !== $from_capacity ) {
			$raw_spec = isset( $specs['حافظه داخلی'] ) ? (string) $specs['حافظه داخلی'] : '';
			if ( '1' === $from_capacity && ( false !== stripos( $raw_spec, 'tb' ) || false !== strpos( $raw_spec, 'ترابایت' ) ) ) {
				return '1024';
			}
			return $from_capacity;
		}
		return '';
	}

	/** استخراج رم استاندارد؛ به ترتیب ویژگی نگاشت‌شده ← «حافظه رم» ← عنوان. */
	public static function extract_ram( array $specs, string $name, string $mapped_value = '' ): string {
		if ( '' !== trim( $mapped_value ) ) {
			$ram = self::normalize_ram_value( $mapped_value );
			if ( '' !== $ram ) {
				return $ram;
			}
		}
		if ( isset( $specs['حافظه رم'] ) ) {
			$ram = self::normalize_ram_value( (string) $specs['حافظه رم'] );
			if ( '' !== $ram ) {
				return $ram;
			}
		}
		return Normalizer::capacity( $name, $specs, 'ram' );
	}

	/**
	 * پیدا کردن ویژگی هدف از روی نگاشت پنل یا نام‌های مستعار هوشمند.
	 *
	 * @param array<int,array<string,mixed>> $attributes ویژگی‌های نرمال‌شده محصول
	 * @param string                         $configured مقدار تب ۵ (نامک تاکسونومی مثل pa_brand یا نام نمایشی؛ '' یعنی خودکار)
	 * @param string[]                       $aliases    نام‌های پذیرفته‌شده (نرمال‌شده مقایسه می‌شوند)
	 * @return array|null خود ویژگی یا null
	 */
	public static function find_attribute( array $attributes, string $configured, array $aliases ) {
		$configured = trim( $configured );
		if ( '' !== $configured ) {
			foreach ( $attributes as $attr ) {
				$taxonomy = isset( $attr['taxonomy'] ) ? (string) $attr['taxonomy'] : '';
				$name = isset( $attr['name'] ) ? (string) $attr['name'] : '';
				if ( $taxonomy === $configured || $name === $configured
					|| Normalizer::normalize_label( $name ) === Normalizer::normalize_label( $configured )
					|| Normalizer::normalize_label( $taxonomy ) === Normalizer::normalize_label( $configured )
				) {
					return $attr;
				}
			}
			// نگاشت دستی ناموفق بود: به تشخیص خودکار برمی‌گردیم (هرگز گم نمی‌شود).
		}

		$normalized_aliases = [];
		foreach ( $aliases as $alias ) {
			$normalized_aliases[] = Normalizer::normalize_label( $alias );
		}
		foreach ( $attributes as $attr ) {
			$name = isset( $attr['name'] ) ? (string) $attr['name'] : '';
			$taxonomy = isset( $attr['taxonomy'] ) ? (string) $attr['taxonomy'] : '';
			$candidates = [
				Normalizer::normalize_label( $name ),
				Normalizer::normalize_label( str_replace( 'pa_', '', $taxonomy ) ),
				Normalizer::normalize_label( $taxonomy ),
			];
			foreach ( $candidates as $candidate ) {
				if ( '' !== $candidate && in_array( $candidate, $normalized_aliases, true ) ) {
					return $attr;
				}
			}
		}
		return null;
	}

	/** مقدار نمایشی یک ویژگی نرمال‌شده (ترم‌هایش با «،» چسبیده‌اند). */
	public static function attribute_value( $attribute ): string {
		if ( ! is_array( $attribute ) ) {
			return '';
		}
		if ( isset( $attribute['terms'] ) && is_array( $attribute['terms'] ) ) {
			$terms = [];
			foreach ( $attribute['terms'] as $term ) {
				$term = trim( (string) $term );
				if ( '' !== $term ) {
					$terms[] = $term;
				}
			}
			return implode( '، ', $terms );
		}
		return isset( $attribute['value'] ) ? (string) $attribute['value'] : '';
	}

	/** تشخیص برند از عنوان/دسته (brandOf در source-catalog.ts + برندهای تکمیلی پلن). */
	public static function detect_brand_from_title( string $name ): string {
		$brands = [
			[ '/انکر/u', 'انکر' ],
			[ '/ویکو/u', 'ویکو' ],
			[ '/ویوو/u', 'ویوو' ],
			[ '/سامسونگ|samsung|گلکسی|galaxy/iu', 'سامسونگ' ],
			[ '/اپل|آیفون|iphone|apple|air\s*pod/iu', 'اپل' ],
			[ '/شیائومی|xiaomi|redmi|poco/iu', 'شیائومی' ],
			[ '/آنر|هانر|(^|\s)انر(\s|$)|honor/iu', 'آنر' ],
			[ '/موبو|mobo/iu', 'موبو' ],
			[ '/هواوی|huawei/iu', 'هواوی' ],
			[ '/موتورولا|motorola/iu', 'موتورولا' ],
			[ '/نوکیا|nokia/iu', 'نوکیا' ],
			[ '/ال‌جی|ال جی|\blg\b/iu', 'ال‌جی' ],
			[ '/اوپو|oppo/iu', 'اوپو' ],
			[ '/وان\s*پلاس|oneplus/iu', 'وان پلاس' ],
			[ '/ریلمی|realme/iu', 'ریلمی' ],
			[ '/داریا|daria/iu', 'داریا' ],
			[ '/ناتینگ|nothing/iu', 'ناتینگ' ],
			[ '/بلک‌ویو|blackview/iu', 'بلک‌ویو' ],
			[ '/تسکو|tsco/iu', 'تسکو' ],
		];
		foreach ( $brands as $pair ) {
			if ( preg_match( $pair[0], $name ) ) {
				return $pair[1];
			}
		}
		return '';
	}

	/**
	 * برند محصول: نگاشت دستی پنل ← ویژگی برند/شرکت سازنده ← تاکسونومی product_brand
	 * ← تشخیص از عنوان ← نام دسته (حذف پیشوند «گوشی ») ← «سایر برندها».
	 *
	 * @param array              $attributes   ویژگی‌های نرمال‌شده
	 * @param array              $category_names نام دسته‌های محصول (به ترتیب)
	 * @param string             $title        عنوان محصول
	 * @param array              $map          نگاشت تب ۵: ['brand'=>...]
	 */
	public static function resolve_brand( array $attributes, array $category_names, string $title, array $map ): string {
		$configured = isset( $map['brand'] ) ? (string) $map['brand'] : '';
		$attr = self::find_attribute( $attributes, $configured, [ 'برند', 'شرکت سازنده', 'brand', 'product_brand' ] );
		if ( null !== $attr ) {
			$value = self::attribute_value( $attr );
			// تاکسونومی product_brand در ووکامرس نامک دارد؛ اگر مقدار خالی بود ادامه می‌دهیم.
			if ( '' !== trim( $value ) ) {
				$parts = preg_split( '/[|(]/u', $value );
				$raw_brand = trim( $parts[0] );
				// یکسان‌سازی مترادهای شناخته‌شده («آیفون، Apple» یا «Apple» ← «اپل»،
				// «Samsung» ← «سامسونگ») تا فیلتر برند یکدست بماند؛ برند ناشناخته دست‌نخورده می‌ماند.
				$canonical = self::detect_brand_from_title( $raw_brand );
				if ( '' !== $canonical ) {
					return $canonical;
				}
				$canonical = self::detect_brand_from_title( $value );
				if ( '' !== $canonical ) {
					return $canonical;
				}
				return $raw_brand;
			}
		}

		$from_title = self::detect_brand_from_title( $title );
		if ( '' !== $from_title ) {
			return $from_title;
		}

		$generic_category_norms = [ 'موبایل', 'گوشی', 'گوشی موبایل', 'کالای دیجیتال', 'دیجیتال', 'لوازم جانبی', 'جانبی' ];
		foreach ( $category_names as $category_name ) {
			$category_name = trim( (string) $category_name );
			if ( '' === $category_name ) {
				continue;
			}
			$detected_in_category = self::detect_brand_from_title( $category_name );
			if ( '' !== $detected_in_category ) {
				return $detected_in_category;
			}
			$clean = trim( (string) preg_replace( '/^گوشی\s+/u', '', $category_name ) );
			if ( '' !== $clean && ! in_array( Normalizer::normalize_label( $clean ), $generic_category_norms, true ) ) {
				$parts = preg_split( '/[|(]/u', $clean );
				$raw_brand = trim( $parts[0] );
				$canonical = self::detect_brand_from_title( $raw_brand );
				return '' !== $canonical ? $canonical : $raw_brand;
			}
		}

		return 'سایر برندها';
	}
}
