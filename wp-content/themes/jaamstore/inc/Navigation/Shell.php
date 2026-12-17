<?php
declare(strict_types=1);
namespace JaamStore\Navigation;
use JaamStore\UI\Icons;
use JaamStore\Catalog\Normalizer;

/** Render shared navigation controls and cart counters. */
final class Shell {

    /** Render the count indicator for a navigation action. */
    public static function badge( string $name ): string {
        $n =
            $name === 'cart' && function_exists( 'WC' ) && \JaamStore\Commerce\Sessions::cart()
                ? WC()->cart->get_cart_contents_count()
                : 0;
        return sprintf(
            '<i data-count="%s"%s>%s</i>',
            esc_attr( $name ),
            $n ? '' : ' hidden',
            esc_html( Normalizer::fa( (string) $n ) ),
        );
    }
    /**
     * Supply the cart count for WooCommerce fragment refreshes.
     *
     * @param array<string,string> $fragments
     * @return array<string,string>
     */
    public static function fragments( array $fragments ): array {
        $fragments['i[data-count="cart"]'] = self::badge( 'cart' );
        return $fragments;
    }
    /**
     * Render a registered menu or the theme fallback for its location.
     *
     * @param array<int,array<string,mixed>> $groups
     */
    public static function menu( string $location, array $groups = array(), bool $drawer = false ): void {
        $defaults = array(
            'categories'  => __( 'دسته‌بندی کالاها', 'jaamstore' ),
            'shop'        => __( 'فروشگاه', 'jaamstore' ),
            'daily-price' => __( 'لیست قیمت', 'jaamstore' ),
            'compare'     => __( 'مقایسه محصولات', 'jaamstore' ),
            'blog'        => __( 'مجله جم', 'jaamstore' ),
        );
        $rows     = array();
        $mobile   = $location === 'mobile_shortcuts';
        if ( has_nav_menu( $location ) ) {
            $items = wp_get_nav_menu_items( get_nav_menu_locations()[ $location ] );
            foreach ( $items ?: array() as $item ) {
                $rows[] = array(
                    'title' => $item->title,
                    'url'   => $item->url,
                );
            }
        } elseif ( str_starts_with( $location, 'footer' ) ) {
            if ( $location === 'footer_service' ) {
                $defaults = array(
                    'tracing'  => __( 'پیگیری سفارش', 'jaamstore' ),
                    'faq'      => __( 'سوالات متداول', 'jaamstore' ),
                    'terms'    => __( 'قوانین و مقررات', 'jaamstore' ),
                    'licenses' => __( 'مجوزها', 'jaamstore' ),
                    'contact'  => __( 'ارتباط با ما', 'jaamstore' ),
                );
            }
            foreach ( $defaults as $key => $title ) {
                $rows[] = array(
                    'title' => $title,
                    'url'   => MegaMenuResolver::route( $key ),
                );
            }
        } else {
            foreach ( jaam_settings( 'header' )[ $mobile ? 'mobile' : 'desktop' ] as $row ) {
                if ( ! $row['enabled'] ) {
                    continue;
                }
                $link = MegaMenuResolver::link( $row );
                // Older panel exports only stored titles for built-in links.
                $key = $row['route'] ?: array_search( $row['title'], $defaults, true );
                if ( ! $link && $key !== false ) {
                    $link = array(
                        'title' => $row['title'],
                        'url'   => MegaMenuResolver::route( $key ),
                    );
                }
                if ( $link ) {
                    $rows[] = $link;
                }
            }
        }
        foreach ( $mobile ? array_slice( $rows, 0, 4 ) : $rows as $row ) {
            $url = $row['url'];
            if (
                $location === 'desktop_bar' &&
                ( $url === MegaMenuResolver::route( 'categories' ) ||
                    ( $url === MegaMenuResolver::route( 'blog' ) &&
                        in_array( $url, array_column( $groups, 'url' ), true ) ) )
            ) {
                continue;
            }
            $compare = $url === MegaMenuResolver::route( 'compare' );
            $icon    = match ( $url ) {
                MegaMenuResolver::route( 'categories' ) => 'layout-grid',
                MegaMenuResolver::route( 'compare' ) => 'arrow-right-left',
                MegaMenuResolver::route( 'daily-price' ) => 'list',
                default => 'shopping-bag',
            };
            printf(
                '<a class="%s" href="%s">%s%s%s</a>',
                $drawer ? 'drawer-info' : ( $compare ? 'compare-nav' : '' ),
                esc_url( $url ),
                $drawer ? Icons::get( 'chevron-left' ) : ( $mobile ? Icons::get( $icon ) : '' ),
                esc_html( $row['title'] ),
                $compare ? self::badge( 'compare' ) : '',
            );
        }
    }
    /** Render the preferred support phone number when available. */
    public static function support( bool $drawer = false ): void {
        $contact = jaam_settings( 'contact' );
        $number  = $contact['mobile'] ?: $contact['phone'];
        if ( $number ) {
            printf(
                '<a class="%s" href="%s">%s<span>%s</span><b dir="ltr">%s</b></a>',
                $drawer ? 'drawer-call' : 'support',
                esc_url( 'tel:' . $number ),
                Icons::get( 'headset' ),
                esc_html__( 'مشاوره خرید', 'jaamstore' ),
                esc_html( $number ),
            );
        }
    }
}
