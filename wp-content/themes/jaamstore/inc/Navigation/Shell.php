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
			'cart' === $name && function_exists( 'WC' ) && \JaamStore\Commerce\Sessions::cart()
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
		$fragments['i[data-count="cart"]'] = wp_kses(
			self::badge( 'cart' ),
			array(
				'i' => array(
					'hidden'     => true,
					'data-count' => true,
				),
			)
		);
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
		$mobile   = 'mobile_shortcuts' === $location;
		if ( has_nav_menu( $location ) ) {
			$items = wp_get_nav_menu_items( get_nav_menu_locations()[ $location ] );
			foreach ( $items ? $items : array() as $item ) {
				$rows[] = array(
					'title' => $item->title,
					'url'   => $item->url,
				);
			}
		} elseif ( str_starts_with( $location, 'footer' ) ) {
			if ( 'footer_service' === $location ) {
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
				$key = \JaamStore\Meta::populated( $row['route'] ) ?? array_search( $row['title'], $defaults, true );
				if ( ! $link && false !== $key ) {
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
				'desktop_bar' === $location &&
				( MegaMenuResolver::route( 'categories' ) === $url ||
					( MegaMenuResolver::route( 'blog' ) === $url &&
						in_array( $url, array_column( $groups, 'url' ), true ) ) )
			) {
				continue;
			}
			$compare = MegaMenuResolver::route( 'compare' ) === $url;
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
				$drawer ? '' : ( $mobile ? wp_kses( Icons::get( $icon ), \JaamStore\UI\Icons::allowed() ) : '' ),
				$drawer ? '<span>' . esc_html( $row['title'] ) . '</span>' : esc_html( $row['title'] ),
				$drawer ? wp_kses( Icons::get( 'chevron-left', 18 ), \JaamStore\UI\Icons::allowed() ) : ( $compare ? wp_kses(
					self::badge( 'compare' ),
					array(
						'i' => array(
							'hidden'     => true,
							'data-count' => true,
						),
					)
				) : '' ),
			);
		}
	}
	/**
	 * Render desktop top-bar links interleaved with mega-menu triggers in reference order.
	 *
	 * @param array<int,array<string,mixed>> $groups
	 */
	public static function desktop_items( array $groups ): void {
		$normalize = static function ( string $url ): string {
			$trimmed = untrailingslashit( rawurldecode( trim( $url ) ) );
			return Normalizer::lower( $trimmed );
		};

		$shop_url     = MegaMenuResolver::route( 'shop' );
		$blog_url     = MegaMenuResolver::route( 'blog' );
		$cats_url     = MegaMenuResolver::route( 'categories' );
		$daily_url    = MegaMenuResolver::route( 'daily-price' );
		$compare_url  = MegaMenuResolver::route( 'compare' );
		$contact_url  = MegaMenuResolver::route( 'contact' );
		$shop_norm    = $normalize( $shop_url );
		$blog_norm    = $normalize( $blog_url );
		$cats_norm    = $normalize( $cats_url );
		$daily_norm   = $normalize( $daily_url );
		$cmp_norm     = $normalize( $compare_url );
		$contact_norm = $normalize( $contact_url );
		$blog_path    = $normalize( (string) wp_parse_url( $blog_url, PHP_URL_PATH ) );
		$contact_path = $normalize( (string) wp_parse_url( $contact_url, PHP_URL_PATH ) );

		$product_groups  = array();
		$journal_groups  = array();
		$trailing_groups = array();
		$bar_group_urls  = array();
		foreach ( $groups as $i => $group ) {
			if ( array_key_exists( 'in_bar', $group ) && ! $group['in_bar'] ) {
				continue;
			}
			$group_url = (string) ( $group['url'] ?? '' );
			if ( '' !== $group_url ) {
				$bar_group_urls[ $normalize( $group_url ) ] = true;
			}
			if ( 'promo-support' === ( $group['style'] ?? '' ) || $normalize( $group_url ) === $contact_norm ) {
				$trailing_groups[ $i ] = $group;
			} elseif ( 'journal' === ( $group['mode'] ?? '' ) || 'promo-journal' === ( $group['style'] ?? '' ) || $normalize( $group_url ) === $blog_norm ) {
				$journal_groups[ $i ] = $group;
			} else {
				$product_groups[ $i ] = $group;
			}
		}

		$rows = array();
		if ( has_nav_menu( 'desktop_bar' ) ) {
			$items = wp_get_nav_menu_items( get_nav_menu_locations()['desktop_bar'] );
			foreach ( $items ? $items : array() as $item ) {
				$rows[] = array(
					'title' => (string) $item->title,
					'url'   => (string) $item->url,
				);
			}
		} else {
			$defaults = array(
				'categories'  => __( 'دسته‌بندی کالاها', 'jaamstore' ),
				'shop'        => __( 'فروشگاه', 'jaamstore' ),
				'daily-price' => __( 'لیست قیمت', 'jaamstore' ),
				'compare'     => __( 'مقایسه محصولات', 'jaamstore' ),
				'blog'        => __( 'مجله جم', 'jaamstore' ),
			);
			foreach ( jaam_settings( 'header' )['desktop'] as $row ) {
				if ( empty( $row['enabled'] ) ) {
					continue;
				}
				$link = MegaMenuResolver::link( $row );
				$key  = \JaamStore\Meta::populated( $row['route'] ) ?? array_search( $row['title'], $defaults, true );
				if ( ! $link && false !== $key ) {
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

		$leading = array();
		$others  = array();
		foreach ( $rows as $row ) {
			$url             = (string) $row['url'];
			$url_norm        = $normalize( $url );
			$path            = $normalize( (string) wp_parse_url( $url, PHP_URL_PATH ) );
			$blog_exclude    = ( '' !== $blog_path && '/' !== $blog_path ) ? array( $blog_path, '/blog', '/وبلاگ' ) : array( '/blog', '/وبلاگ' );
			$contact_exclude = ( '' !== $contact_path && '/' !== $contact_path ) ? array( $contact_path, '/contact', '/contact-us', '/ارتباط-با-ما', '/تماس-با-ما' ) : array( '/contact', '/contact-us', '/ارتباط-با-ما', '/تماس-با-ما' );
			if (
				$url_norm === $cats_norm ||
				isset( $bar_group_urls[ $url_norm ] ) ||
				( $journal_groups && ( $url_norm === $blog_norm || in_array( $path, $blog_exclude, true ) ) ) ||
				( $trailing_groups && ( $url_norm === $contact_norm || in_array( $path, $contact_exclude, true ) ) )
			) {
				continue;
			}
			if ( $url_norm === $shop_norm && ! $leading ) {
				$leading[] = $row;
			} else {
				$others[] = $row;
			}
		}

		$render_link = static function ( array $row ) use ( $normalize, $shop_norm, $daily_norm, $cmp_norm ): void {
			$url_norm = $normalize( (string) $row['url'] );
			$compare  = $url_norm === $cmp_norm;
			$cls      = $compare ? 'compare-nav' : ( $url_norm === $shop_norm ? 'store-nav' : ( $url_norm === $daily_norm ? 'price-nav' : '' ) );
			printf(
				'<a class="%s" href="%s">%s%s%s</a>',
				esc_attr( $cls ),
				esc_url( $row['url'] ),
				$compare ? wp_kses( Icons::get( 'arrow-right-left', 18 ), Icons::allowed() ) : '',
				esc_html( $row['title'] ),
				$compare ? wp_kses(
					self::badge( 'compare' ),
					array(
						'i' => array(
							'hidden'     => true,
							'data-count' => true,
						),
					)
				) : '',
			);
		};

		$render_group = static function ( int $index, array $group ): void {
			printf(
				'<button class="nav-choice" data-group="%d" aria-controls="mega-menu" aria-expanded="false">%s%s</button>',
				(int) $index,
				esc_html( (string) $group['title'] ),
				wp_kses( Icons::get( 'chevron-down', 16 ), Icons::allowed() )
			);
		};

		foreach ( $leading as $row ) {
			$render_link( $row );
		}
		foreach ( $product_groups as $i => $group ) {
			$render_group( (int) $i, $group );
		}
		foreach ( $others as $row ) {
			$render_link( $row );
		}
		foreach ( $journal_groups as $i => $group ) {
			$render_group( (int) $i, $group );
		}
		foreach ( $trailing_groups as $i => $group ) {
			$render_group( (int) $i, $group );
		}
	}

	/** Build a normalized RFC-3966 tel: URI from Persian/Latin phone strings. */
	public static function tel_href( string $raw ): string {
		$tel = preg_replace( '/[^\d+]/', '', \JaamStore\Catalog\Normalizer::latin( trim( $raw ) ) );
		return is_string( $tel ) && '' !== $tel ? 'tel:' . $tel : '';
	}

	/** Render the preferred support phone number when available. */
	public static function support( bool $drawer = false ): void {
		$contact = jaam_settings( 'contact' );
		$number  = \JaamStore\Meta::populated( $contact['mobile'] ) ?? $contact['phone'];
		if ( ! $number ) {
			return;
		}
		$href = self::tel_href( (string) $number );
		if ( '' === $href ) {
			return;
		}
		if ( $drawer ) {
			printf(
				'<a class="drawer-call" href="%s">%s<span>%s</span><b dir="ltr">%s</b></a>',
				esc_url( $href ),
				wp_kses( Icons::get( 'headset' ), Icons::allowed() ),
				esc_html__( 'مشاوره خرید', 'jaamstore' ),
				esc_html( $number ),
			);
			return;
		}
		$display = \JaamStore\UI\FooterSupport::format_phone(
			(string) $number,
			! empty( \JaamStore\UI\FooterSupport::settings()['format_digits'] )
		);
		printf(
			'<a class="support" href="%s"><span class="support-ico">%s</span><span class="support-copy"><span class="support-lbl">%s</span><bdi class="support-num" dir="ltr">%s</bdi></span></a>',
			esc_url( $href ),
			wp_kses( Icons::get( 'headset', 18 ), Icons::allowed() ),
			esc_html__( 'مشاوره خرید', 'jaamstore' ),
			esc_html( $display ),
		);
	}

	/** Render the dark executive support banner card. */
	public static function support_banner(): void {
		$contact = jaam_settings( 'contact' );
		$number  = \JaamStore\Meta::populated( $contact['mobile'] ) ?? $contact['phone'];
		if ( ! $number ) {
			return;
		}
		$href = self::tel_href( (string) $number );
		if ( '' === $href ) {
			return;
		}
		printf(
			'<a class="support-banner" href="%s"><span class="support-banner-main"><span class="support-banner-icon">%s</span><span class="support-banner-copy"><strong>%s</strong><small>%s</small></span></span><b class="support-banner-phone" dir="ltr">%s%s</b></a>',
			esc_url( $href ),
			wp_kses( Icons::get( 'headset', 21 ), Icons::allowed() ),
			esc_html__( 'مشاوره خرید و پشتیبانی', 'jaamstore' ),
			esc_html__( 'پاسخگویی سریع قبل و بعد از ثبت سفارش', 'jaamstore' ),
			wp_kses( Icons::get( 'phone', 16 ), Icons::allowed() ),
			esc_html( $number ),
		);
	}
}
