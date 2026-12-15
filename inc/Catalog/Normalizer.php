<?php
/**
 * jaamstore — نرمال‌ساز هوشمند فارسی و انگلیسی + نام کوتاه و خلاصه ویژگی‌ها
 *
 * موتور دوزبانه جستجوی رفرنس (normalizeSearch / shortName / detailsSummary)
 * به طور کامل روی PHP پیاده‌سازی شده است:
 *
 *  - تبدیل ارقام فارسی/عربی ↔ لاتین و نمایش خروجی‌ها با ارقام زیبای فارسی.
 *  - یکسان‌سازی نویسه‌های عربی/فارسی، حذف نیم‌فاصله و علائم نگارشی.
 *  - دیکشنری هم‌ارزی دوطرفه اصطلاحات موبایل و دیجیتال.
 *  - جداسازی چسبندگی حروف و اعداد (iphone17 → iphone 17).
 *
 * @package JaamStore
 */

namespace JaamStore\Catalog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Normalizer {

	/**
	 * ارقام فارسی.
	 */
	private const FA_DIGITS = '۰۱۲۳۴۵۶۷۸۹';

	/**
	 * ارقام عربی.
	 */
	private const AR_DIGITS = '٠١٢٣٤٥٦٧٨٩';

	/**
	 * دیکشنری هم‌ارزی دوطرفه (عبارت فارسی/الگو → معادل لاتین).
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private const SEARCH_WORDS = array(
		array( '/ای\s*فون/', 'iphone' ),
		array( '/گلکسی/', 'galaxy' ),
		array( '/ردمی/', 'redmi' ),
		array( '/مک\s*بوک/', 'macbook' ),
		array( '/ایر\s*پاد|air\s*pods?/', 'airpod' ),
		array( '/اپل/', 'apple' ),
		array( '/پرو/', 'pro' ),
		array( '/مکس/', 'max' ),
		array( '/مینی/', 'mini' ),
		array( '/پلاس/', 'plus' ),
		array( '/لایت/', 'lite' ),
		array( '/اولترا/', 'ultra' ),
		array( '/پوکو/', 'poco' ),
		array( '/سامسونگ/', 'samsung' ),
		array( '/شیایومی|شیائومی|شیاومی/', 'xiaomi' ),
		array( '/واتچ|واچ/', 'watch' ),
		array( '/بادز/', 'buds' ),
		array( '/انر|هانر/', 'honor' ),
		array( '/هواوی|هواووی/', 'huawei' ),
		array( '/پاور\s*بانک/', 'powerbank' ),
		array( '/\bpower\s*bank/', 'powerbank' ),
		array( '/ای\s*(?=\d)/', 'a' ),
		array( '/اس\s*(?=\d)/', 's' ),
		array( '/(^|\s)ا\s*(?=\d)/', '$1a' ),
		array( '/ایکس\s*(?=\d)/', 'x' ),
		array( '/نوت/', 'note' ),
		array( '/هندزفری/', 'هدفون' ),
		array( '/موتورولا/', 'motorola' ),
		array( '/ایر/', 'air' ),
		array( '/نوکیا/', 'nokia' ),
		array( '/ال جی|ال‌جی/', 'lg' ),
		array( '/آنر/', 'honor' ),
		array( '/oppo|اوپو/', 'oppo' ),
		array( '/realme|ریلمی/', 'realme' ),
		array( '/oneplus|ان پلاس/', 'oneplus' ),
		array( '/pixel|پیکسل/', 'pixel' ),
		array( '/tablet|تبلت/', 'tablet' ),
		array( '/لپ\s*تاپ/', 'laptop' ),
	);

	/**
	 * هم‌ارزی نمایش مدل‌های لاتین به فارسی (برای نام کوتاه).
	 *
	 * @var array<string, string>
	 */
	private const MODEL_FA = array(
		'redmi'  => 'ردمی',
		'poco'   => 'پوکو',
		'note'   => 'نوت',
		'ultra'  => 'اولترا',
		'plus'   => 'پلاس',
		'promax' => 'پرو مکس',
		'pro'    => 'پرو',
		'mini'   => 'مینی',
		'lite'   => 'لایت',
		'max'    => 'مکس',
		'watch'  => 'واچ',
		'air'    => 'ایر',
		'edge'   => 'اج',
		'moto'   => 'موتو',
		'series' => 'سری',
		'buds'   => 'بادز',
		'flip'   => 'فلیپ',
		'fold'   => 'فولد',
	);

	/**
	 * ثبت هوک‌ها (در حال حاضر بدون هوک — کلاس API محور است).
	 */
	public static function init(): void {
		// عمداً بدون هوک؛ متد‌ها توسط ProductAdapter، CollectionQuery و قالب‌ها صدا زده می‌شوند.
	}

