<?php
declare(strict_types=1);
namespace JaamStore\Magazine;
use JaamStore\Meta;
use JaamStore\Catalog\Normalizer;

/** Configure article listings, search and Persian dates. */
final class Journal {

    /** Read the bounded journal search phrase. */
    public static function search(): string {
        return wp_html_excerpt(
            sanitize_text_field( wp_unslash( Meta::text( $_GET['article_q'] ?? '' ) ) ),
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
                if ( $query->get( 'post_type' ) && $query->get( 'post_type' ) !== 'post' ) {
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
                        filemtime( get_theme_file_path( $file ) ),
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
        if ( $search !== '' ) {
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
    // Convert the publication date in the site's timezone using Gregorian day cycles.
    /** Format a publication date for the Persian calendar. */
    public static function date( string $date ): string {
        if (
            ! preg_match( '/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $date, $m ) ||
            ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] )
        ) {
            return '';
        }
        if ( class_exists( \IntlDateFormatter::class ) ) {
            $formatter = new \IntlDateFormatter( 'fa_IR@calendar=persian', 0, 0, 'UTC', \IntlDateFormatter::TRADITIONAL, 'd MMMM y' );
            $formatted = $formatter->format( new \DateTimeImmutable( $date, new \DateTimeZone( 'UTC' ) ) );
            if ( $formatted ) {
                return $formatted;
            }
        }
        [$year, $month, $day] = array_map( 'intval', explode( '-', $date ) );
        $offset               = array( 0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334 );
        $leap                 = $month > 2 ? $year + 1 : $year;
        $days                 =
            355666 +
            365 * $year +
            intdiv( $leap + 3, 4 ) -
            intdiv( $leap + 99, 100 ) +
            intdiv( $leap + 399, 400 ) +
            $day +
            $offset[ $month - 1 ];
        $jy                   = -1595 + 33 * intdiv( $days, 12053 );
        $days                %= 12053;
        $jy                  += 4 * intdiv( $days, 1461 );
        $days                %= 1461;
        if ( $days > 365 ) {
            $jy  += intdiv( $days - 1, 365 );
            $days = ( $days - 1 ) % 365;
        }
        $jm    = $days < 186 ? intdiv( $days, 31 ) : 6 + intdiv( $days - 186, 30 );
        $jd    = 1 + ( $days < 186 ? $days % 31 : ( $days - 186 ) % 30 );
        $names = array(
            __( 'فروردین', 'jaamstore' ),
            __( 'اردیبهشت', 'jaamstore' ),
            __( 'خرداد', 'jaamstore' ),
            __( 'تیر', 'jaamstore' ),
            __( 'مرداد', 'jaamstore' ),
            __( 'شهریور', 'jaamstore' ),
            __( 'مهر', 'jaamstore' ),
            __( 'آبان', 'jaamstore' ),
            __( 'آذر', 'jaamstore' ),
            __( 'دی', 'jaamstore' ),
            __( 'بهمن', 'jaamstore' ),
            __( 'اسفند', 'jaamstore' ),
        );
        return Normalizer::fa( "$jd {$names[$jm]} $jy" );
    }
}
