<?php
/**
 * نرمال‌ساز فارسی/لاتین، نام کوتاه، خلاصه ویژگی‌ها و قالب‌بندی قیمت.
 *
 * پورت ۱به۱ منطق normalizeSearch / shortName / detailsSummary / capacity از
 * refrence/src/lib/catalog.ts با دو توسعه مستند پلن فاز ۳ گام ۲:
 *  - حروف سری پیش از عدد (ای ۵۶ ↔ a56) و جداسازی چسبندگی حرف/عدد
 *  - هم‌ارزی‌های تکمیلی دیکشنری پلن (پلاس↔plus، لایت↔lite، هواوی↔huawei)
 *
 * این کلاس خالص است (بدون وابستگی به وردپرس) تا واحد تست شود.
 *
 * @package JaamStore
 * @subpackage Catalog
 */

declare( strict_types=1 );

namespace JaamStore\Catalog;

/**
 * Normalizer.
 */
class Normalizer {

	/** تبدیل ارقام لاتین به فارسی (fa در رفرنس). */
	/**
	 * Fa.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function fa( $value ): string {
		return strtr(
			(string) $value,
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

	/** تبدیل ارقام فارسی و عربی به لاتین (latin در رفرنس). */
	/**
	 * Latin digits.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function latin_digits( $value ): string {
		return strtr(
			(string) $value,
			array(
				'۰' => '0',
				'۱' => '1',
				'۲' => '2',
				'۳' => '3',
				'۴' => '4',
				'۵' => '5',
				'۶' => '6',
				'۷' => '7',
				'۸' => '8',
				'۹' => '9',
				'٠' => '0',
				'١' => '1',
				'٢' => '2',
				'٣' => '3',
				'٤' => '4',
				'٥' => '5',
				'٦' => '6',
				'٧' => '7',
				'٨' => '8',
				'٩' => '9',
			)
		);
	}

	/**
	 * نرمال‌سازی برچسب ویژگی برای مقایسه نام‌ها (بدون دیکشنری جستجو):
	 * یکسان‌سازی ي/ك/آ، حذف نیم‌فاصله و علائم، ارقام لاتین، فاصله‌های تکراری.
	 */
	/**
	 * Normalize label.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function normalize_label( string $value ): string {
		$str = self::latin_digits( $value );
		// نیم‌فاصله (ZWNJ) به فاصله تبدیل می‌شود (نه حذف) تا «رنگ‌بندی» و «رنگ بندی» یکی شوند.
		$str = strtr(
			$str,
			array(
				'ي' => 'ی',
				'ى' => 'ی',
				'ك' => 'ک',
				'آ' => 'ا',
				'ـ' => '',
				'‌' => ' ',
			)
		);
		$str = preg_replace( '/[\x{064B}-\x{065F}]/u', '', $str );
		$str = preg_replace( '/[^\p{L}\p{N}]+/u', ' ', (string) $str );
		$str = preg_replace( '/\s+/u', ' ', (string) $str );
		return trim( (string) $str );
	}

	/** دیکشنری هم‌ارزی جستجو — ترتیب و الگوها عین searchWords در رفرنس. */
	/**
	 * Search replacements.
	 *
	 * @return array<mixed>
	 */
	private static function search_replacements(): array {
		return array(
			array( '/ای\s*فون/u', 'iphone' ),
			array( '/گلکسی/u', 'galaxy' ),
			array( '/ردمی/u', 'redmi' ),
			array( '/مک\s*بوک/u', 'macbook' ),
			array( '/ایر\s*پاد|air\s*pods?/u', 'airpod' ),
			// اصطلاحات کوتاه/عمومی فقط به‌صورت واژه مستقل جایگزین می‌شوند تا وسط
			// واژه‌های فارسی خراب نشوند (وایرلس، آلومینیوم، اولتراسونیک — ممیزی بند E).
			// مرز با نویسه‌های عربی/فارسی سنجیده می‌شود تا چسبندگی لاتین (airpodپرو) سالم بماند.
			array( '/(?<![\x{0600}-\x{06FF}])اپل(?![\x{0600}-\x{06FF}])/u', 'apple' ),
			array( '/(?<![\x{0600}-\x{06FF}])پرو(?![\x{0600}-\x{06FF}])/u', 'pro' ),
			array( '/(?<![\x{0600}-\x{06FF}])مکس(?![\x{0600}-\x{06FF}])/u', 'max' ),
			array( '/(?<![\x{0600}-\x{06FF}])مینی(?![\x{0600}-\x{06FF}])/u', 'mini' ),
			array( '/(?<![\x{0600}-\x{06FF}])اولترا(?![\x{0600}-\x{06FF}])/u', 'ultra' ),
			array( '/پوکو/u', 'poco' ),
			array( '/سامسونگ/u', 'samsung' ),
			array( '/شیایومی|شیائومی|شیاومی/u', 'xiaomi' ),
			array( '/واتچ|واچ/u', 'watch' ),
			array( '/بادز/u', 'buds' ),
			array( '/(?<![\x{0600}-\x{06FF}])(?:انر|هانر)(?![\x{0600}-\x{06FF}])/u', 'honor' ),
			array( '/پاور\s*بانک/u', 'powerbank' ),
			array( '/\bpower\s*bank/u', 'powerbank' ),
			array( '/ای\s*(?=\d)/u', 'a' ),
			array( '/اس\s*(?=\d)/u', 's' ),
			array( '/(^|\s)ا\s*(?=\d)/u', '$1a' ),
			array( '/ایکس\s*(?=\d)/u', 'x' ),
			array( '/(?<![\x{0600}-\x{06FF}])نوت(?![\x{0600}-\x{06FF}])/u', 'note' ),
			array( '/هندزفری/u', 'هدفون' ),
			array( '/موتورولا/u', 'motorola' ),
			array( '/(?<![\x{0600}-\x{06FF}])پلاس(?![\x{0600}-\x{06FF}])/u', 'plus' ),
			array( '/(?<![\x{0600}-\x{06FF}])لایت(?![\x{0600}-\x{06FF}])/u', 'lite' ),
			array( '/هواووی|هواوی/u', 'huawei' ),
			array( '/(?<![\x{0600}-\x{06FF}])ایر(?![\x{0600}-\x{06FF}])/u', 'air' ),
		);
	}