	/* ==========================================================================
	   ارقام و قالب‌بندی
	   ========================================================================== */

	/**
	 * تبدیل ارقام لاتین به فارسی (برای نمایش خروجی‌ها).
	 */
	public static function fa( $value ): string {
		return strtr( (string) $value, array_combine(
			str_split( '0123456789' ),
			mb_str_split( self::FA_DIGITS )
		) );
	}

	/**
	 * تبدیل ارقام فارسی و عربی به لاتین (برای جستجو و محاسبات).
	 */
	public static function latin( string $value ): string {
		$value = strtr( $value, array_combine( mb_str_split( self::FA_DIGITS ), str_split( '0123456789' ) ) );
		$value = strtr( $value, array_combine( mb_str_split( self::AR_DIGITS ), str_split( '0123456789' ) ) );

		return $value;
	}

	/**
	 * قالب‌بندی عدد قیمت با جداکننده سه‌رقمی فارسی.
	 */
	public static function price( float $amount ): string {
		return self::fa( number_format( $amount, 0, '.', '٬' ) );
	}

	/* ==========================================================================
	   نرمال‌ساز جستجو
	   ========================================================================== */

	/**
	 * خط لوله نرمال‌سازی متن جستجو/ایندکس.
	 *
	 * @param string $value متن ورودی.
	 * @return string
	 */
	public static function normalize_search( string $value ): string {
		$str = self::latin( $value );
		$str = mb_strtolower( $str, 'UTF-8' );

		// یکسان‌سازی نویسه‌های عربی و فارسی.
		$str = str_replace( array( 'ي', 'ى' ), 'ی', $str );
		$str = str_replace( 'ك', 'ک', $str );
		$str = str_replace( 'آ', 'ا', $str );

		// حذف حرکات، تشدید و نیم‌فاصله.
		$str = preg_replace( '/[\x{064B}-\x{065F}\x{0640}]/u', '', $str );

		// حذف علائم نگارشی.
		$str = preg_replace( '/[-_+\x{200C}|.()،,\/]/u', ' ', $str );

		// دیکشنری هم‌ارزی دوطرفه.
		foreach ( self::SEARCH_WORDS as $pair ) {
			$str = preg_replace( $pair[0], $pair[1], (string) $str );
		}

		// جداسازی هوشمند چسبندگی حروف و اعداد: iphone17 → iphone 17
		$str = preg_replace(
			'/(iphone|samsung|galaxy|redmi|note|poco|pro|xiaomi|airpod|macbook|watch|buds|honor|huawei|motorola|oppo|pixel)(?=[a-z0-9])/',
			'$1 ',
			(string) $str
		);

		// جداسازی عمومی حرف از عدد: a56 → a 56، m3 → m 3، s26 → s 26
		$str = preg_replace( '/([a-z])(\d)/', '$1 $2', (string) $str );

		$str = preg_replace( '/\s+/', ' ', (string) $str );

		return trim( (string) $str );
	}

