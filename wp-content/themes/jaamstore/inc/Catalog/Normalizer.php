<?php
declare(strict_types=1);
namespace JaamStore\Catalog;

/** Canonicalize Persian text, digits and catalog specifications. */
final class Normalizer {

	private const FA = array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' );
	private const AR = array( '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' );

	/** Convert Arabic and Persian digits to ASCII. */
	public static function latin( string $value ): string {
		return str_replace( self::FA, str_split( '0123456789' ), str_replace( self::AR, str_split( '0123456789' ), $value ) );
	}

	/** Render decimal digits in Persian. */
	public static function fa( string $value ): string {
		return str_replace( str_split( '0123456789' ), self::FA, self::latin( $value ) );
	}

	/** Lowercase UTF-8 text without requiring the optional mbstring extension. */
	public static function lower( string $value ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
	}

	/** Normalize Persian and Latin catalog search terms. */
	public static function search( string $text ): string {
		$text = strtr(
			strtolower( self::latin( $text ) ),
			array(
				'ي' => 'ی',
				'ى' => 'ی',
				'ك' => 'ک',
				'آ' => 'ا',
			)
		);
		$text = preg_replace( '/[\x{064B}-\x{065F}ـ]/u', '', $text );
		$text = preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $text );
		$text = preg_replace(
			array(
				'~ای *فون|i +phone~u',
				'~مک *بوک|mac +book~u',
				'~ایر *پاد|air *pods?~u',
				'~پاور *بانک|power +bank~u',
				'~هندز *فری|هدفون|headphones?~u',
			),
			array( ' iphone ', ' macbook ', ' airpod ', ' powerbank ', ' headphone ' ),
			$text,
		);
		$text = preg_replace( '/ساعت *هوشمند|smart *watch/u', 'watch', $text );
		$text = preg_replace( '/(?<!\p{L})انر(?!\p{L})/u', 'honor', $text );
		$text = strtr(
			$text,
			array(
				'اپل'      => 'apple',
				'سامسونگ'  => 'samsung',
				'گلکسی'    => 'galaxy',
				'شیائومی'  => 'xiaomi',
				'شیایومی'  => 'xiaomi',
				'شیاومی'   => 'xiaomi',
				'ردمی'     => 'redmi',
				'پوکو'     => 'poco',
				'هانر'     => 'honor',
				'هواوی'    => 'huawei',
				'هواووی'   => 'huawei',
				'موتورولا' => 'motorola',
				'واتچ'     => 'watch',
				'واچ'      => 'watch',
				'بادز'     => 'buds',
				'پرو'      => 'pro',
				'مکس'      => 'max',
				'اولترا'   => 'ultra',
				'پلاس'     => 'plus',
				'مینی'     => 'mini',
				'لایت'     => 'lite',
				'نوت'      => 'note',
				'ایر'      => 'air',
			)
		);
		$text = preg_replace(
			array( '/(?<!\p{L})(?:ای|ا) *(?=\d)/u', '/(?<!\p{L})اس *(?=\d)/u', '/(?<!\p{L})ایکس *(?=\d)/u' ),
			array( 'a', 's', 'x' ),
			$text,
		);
		$text = preg_replace( '/(?<=\p{L})(?=\d)|(?<=\d)(?=\p{L})/u', ' ', $text );
		return trim( preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Extract unique storage capacities in gigabytes (requiring explicit units unless $allow_bare is true).
	 *
	 * @return list<int>
	 */
	public static function capacities( string $text, bool $allow_bare = false ): array {
		$latin   = self::latin( $text );
		$pattern = $allow_bare
			? '/(\d+)\s*(tb|ترابایت|ترا|gb|گیگابایت|گیگ)?(?![\p{L}\p{N}])/iu'
			: '/(\d+)\s*(tb|ترابایت|ترا|gb|گیگابایت|گیگ)(?![\p{L}\p{N}])/iu';
		preg_match_all( $pattern, $latin, $matches, PREG_SET_ORDER );
		$values = array();
		foreach ( $matches as $match ) {
			if ( strlen( $match[1] ) > 6 ) {
				continue;
			}
			$unit = self::lower( $match[2] ?? '' );
			$mult = in_array( $unit, array( 'tb', 'ترابایت', 'ترا' ), true ) ? 1024 : 1;
			$gb   = (int) $match[1] * $mult;
			if ( $gb > 0 ) {
				$values[] = $gb;
			}
		}
		return array_values( array_unique( $values ) );
	}

	/** Strip redundant catalog wording from a product title. */
	public static function short_name( string $title ): string {
		$name   = preg_replace(
			'/^(?:گوشی(?:\s+موبایل)?|تلفن همراه)\s+|(?:دو|۲|2)\s*سیم[‌ ]*کارت|\bمدل\b|(?:ظرفیت|حافظه داخلی|\|).*$/u',
			' ',
			$title,
		);
		$models = array(
			'iphone'  => 'آیفون',
			'galaxy'  => 'گلکسی',
			'samsung' => 'سامسونگ',
			'xiaomi'  => 'شیائومی',
			'redmi'   => 'ردمی',
			'poco'    => 'پوکو',
			'macbook' => 'مک‌بوک',
			'apple'   => 'اپل',
			'pro'     => 'پرو',
			'max'     => 'مکس',
			'ultra'   => 'اولترا',
			'plus'    => 'پلاس',
			'mini'    => 'مینی',
			'lite'    => 'لایت',
			'note'    => 'نوت',
			'air'     => 'ایر',
		);
		$name   = preg_replace_callback(
			'/[a-z]+/i',
			static fn( $m ) => $models[ strtolower( $m[0] ) ] ?? $m[0],
			$name,
		);
		$name   = preg_replace( '/اپل\s*آیفون/u', 'آیفون', $name );
		$name   = preg_replace( '/(?<!\p{L})(شیائومی|سامسونگ|اپل|هواوی|هانر|موتورولا|نوکیا|اوپو|ناتینگ|ویکو|داریا|ردمی|پوکو|گلکسی|آیفون)\s+\1(?!\p{L})/u', '$1', $name );
		return self::fa( \JaamStore\Meta::populated( trim( preg_replace( '/\s+/u', ' ', $name ), ' -,' ) ) ?? $title );
	}

	/**
	 * Select up to six distinct short specifications.
	 *
	 * @param array<string,mixed> $attributes
	 * @return array<string,string>
	 */
	public static function details_summary( array $attributes ): array {
		$specs = array();
		foreach ( $attributes['groups'] as $group ) {
			$specs += $group;
		}
		$preferred = array(
			'حافظه داخلی'    => $attributes['storage'],
			'حافظه رم'       => $attributes['ram'],
			'اندازه نمایشگر' => $specs['اندازه نمایشگر'] ?? '',
			'دوربین اصلی'    => $specs['دوربین اصلی'] ?? '',
			'باتری'          => $specs['باتری'] ?? '',
			'تراشه'          => $specs['تراشه'] ?? ( $specs['پردازنده'] ?? '' ),
		);
		$result    = array();
		foreach ( array_filter( $preferred, static fn( $value ): bool => strlen( $value ) > 0 ) + $specs as $key => $value ) {
			if (
				'' === $value ||
				in_array( self::fa( $value ), $result, true ) ||
				preg_match( '/^.{46}/us', $value )
			) {
				continue;
			}
			$result[ $key ] = self::fa( $value );
			if ( count( $result ) === 6 ) {
				break;
			}
		}
		return $result;
	}
}
