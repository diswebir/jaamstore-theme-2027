<?php
/**
 * ارائه‌دهنده مقاله (فاز ۷ گام ۱ — منطق ArticleCard/ArticleDetail رفرنس):
 * چکیده پاک‌سازی‌شده، دسته اصلی، تاریخ شمسی انتشار، مقاله ویژه و مطالب مرتبط.
 *
 * @package JaamStore
 * @subpackage Magazine
 */

declare( strict_types=1 );

namespace JaamStore\Magazine;

use JaamStore\Admin\MetaBoxes\ArticleMetaBox;
use JaamStore\Catalog\Normalizer;

/**
 * Article presenter.
 */
final class ArticlePresenter {

	/**
	 * پاک‌سازی چکیده عین رفرنس: حذف ایموجی‌های نمایشی، یک‌دست‌سازی فاصله‌ها و ارقام فارسی.
	 */
	/**
	 * Clean excerpt.
	 *
	 * @param string $raw Raw.
	 * @return string
	 */
	public static function clean_excerpt( string $raw ): string {
		$text = str_replace( array( '🔥', '✨' ), '', $raw );
		$text = (string) preg_replace( '/\s+/u', ' ', $text );
		return Normalizer::fa( trim( $text ) );
	}

	/** چکیده مقاله (حداکثر $words واژه)؛ بدون نقطه‌چین انتهایی (کارت خودش اضافه می‌کند). */
	/**
	 * Excerpt for post.
	 *
	 * @param int $post_id Post id.
	 * @param int $words Words.
	 * @return string
	 */
	public static function excerpt_for_post( int $post_id, int $words = 18 ): string {
		$raw = '';
		if ( function_exists( 'get_the_excerpt' ) ) {
			// phpcs:ignore WordPress.WP.GetTheExcerpt -- در حلقه، پست جاری هم کار می‌کند.
			$raw = (string) get_the_excerpt( $post_id );
		}
		if ( '' === trim( $raw ) && function_exists( 'get_post' ) ) {
			$post = get_post( $post_id );
			if ( is_object( $post ) ) {
				$raw = (string) ( $post->post_excerpt ?? ( $post->post_content ?? '' ) );
			}
		}

		$text = self::clean_excerpt( wp_strip_all_tags( $raw ) );

		return self::trim_words( $text, $words );
	}

	/** برش واژه‌ای ساده (وقتی wp_trim_words در دسترس نیست). */
	/**
	 * Trim words.
	 *
	 * @param string $text Text.
	 * @param int    $words Words.
	 * @return string
	 */
	private static function trim_words( string $text, int $words ): string {
		if ( $words <= 0 || '' === $text ) {
			return $text;
		}
		if ( function_exists( 'wp_trim_words' ) ) {
			return (string) wp_trim_words( $text, $words, '' );
		}
		$parts = preg_split( '/\s+/u', $text );
		if ( ! $parts || count( $parts ) <= $words ) {
			return $text;
		}
		return implode( ' ', array_slice( $parts, 0, $words ) );
	}

	/**
	 * دسته اصلی نوشته (اولین ترم category).
	 *
	 * @return array{term_id:int,name:string,url:string}
	 */
	/**
	 * Primary category.
	 *
	 * @param int $post_id Post id.
	 * @return array
	 */
	public static function primary_category( int $post_id ): array {
		$empty = array(
			'term_id' => 0,
			'name'    => '',
			'url'     => '',
		);
		if ( $post_id <= 0 || ! function_exists( 'get_the_terms' ) ) {
			return $empty;
		}
		$terms = get_the_terms( $post_id, 'category' );
		if ( ! $terms || ( function_exists( 'is_wp_error' ) && is_wp_error( $terms ) ) || ! is_array( $terms ) ) {
			return $empty;
		}
		$term = $terms[0];
		if ( ! is_object( $term ) ) {
			return $empty;
		}
		$url = '';
		if ( function_exists( 'get_term_link' ) ) {
			$link = get_term_link( $term );
			$url  = is_string( $link ) ? $link : '';
		}
		return array(
			'term_id' => isset( $term->term_id ) ? (int) $term->term_id : 0,
			'name'    => isset( $term->name ) ? (string) $term->name : '',
			'url'     => $url,
		);
	}

	/** برچسب تاریخ شمسی انتشار مقاله (رشته خالی اگر تاریخ نباشد). */
	/**
	 * Date label.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function date_label( int $post_id ): string {
		$ymd = '';
		if ( $post_id > 0 && function_exists( 'get_post_time' ) ) {
			$ymd = (string) get_post_time( 'Y-m-d', false, $post_id );
		}
		if ( '' === $ymd && function_exists( 'get_post' ) ) {
			$post = get_post( $post_id );
			if ( is_object( $post ) && ! empty( $post->post_date ) ) {
				$ymd = substr( (string) $post->post_date, 0, 10 );
			}
		}
		return JalaliDate::format_ymd( $ymd );
	}

	/**
	 * اولین مقاله ویژه (متای `_jaam_is_featured_post`) در میان نامزدها؛ ۰ اگر هیچ‌کدام.
	 *
	 * @param array<int,mixed> $candidate_ids
	 */
	/**
	 * Featured post id.
	 *
	 * @param array $candidate_ids Candidate ids.
	 * @return int
	 */
	public static function featured_post_id( array $candidate_ids ): int {
		foreach ( $candidate_ids as $id ) {
			$id = (int) $id;
			if ( $id > 0 && ArticleMetaBox::is_featured( $id ) ) {
				return $id;
			}
		}
		return 0;
	}

	/**
	 * شناسه مطالب هم‌دسته (به‌جز خودش) برای بخش «مطالب مرتبط».
	 *
	 * @return int[]
	 */
	/**
	 * Related post ids.
	 *
	 * @param int $post_id Post id.
	 * @param int $count Count.
	 * @return array
	 */
	public static function related_post_ids( int $post_id, int $count = 3 ): array {
		if ( $post_id <= 0 || ! class_exists( 'WP_Query' ) ) {
			return array();
		}
		$term_ids = array();
		if ( function_exists( 'wp_get_post_terms' ) ) {
			$terms = wp_get_post_terms( $post_id, 'category', array( 'fields' => 'ids' ) );
			if ( is_array( $terms ) ) {
				$term_ids = array_map( 'intval', $terms );
			}
		}
		if ( ! $term_ids && function_exists( 'get_the_terms' ) ) {
			$terms = get_the_terms( $post_id, 'category' );
			if ( is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					if ( is_object( $term ) && isset( $term->term_id ) ) {
						$term_ids[] = (int) $term->term_id;
					}
				}
			}
		}

		$args = array(
			'post_type'           => 'post',
			'post_status'         => 'publish',
			'posts_per_page'      => max( 1, $count ),
			'post__not_in'        => array( $post_id ),
			'ignore_sticky_posts' => true,
			'fields'              => 'ids',
			'no_found_rows'       => true,
		);
		if ( $term_ids ) {
			$args['category__in'] = $term_ids;
		}

		$query = new \WP_Query( $args );
		$ids   = isset( $query->posts ) && is_array( $query->posts ) ? $query->posts : array();
		return array_values( array_map( 'intval', $ids ) );
	}
}