	/**
	 * تطابق متن با عبارت جستجو (همه کلمات باید یافت شوند).
	 */
	public static function matches_search( string $text, string $query ): bool {
		$target = str_replace( ' ', '', self::normalize_search( $text ) );
		$terms  = array_filter( explode( ' ', self::normalize_search( $query ) ) );

		foreach ( $terms as $term ) {
			if ( ! str_contains( $target, $term ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * متن ایندکس جستجوی یک محصول (نام + نام کوتاه + برند + نامک + دسته + تراشه…).
	 *
	 * @param array $parts اجزای متن.
	 * @return string
	 */
	public static function build_index( array $parts ): string {
		return self::normalize_search( implode( ' ', array_filter( array_map( 'strval', $parts ) ) ) );
	}

	/* ==========================================================================
	   نام کوتاه و خلاصه ویژگی‌ها
	   ========================================================================== */

	/**
	 * پیرایش خودکار عنوان محصول به نام کوتاه روان فارسی.
	 *
	 * (وقتی ادمین در متاباکس کلاسیک «نام کوتاه کارت» را وارد نکرده باشد)
	 *
	 * @param string $title    عنوان کامل محصول.
	 * @param string $category نامک دسته‌بندی محصول (برای پسوند «کارکرده»).
	 * @return string
	 */
	public static function short_name( string $title, string $category = '' ): string {
		$original = $title;

		// پیرایش پیشوندهای طولانی و اضافات عنوان.
		$title = preg_replace( '/^(گوشی|موبایل|گوشی موبایل)\s*/u', '', $title );
		$title = preg_replace( '/^موبایل\s*/u', '', $title );
		$title = preg_replace( '/(?:حافظه|ظرفیت|دو سیم کارت|سازگار با دستگاه|\s+رم\s*\d+).*$/u', '', $title );
		$title = preg_replace( '/لپ تاپ مک بوک اپل مدل\s*\|/u', '', $title );
		$title = preg_replace( '/ساعت هوشمند اپل مدل\s*\|?/u', 'اپل ', $title );
		$title = preg_replace(
			'/(سامسونگ|شیائومی|آنر|هانر|اپل|نوکیا|موتورولا|هواوی)\s*،?\s*(?:مدل\s*)?(?:samsung|xiaomi|honor|apple|nokia|motorola|huawei)\b/ui',
			'$1 ',
			$title
		);
		$title = preg_replace( '/\s*،?\s*مدل\s*/u', ' ', $title );
		$title = preg_replace( '/\s*\|\s*$/u', '', $title );
		$title = preg_replace( '/[“”"″]/u', '', $title );
		$title = preg_replace( '/\s*\|\s*.*/u', '', $title );
		$title = preg_replace( '/\s*\(چین\)/u', '', $title );
		$title = preg_replace( '/گلوبال.*/u', '', $title );
		$title = trim( (string) $title );

		// ترجمه مدل‌های لاتین به فارسی.
		$title = self::fa_model( $title );
		$title = preg_replace( '/^اپل\s+آیفون/u', 'آیفون', $title );
		$title = str_replace( 'اپل اپل', 'اپل', $title );
		$title = preg_replace( '/\s+/u', ' ', (string) $title );
		$title = trim( (string) $title );

		// پسوند «کارکرده» برای دسته‌های used-*.
		if ( str_starts_with( $category, 'used-' ) && ! str_contains( $title, 'کارکرده' ) ) {
			$title .= ' کارکرده';
		}

		$result = self::fa( $title );

		return '' !== $result ? $result : self::fa( $original );
	}

	/**
	 * ترجمه کلمات کلیدی مدل لاتین به فارسی در نام کوتاه.
	 */
	private static function fa_model( string $text ): string {
		// حذف apple پیش از iphone/watch (مثل رفرنس: «اپل آیفون» ← «آیفون»).
		$text = preg_replace( '/\bapple\s+(?=iphone|watch)/iu', '', $text );
		$text = preg_replace( '/\biphone\s*/iu', 'آیفون ', $text );
		$text = preg_replace( '/\bgalaxy/iu', 'گلکسی', $text );

		$text = preg_replace_callback(
			'/\b(redmi|poco|note|ultra|plus|pro\s+max|pro|mini|lite|max|watch|air|edge|moto|series|buds|flip|fold)\b/iu',
			static function ( $m ): string {
				$key = str_replace( ' ', '', mb_strtolower( $m[1], 'UTF-8' ) );

				return self::MODEL_FA[ $key ] ?? $m[0];
			},
			$text
		);

		$text = preg_replace( '/\bmacbook/iu', 'مک‌بوک', $text );
		$text = preg_replace( '/\bapple/iu', 'اپل', $text );
		$text = preg_replace( '/\bair\s*pods?/iu', 'ایرپاد', $text );
		$text = preg_replace( '/\s+/u', ' ', (string) $text );

		return trim( (string) $text );
	}

	/**
	 * استخراج ظرفیت حافظه داخلی یا رم از عنوان/ویژگی‌ها.
	 *
	 * @param string $title عنوان محصول.
	 * @param array  $specs ویژگی‌های محصول (کلید/مقدار).
	 * @param string $field storage | ram
	 * @return string عدد به صورت رشته (مثلاً «256» یا «1» برای ۱ ترابایت).
	 */
	public static function capacity( string $title, array $specs, string $field ): string {
		$name = self::latin( $title );

		if ( 'ram' === $field ) {
			if ( preg_match( '/رم\s*[:：]?\s*([0-9]{1,2})(?!\d)/u', $name, $m ) ) {
				return $m[1];
			}
		} else {
			if ( preg_match( '/حافظه(?:\s*داخلی)?\s*[:：]?\s*(\d+)|ظرفیت\s*(\d+)\s*گیگ/u', $name, $m ) ) {
				return ( '' !== ( $m[1] ?? '' ) ) ? $m[1] : ( $m[2] ?? '' );
			}
		}

		$key     = 'ram' === $field ? 'حافظه رم' : 'حافظه داخلی';
		$attr    = $specs[ $key ] ?? '';
		$attr_la = self::latin( $attr );

		if ( preg_match( '/\d+/', $attr_la, $m ) ) {
			return $m[0];
		}

		return '';
	}

	/**
	 * خلاصه هوشمند ویژگی‌های کلیدی برای بالای صفحه تک‌محصول (حداکثر ۶ ردیف).
	 *
	 * @param array $specs ویژگی‌های محصول.
	 * @param array $extra مقادیر محاسبه‌شده: storage، ram (اختیاری).
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function details_summary( array $specs, array $extra = array() ): array {
		$storage = $extra['storage'] ?? '';
		$ram     = $extra['ram'] ?? '';

		$cam = '';
		if ( ! empty( $specs['دوربین اصلی'] ) && preg_match( '/[\d۰-۹]+(?=\s*(?:mp|مگاپیکسل))/iu', $specs['دوربین اصلی'], $m ) ) {
			$cam = self::latin( $m[0] );
		}

		$bat = '';
		if ( ! empty( $specs['باتری'] ) && preg_match( '/[\d۰-۹]{3,5}(?=\s*(?:mAh|میلی))/iu', $specs['باتری'], $m ) ) {
			$bat = self::latin( $m[0] );
		}

		$rows = array();

		$rows[] = array(
			'حافظه داخلی',
			'1' === $storage
				? '۱ ترابایت'
				: ( '' !== $storage ? self::fa( $storage ) . ' گیگابایت' : '' ),
		);
		$rows[] = array(
			'حافظه رم',
			'' !== $ram ? self::fa( $ram ) . ' گیگابایت' : '',
		);
		$rows[] = array( 'اندازه نمایشگر', $specs['اندازه نمایشگر'] ?? '' );
		$rows[] = array( 'دوربین اصلی', '' !== $cam ? self::fa( $cam ) . ' مگاپیکسل' : '' );
		$rows[] = array(
			'باتری',
			'' !== $bat ? self::price( (float) self::latin( $bat ) ) . ' میلی‌آمپرساعت' : '',
		);
		$rows[] = array( 'تراشه', $specs['تراشه'] ?? ( $specs['پردازنده'] ?? '' ) );

		$skip = array( 'شرکت سازنده', 'رنگ بندی', 'رنگ‌بندی', 'گارانتی' );

		foreach ( $specs as $key => $value ) {
			$value = (string) $value;
			$used  = false;
			foreach ( $rows as $row ) {
				if ( $row[0] === $key ) {
					$used = true;
					break;
				}
			}
			if ( $used || in_array( $key, $skip, true ) ) {
				continue;
			}
			if ( mb_strlen( $value ) < 45 ) {
				$rows[] = array( $key, $value );
			}
		}

		$result = array();
		foreach ( $rows as $row ) {
			if ( '' !== $row[1] && mb_strlen( (string) $row[1] ) < 55 ) {
				$result[] = $row;
			}
			if ( count( $result ) >= 6 ) {
				break;
			}
		}

		return $result;
	}

	/* ==========================================================================
	   رنگ‌بندی
	   ========================================================================== */

	/**
	 * تبدیل نام رنگ فارسی به کد استاندارد پالت ۲۰ رنگه جم استور.
	 *
	 * @param string $name نام رنگ.
	 * @return string کد هگزادسیمال (خالی در صورت ناشناخته بودن).
	 */
	public static function color_hex( string $name ): string {
		$map = array(
			'مشکی'     => '#242630',
			'سرمه'     => '#253c60',
			'سرمه‌ای'  => '#253c60',
			'تیره'     => '#455269',
			'آبی'      => '#89bde5',
			'نقره'     => '#c5c8cd',
			'نقره‌ای'  => '#c5c8cd',
			'طوسی'     => '#9e9e9d',
			'خاکستری'  => '#777e84',
			'گرافیت'   => '#494a4d',
			'مدادی'    => '#4a4a4d',
			'بنفش'     => '#b6a4e1',
			'یاسی'     => '#d3bbee',
			'صورتی'    => '#f9adbf',
			'سبز'      => '#80c4a7',
			'زیتونی'   => '#909979',
			'طلایی'    => '#ddbf83',
			'نارنجی'   => '#ee782d',
			'قرمز'     => '#c13645',
			'زرد'      => '#fbdd62',
			'سفید'     => '#f6f6f6',
			'تیتانیوم' => '#b6aa9c',
		);

		foreach ( $map as $key => $hex ) {
			if ( str_contains( $name, $key ) ) {
				return $hex;
			}
		}

		// کد هگزادسیمال دلخواه.
		if ( preg_match( '/^#[0-9a-fA-F]{6}$/', trim( $name ) ) ) {
			return strtolower( trim( $name ) );
		}

		return '';
	}

	/**
	 * تبدیل رشته رنگ‌های جداشده با «،» به لیست [کد, برچسب].
	 *
	 * @param string $value مقدار ویژگی رنگ.
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function color_list( string $value ): array {
		$result = array();

		// جداکننده فارسی «،» یا لاتین «,» (بسته به نحوه ثبت ویژگی رنگ).
		$items = preg_split( '/[،,]+/u', (string) $value );

		foreach ( array_filter( array_map( 'trim', (array) $items ) ) as $item ) {
			$hex = self::color_hex( $item );
			if ( $hex ) {
				$result[] = array( $hex, preg_replace( '/[a-zA-Z()\-]/u', '', $item ) );
			}
		}

		return $result;
	}
}
