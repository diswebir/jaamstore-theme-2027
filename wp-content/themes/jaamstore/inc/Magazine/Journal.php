<?php
declare(strict_types=1);
namespace JaamStore\Magazine;

/** Configure article listings, search and Persian dates. */
final class Journal {

	/** Read the bounded journal search phrase. */
	public static function search(): string {
		return wp_html_excerpt(
			\JaamStore\PublicQuery::text( 'article_q' ),
			120,
			'',
		);
	}
	/** Register the hooks and filters for this service. */
	public static function register(): void {
		add_action(
			'pre_get_posts',
			static function ( $query ) {
				if ( is_admin() || ! $query->is_main_query() || $query->is_feed() ) {
					return;
				}
				if ( $query->is_home() && get_option( 'show_on_front' ) !== 'page' ) {
					return;
				}
				if (
				! $query->is_home() &&
				! $query->is_category() &&
				! $query->is_tag() &&
				! $query->is_author() &&
				! $query->is_date()
				) {
					return;
				}
				$post_type = $query->get( 'post_type' );
				if ( $post_type && 'post' !== $post_type && array( 'post' ) !== $post_type ) {
					return;
				}
				self::configure( $query, $query->is_home() && get_option( 'show_on_front' ) === 'page' );
			}
		);
		add_action(
			'wp_enqueue_scripts',
			static function () {
				if (
				( is_home() && ! is_front_page() ) ||
				is_category() ||
				is_tag() ||
				is_author() ||
				is_date() ||
				is_singular( 'post' ) ||
				( get_option( 'page_for_posts' ) && is_page( (int) get_option( 'page_for_posts' ) ) )
				) {
					$file = 'assets/js/journal.js';
					wp_enqueue_script_module(
						'jaam-journal',
						get_theme_file_uri( $file ),
						array(),
						\JaamStore\Setup\Enqueue::asset_ver( $file ),
					);
				}
				if ( is_singular( 'post' ) && comments_open() && get_option( 'thread_comments' ) ) {
					wp_enqueue_script( 'comment-reply' );
				}
			}
		);
	}
	/** Apply journal filters to an archive query. */
	public static function configure( \WP_Query $query, bool $blog ): void {
		$query->set( 'post_type', 'post' );
		$query->set( 'post_status', 'publish' );
		$query->set( 'has_password', false );
		$query->set( 'ignore_sticky_posts', true );
		$search = self::search();
		if ( '' !== $search ) {
			$query->set( 's', $search );
		} elseif ( $blog ) {
			$ids = get_posts(
				array(
					'fields'       => 'ids',
					'post_type'    => 'post',
					'numberposts'  => 1,
					'has_password' => false,
					'meta_key'     => '_jaam_is_featured_post',
					'meta_value'   => '1',
					'orderby'      => array(
						'date' => 'DESC',
						'ID'   => 'DESC',
					),
				)
			);
			if ( $ids ) {
				$query->set( 'jaam_featured', (int) $ids[0] );
				$query->set( 'post__not_in', array_merge( (array) $query->get( 'post__not_in', array() ), $ids ) );
			}
		}
	}
	/** Format a publication date for the Persian calendar via PersianDate. */
	public static function date( string $date ): string {
		if (
			! preg_match( '/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $date, $m ) ||
			! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] )
		) {
			return '';
		}
		return \JaamStore\Commerce\PersianDate::format_parts( 'j F Y', (int) $m[1], (int) $m[2], (int) $m[3], 0, 0, 0, 0, true );
	}
}