	/** نرمال‌سازی متن جستجو/ایندکس (normalizeSearch در رفرنس). */
	/**
	 * Normalize search.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function normalize_search( string $value ): string {
		// متن percent-encoded (عنوان‌های واردشده با URL-encoding) پیش از هر چیز decode می‌شود
		// تا تکه‌های %XX وارد ایندکس جستجو نشوند (ممیزی سخت‌گیرانه بند E).
		if ( false !== strpos( $value, '%' ) ) {
			$decoded = urldecode( $value );
			if ( 1 === preg_match( '//u', $decoded ) ) {
				$value = $decoded;
			}
		}
		$str = self::latin_digits( $value );
		$str = function_exists( 'mb_strtolower' ) ? mb_strtolower( $str, 'UTF-8' ) : strtolower( $str );
		$str = strtr(
			$str,
			array(
				'ي' => 'ی',
				'ى' => 'ی',
				'ك' => 'ک',
				'آ' => 'ا',
			)
		);
		$str = (string) preg_replace( '/[\x{064B}-\x{065F}ـ]/u', '', $str );
		$str = (string) preg_replace( '/[-_+\x{200C}|.()،,\/]/u', ' ', $str );

		foreach ( self::search_replacements() as $pair ) {
			$str = (string) preg_replace( $pair[0], $pair[1], $str );
		}

		// جداسازی چسبندگی کلمه‌های شناخته‌شده از ادامه (iphone17 ← iphone 17).
		$str = (string) preg_replace( '/(iphone|samsung|galaxy|redmi|note|poco|pro|xiaomi|airpod)(?=[a-z0-9])/', '$1 ', $str );
		// جداسازی عمومی چسبندگی حرف و عدد (a56 ← a 56، s26ultra ← s 26 ultra).
		$str = (string) preg_replace( '/([a-z])(\d)/', '$1 $2', $str );
		$str = (string) preg_replace( '/(\d)([a-z])/', '$1 $2', $str );
		$str = (string) preg_replace( '/\s+/u', ' ', $str );

		return trim( $str );
	}

	/** تطابق جستجو (matchesSearch در رفرنس): همه ترم‌های کوئری در متن باشند. */
	/**
	 * Matches search.
	 *
	 * @param string $text Text.
	 * @param string $query Query.
	 * @return bool
	 */
	public static function matches_search( string $text, string $query ): bool {
		$target           = str_replace( ' ', '', self::normalize_search( $text ) );
		$normalized_query = self::normalize_search( $query );
		if ( '' === $normalized_query ) {
			return true;
		}
		foreach ( explode( ' ', $normalized_query ) as $term ) {
			if ( '' !== $term && false === strpos( $target, $term ) ) {
				return false;
			}
		}
		return true;
	}

