<?php
/**
 * استخراج فهرست مطالب (TOC) و زمان مطالعه از محتوای ویرایشگر کلاسیک.
 *
 * پلن فاز ۲ گام ۳ (پرچم فعال‌سازی در ArticleMetaBox) و فاز ۷ (رندر کامل):
 * تیترهای H2/H3 متن مقاله مبنای TOC هستند. زمان مطالعه دستی متاباکس
 * اولویت دارد؛ در غیر این صورت تعداد کلمات ÷ ۲۰۰ (حداقل ۱ دقیقه).
 *
 * @package JaamStore
 * @subpackage Magazine
 */

declare( strict_types=1 );

namespace JaamStore\Magazine;

use JaamStore\Admin\MetaBoxes\ArticleMetaBox;

/**
 * Content parser.
 */
class ContentParser {

	/** زمان مطالعه: متای دستی ← محاسبه از متن. */
	/**
	 * Reading time.
	 *
	 * @param int    $post_id Post id.
	 * @param string $content Content.
	 * @return int
	 */
	public static function reading_time( int $post_id, string $content = '' ): int {
		$manual = trim( ArticleMetaBox::reading_time_value( $post_id ) );
		if ( '' !== $manual && (int) $manual > 0 ) {
			return (int) $manual;
		}
		return self::reading_time_from_content( $content );
	}

	/**
	 * Reading time from content.
	 *
	 * @param string $content Content.
	 * @return int
	 */
	public static function reading_time_from_content( string $content ): int {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $content ) ) );
		if ( '' === $text ) {
			return 1;
		}
		$words = count( preg_split( '/\s+/u', $text ) );
		return max( 1, (int) ceil( $words / 200 ) );
	}

	/**
	 * استخراج TOC از H2/H3.
	 *
	 * @return array<int, array{level:int, text:string, id:string}>
	 */
	/**
	 * Toc from content.
	 *
	 * @param string $content Content.
	 * @return array
	 */
	public static function toc_from_content( string $content ): array {
		$toc = array();
		if ( ! preg_match_all( '/<(h[23])([^>]*)>(.*?)<\/h[23]>/is', $content, $matches, PREG_SET_ORDER ) ) {
			return $toc;
		}
		$used_ids = array();
		foreach ( $matches as $match ) {
			$level = 'h3' === strtolower( $match[1] ) ? 3 : 2;
			$text  = trim( (string) preg_replace( '/\s+/u', ' ', str_replace( "\u{00A0}", ' ', html_entity_decode( wp_strip_all_tags( $match[3] ), ENT_QUOTES, 'UTF-8' ) ) ) );
			if ( '' === $text ) {
				continue;
			}
			// تیتر دارای id آماده (مثلاً درج‌شده دستی یا افزونه سئو): همان id در TOC می‌آید
			// تا لینک TOC دقیقاً به همان تیتر برسد (add_heading_ids هم آن را دست نمی‌زند).
			$id = '';
			if ( preg_match( '/\bid\s*=\s*"([^"]+)"/i', $match[2], $id_match ) || preg_match( "/\bid\s*=\s*'([^']+)'/i", $match[2], $id_match ) ) {
				$id = $id_match[1];
			}
			if ( '' === $id ) {
				$id = self::slugify_heading( $text );
			}
			if ( '' === $id ) {
				$id = 'heading-' . ( count( $toc ) + 1 );
			}
			$base   = $id;
			$suffix = 2;
			while ( isset( $used_ids[ $id ] ) ) {
				$id = $base . '-' . $suffix;
				++$suffix;
			}
			$used_ids[ $id ] = true;
			$toc[]           = array(
				'level' => $level,
				'text'  => $text,
				'id'    => $id,
			);
		}
		return $toc;
	}

	/** اسلاگ یکتای لاتین از متن تیتر (فارسی: transliteration نمی‌شود؛ fallback شمارنده در فراخواننده). */
	/**
	 * Slugify heading.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function slugify_heading( string $text ): string {
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		$text = (string) preg_replace( '/[^a-z0-9]+/', '-', $text );
		$text = trim( $text, '-' );
		return $text;
	}

	/**
	 * گروه‌بندی آکاردئونی محتوا روی تیترهای H2/H3 (فاز ۷ — قوانین از ادیتور کلاسیک).
	 *
	 * هر تیتر آغاز یک گروه است؛ بدنه هر گروه HTML بین تیتر تا تیتر بعدی.
	 * بدون تیتر: یک گروه بدون عنوان با کل محتوا. محتوای خالی ← آرایه خالی.
	 *
	 * @return array<int, array{title:string, body:string}>
	 */
	/**
	 * Accordion groups from content.
	 *
	 * @param string $content Content.
	 * @return array
	 */
	public static function accordion_groups_from_content( string $content ): array {
		if ( '' === trim( $content ) ) {
			return array();
		}
		if ( ! preg_match_all( '/<h[23][^>]*>(.*?)<\/h[23]>/is', $content, $matches, PREG_OFFSET_CAPTURE ) ) {
			return array(
				array(
					'title' => '',
					'body'  => $content,
				),
			);
		}

		$groups  = array();
		$pos     = 0;
		$current = null;
		foreach ( $matches[0] as $idx => $full ) {
			$offset = (int) $full[1];
			$before = substr( $content, $pos, $offset - $pos );
			if ( null === $current ) {
				if ( '' !== trim( $before ) ) {
					$groups[] = array(
						'title' => '',
						'body'  => $before,
					);
				}
			} else {
				$current['body'] = $before;
				$groups[]        = $current;
			}
			$title   = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $matches[1][ $idx ][0] ) ) );
			$current = array(
				'title' => $title,
				'body'  => '',
			);
			$pos     = $offset + strlen( (string) $full[0] );
		}
		if ( null !== $current ) {
			$current['body'] = substr( $content, $pos );
			$groups[]        = $current;
		}

		return array_values(
			array_filter(
				$groups,
				static function ( array $group ): bool {
					return '' !== trim( $group['title'] ) || '' !== trim( wp_strip_all_tags( $group['body'] ) );
				}
			)
		);
	}

	/** افزودن id به تیترهای H2/H3 محتوا بر اساس TOC (برای anchorهای TOC). */
	/**
	 * Add heading ids.
	 *
	 * @param string $content Content.
	 * @param array  $toc Toc.
	 * @return string
	 */
	public static function add_heading_ids( string $content, array $toc ): string {
		if ( ! $toc ) {
			return $content;
		}
		$index = 0;
		return (string) preg_replace_callback(
			'/<(h[23])(\s[^>]*)?>(.*?)<\/h[23]>/is',
			static function ( array $matches ) use ( $toc, &$index ): string {
				$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $matches[3] ) ) );
				if ( '' === $text ) {
					return $matches[0];
				}
				if ( ! isset( $toc[ $index ] ) ) {
					return $matches[0];
				}
				$id = $toc[ $index ]['id'];
				$index++;
				$attrs = isset( $matches[2] ) ? (string) $matches[2] : '';
				if ( false !== strpos( $attrs, 'id=' ) ) {
					return $matches[0];
				}
				return '<' . $matches[1] . ' id="' . $id . '"' . $attrs . '>' . $matches[3] . '</' . $matches[1] . '>';
			},
			$content
		);
	}
}