	/** تبدیل مدل لاتین به فارسی روان (faModel در رفرنس). */
	/**
	 * Fa model.
	 *
	 * @param string $title Title.
	 * @return string
	 */
	private static function fa_model( string $title ): string {
		$map = array(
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

		// مرز کلمه صریح (?<![A-Za-z0-9_]) به‌جای \b: معادل مرز اسکی رفرنس (JS)،
		// ولی مستقل از حالت بایت/UTF و UCP در PCRE — رفتار در همه محیط‌ها قطعی می‌ماند.
		$str = (string) preg_replace( '/(?<![A-Za-z0-9_])apple\s+(?=iphone|watch)/i', '', $title );
		$str = (string) preg_replace( '/(?<![A-Za-z0-9_])iphone\s*/i', 'آیفون ', $str );
		$str = (string) preg_replace( '/(?<![A-Za-z0-9_])galaxy/i', 'گلکسی', $str );
		$str = (string) preg_replace_callback(
			'/(?<![A-Za-z0-9_])(redmi|poco|note|ultra|plus|pro\s*max|pro|mini|lite|max|watch|air|edge|moto|series|buds|flip|fold)(?![A-Za-z0-9_])/i',
			static function ( array $m ) use ( $map ): string {
				$key = strtolower( preg_replace( '/\s+/', '', $m[1] ) );
				return isset( $map[ $key ] ) ? $map[ $key ] : $m[1];
			},
			$str
		);
		$str = (string) preg_replace( '/(?<![A-Za-z0-9_])macbook/i', 'مک‌بوک', $str );
		$str = (string) preg_replace( '/(?<![A-Za-z0-9_])apple/i', 'اپل', $str );
		$str = (string) preg_replace( '/(?<![A-Za-z0-9_])air\s*pods?/i', 'ایرپاد', $str );
		$str = (string) preg_replace( '/\s+/u', ' ', $str );

		return trim( $str );
	}

	/**
	 * نام کوتاه کارت (shortName در رفرنس، بدون نگاشت هاردکد آی‌دی‌های آرشیو).
	 *
	 * @param string $title          عنوان کامل محصول.
	 * @param string $category_slug  اسلاگ دسته اصلی (برای پسوند کارکرده).
	 */
	/**
	 * Short name.
	 *
	 * @param string $title Title.
	 * @param string $category_slug Category slug.
	 * @return string
	 */
	public static function short_name( string $title, string $category_slug = '' ): string {
		$str = $title;
		$str = (string) preg_replace( '/^(گوشی موبایل|گوشی|موبایل)\s*/u', '', $str );
		$str = (string) preg_replace( '/^(موبایل)\s*/u', '', $str );
		$str = (string) preg_replace( '/(حافظه|ظرفیت|دو سیم کارت|سازگار با دستگاه|\s+رم\s*\d+).*$/u', '', $str );
		$str = (string) preg_replace( '/لپ تاپ مک بوک اپل مدل\s*\|/u', '', $str );
		$str = (string) preg_replace( '/ساعت هوشمند اپل مدل\s*\|?/u', 'اپل ', $str );
		$str = (string) preg_replace(
			'/(سامسونگ|شیائومی|آنر|هانر|اپل|نوکیا|موتورولا|هواوی)\s*،?\s*(?:مدل\s*)?(?:samsung|xiaomi|honor|apple|nokia|motorola|huawei)(?![A-Za-z0-9_])/iu',
			'$1 ',
			$str
		);
		$str = (string) preg_replace( '/\s*،?\s*مدل\s*/u', ' ', $str );
		$str = (string) preg_replace( '/\s*\|\s*$/u', '', $str );
		$str = strtr(
			$str,
			array(
				'“' => '',
				'”' => '',
				'"' => '',
				'″' => '',
			)
		);
		$str = (string) preg_replace( '/\s*\|\s*.*/u', '', $str );
		$str = (string) preg_replace( '/\s*\(چین\)/u', '', $str );
		$str = (string) preg_replace( '/گلوبال.*/u', '', $str );
		$str = trim( $str );

		$used  = ( 0 === strpos( $category_slug, 'used-' ) && false === strpos( $str, 'کارکرده' ) );
		$model = self::fa_model( $str . ( $used ? ' کارکرده' : '' ) );
		$model = (string) preg_replace( '/^اپل\s+آیفون/u', 'آیفون', $model );
		$model = (string) preg_replace( '/اپل اپل/u', 'اپل', $model );
		$model = (string) preg_replace( '/\s+/u', ' ', $model );
		$model = trim( $model );
		// جداکننده‌های انتهایی باقی‌مانده از پیرایش (•، |، ویرگول و...) را هم حذف کن.
		$model = trim( (string) preg_replace( '#[\s•|،\-/]+$#u', '', $model ) );

		return '' !== $model ? self::fa( $model ) : self::fa( $title );
	}

	/** استخراج ظرفیت از عنوان/مشخصات (capacity در رفرنس). خروجی '' یا رشته عدد لاتین. */
	/**
	 * Capacity.
	 *
	 * @param string       $name Name.
	 * @param array<mixed> $specs Specs.
	 * @param string       $field Field.
	 * @return string
	 */
	public static function capacity( string $name, array $specs = array(), string $field = 'storage' ): string {
		$latin_name = self::latin_digits( $name );
		$pattern    = 'storage' === $field
			? '/حافظه(?:\s*داخلی)?\s*[:：]?\s*(\d+)|ظرفیت\s*(\d+)\s*گیگ/u'
			: '/رم\s*[:：]?\s*([0-9]{1,2})(?!\d)/u';

		if ( preg_match( $pattern, $latin_name, $m ) ) {
			if ( ! empty( $m[1] ) ) {
				return $m[1];
			}
			if ( ! empty( $m[2] ) ) {
				return $m[2];
			}
		}

		$key   = 'ram' === $field ? 'حافظه رم' : 'حافظه داخلی';
		$value = isset( $specs[ $key ] ) ? self::latin_digits( (string) $specs[ $key ] ) : '';
		if ( preg_match( '/\d+/', $value, $m ) ) {
			return $m[0];
		}
		return '';
	}

	/**
	 * خلاصه ویژگی‌های کلیدی بالای صفحه محصول (detailsSummary در رفرنس).
	 * $storage/$ram به سبک capacity رفرنس‌اند ('1' یعنی ۱ ترابایت) یا خالی؛
	 * مقدار استانداردشده گیگابایتی 1024 هم به‌عنوان ۱ ترابایت نمایش داده می‌شود.
	 *
	 * @return array<int, array{0:string,1:string}>
	 */
	/**
	 * Details summary.
	 *
	 * @param array<mixed> $specs Specs.
	 * @param string       $storage Storage.
	 * @param string       $ram Ram.
	 * @return array<mixed>
	 */
	public static function details_summary( array $specs, string $storage = '', string $ram = '' ): array {
		$cam = '';
		if ( ! empty( $specs['دوربین اصلی'] ) && preg_match( '/[\d۰-۹]+(?=\s*(?:mp|مگاپیکسل))/iu', (string) $specs['دوربین اصلی'], $m ) ) {
			$cam = $m[0];
		}
		$bat = '';
		if ( ! empty( $specs['باتری'] ) && preg_match( '/[\d۰-۹]{3,5}(?=\s*(?:mAh|میلی))/iu', (string) $specs['باتری'], $m ) ) {
			$bat = $m[0];
		}

		$is_tb = ( '1' === $storage || '1024' === $storage );
		$rows  = array(
			array( 'حافظه داخلی', $is_tb ? '۱ ترابایت' : ( '' !== $storage ? self::latin_digits( $storage ) . ' گیگابایت' : '' ) ),
			array( 'حافظه رم', '' !== $ram ? self::latin_digits( $ram ) . ' گیگابایت' : '' ),
			array( 'اندازه نمایشگر', isset( $specs['اندازه نمایشگر'] ) ? (string) $specs['اندازه نمایشگر'] : '' ),
			array( 'دوربین اصلی', '' !== $cam ? $cam . ' مگاپیکسل' : '' ),
			array( 'باتری', '' !== $bat ? self::format_price( (float) self::latin_digits( $bat ) ) . ' میلی‌آمپرساعت' : '' ),
			array( 'تراشه', isset( $specs['تراشه'] ) && '' !== (string) $specs['تراشه'] ? (string) $specs['تراشه'] : ( isset( $specs['پردازنده'] ) ? (string) $specs['پردازنده'] : '' ) ),
		);

		foreach ( $specs as $key => $value ) {
			$value = (string) $value;
			$known = false;
			foreach ( $rows as $row ) {
				if ( $row[0] === $key ) {
					$known = true;
					break;
				}
			}
			if ( ! $known && self::str_length( $value ) < 45
				&& ! in_array( $key, array( 'شرکت سازنده', 'رنگ بندی', 'گارانتی' ), true )
			) {
				$rows[] = array( (string) $key, $value );
			}
		}

		$out = array();
		foreach ( $rows as $row ) {
			if ( '' !== $row[1] && self::str_length( $row[1] ) < 55 ) {
				$out[] = array( $row[0], self::fa( $row[1] ) );
			}
			if ( count( $out ) >= 6 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Str length.
	 *
	 * @param string $value Value.
	 * @return int
	 */
	private static function str_length( string $value ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
	}

	/** قالب‌بندی قیمت با جداکننده سه‌رقمی فارسی (formatPrice در رفرنس). */
	/**
	 * Format price.
	 *
	 * @param mixed $amount Amount.
	 * @return string
	 */
	public static function format_price( $amount ): string {
		$number = number_format( (float) $amount, 0, '.', ',' );
		$number = str_replace( ',', '٬', $number );
		return self::fa( $number );
	}

	/**
	 * مارکاپ قیمت (Money در رفرنس + تبدیل ریال به تومان).
	 * اگر $in_toman=true باشد مبلغ تومان فرض می‌شود و تبدیل انجام نمی‌شود
	 * (خروجی ProductAdapter همین حالت را دارد).
	 */
	/**
	 * Money html.
	 *
	 * @param mixed  $amount Amount.
	 * @param bool   $in_toman In toman.
	 * @param string $currency Currency.
	 * @return string
	 */
	public static function money_html( $amount, bool $in_toman = false, string $currency = '' ): string {
		$value = (float) $amount;
		if ( '' === $currency && function_exists( 'get_woocommerce_currency' ) ) {
			$currency = (string) get_woocommerce_currency();
		}
		if ( ! $in_toman && 'IRR' === strtoupper( $currency ) ) {
			$value = $value / 10;
		}
		return '<span class="money"><b>' . self::format_price( $value ) . '</b> <small>تومان</small></span>';
	}

	/** برچسب وضعیت خرید روی کارت (priceLabel در رفرنس). */
	/**
	 * Price label.
	 *
	 * @param bool  $can_order Can order.
	 * @param bool  $in_stock In stock.
	 * @param mixed $price Price.
	 * @return string
	 */
	public static function price_label( bool $can_order, bool $in_stock, $price ): string {
		if ( $can_order ) {
			return self::format_price( $price ) . ' تومان';
		}
		return $in_stock ? 'استعلام قیمت' : 'ناموجود';
	}
}
