<?php
declare(strict_types=1);
namespace JaamStore\Navigation;

use JaamStore\Admin\Fields;
use JaamStore\Admin\ThemeOptions\OptionsSchema;

/** Reference-faithful default mega menu definition and one-click WordPress importer. */
final class DefaultMegaMenu {

	/**
	 * Return static schema defaults for the 5 reference mega menu groups (zero DB queries).
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function schema_defaults(): array {
		$url = static fn( string $path ): string => function_exists( 'home_url' ) ? home_url( $path ) : $path;
		return array(
			array(
				'title'     => __( 'گوشی موبایل', 'jaamstore' ),
				'icon'      => 'smartphone',
				'in_bar'    => true,
				'heading'   => __( 'همه گوشی‌های موبایل', 'jaamstore' ),
				'url'       => $url( '/product-category/mobile-phone/' ),
				'mode'      => 'manual',
				'badge'     => __( 'خانواده اپل', 'jaamstore' ),
				'promo'     => __( 'سری آیفون ۱۷', 'jaamstore' ),
				'promo_cta' => __( 'مشاهده مدل‌ها', 'jaamstore' ),
				'image'     => 'store/orange.webp',
				'style'     => 'promo-phones',
				'target'    => $url( '/product-category/apple-phone/?q=' . rawurlencode( 'آیفون ۱۷' ) ),
				'columns'   => array(
					array(
						'title' => __( 'برندهای محبوب', 'jaamstore' ),
						'links' => array(
							array(
								'title' => __( 'آیفون | Apple', 'jaamstore' ),
								'url'   => $url( '/product-category/apple-phone/' ),
							),
							array(
								'title' => __( 'سامسونگ | Samsung', 'jaamstore' ),
								'url'   => $url( '/product-category/samsung-phone/' ),
							),
							array(
								'title' => __( 'شیائومی | Xiaomi', 'jaamstore' ),
								'url'   => $url( '/product-category/xiaomi-phone/' ),
							),
							array(
								'title' => __( 'موتورولا | Motorola', 'jaamstore' ),
								'url'   => $url( '/product-category/motorola/' ),
							),
							array(
								'title' => __( 'هانر | Honor', 'jaamstore' ),
								'url'   => $url( '/product-category/honor-phone/' ),
							),
							array(
								'title' => __( 'نوکیا | Nokia', 'jaamstore' ),
								'url'   => $url( '/product-category/nokia-phone/' ),
							),
						),
					),
					array(
						'title' => __( 'سایر برندها', 'jaamstore' ),
						'links' => array(
							array(
								'title' => __( 'هواوی | Huawei', 'jaamstore' ),
								'url'   => $url( '/product-category/huawei-phone/' ),
							),
							array(
								'title' => __( 'اوپو | oppo', 'jaamstore' ),
								'url'   => $url( '/product-category/oppo/' ),
							),
							array(
								'title' => __( 'ال جی | LG', 'jaamstore' ),
								'url'   => $url( '/product-category/lg-phone/' ),
							),
							array(
								'title' => __( 'داریا | Daria', 'jaamstore' ),
								'url'   => $url( '/product-category/daria/' ),
							),
							array(
								'title' => __( 'ناتینگ | Nothing', 'jaamstore' ),
								'url'   => $url( '/product-category/' . rawurlencode( 'ناتینگ-nothing' ) . '/' ),
							),
							array(
								'title' => __( 'ویکو | Wiko', 'jaamstore' ),
								'url'   => $url( '/product-category/' . rawurlencode( 'ویکو-wiko' ) . '/' ),
							),
						),
					),
					array(
						'title' => __( 'بر اساس قیمت', 'jaamstore' ),
						'links' => array(
							array(
								'title' => __( 'تا ۵۰ میلیون تومان', 'jaamstore' ),
								'url'   => $url( '/product-category/mobile-phone/?max=50000000' ),
							),
							array(
								'title' => __( '۵۰ تا ۸۰ میلیون', 'jaamstore' ),
								'url'   => $url( '/product-category/mobile-phone/?min=50000000&max=80000000' ),
							),
							array(
								'title' => __( '۸۰ تا ۱۲۰ میلیون', 'jaamstore' ),
								'url'   => $url( '/product-category/mobile-phone/?min=80000000&max=120000000' ),
							),
							array(
								'title' => __( '۱۲۰ تا ۲۰۰ میلیون', 'jaamstore' ),
								'url'   => $url( '/product-category/mobile-phone/?min=120000000&max=200000000' ),
							),
							array(
								'title' => __( 'بیش از ۲۰۰ میلیون', 'jaamstore' ),
								'url'   => $url( '/product-category/mobile-phone/?min=200000001' ),
							),
							array(
								'title' => __( 'لیست قیمت موبایل', 'jaamstore' ),
								'url'   => $url( '/daily-price/' ),
							),
						),
					),
				),
			),
			array(
				'title'     => __( 'لوازم جانبی', 'jaamstore' ),
				'icon'      => 'headphones',
				'in_bar'    => true,
				'heading'   => __( 'همه لوازم جانبی', 'jaamstore' ),
				'url'       => $url( '/product-category/janebi/' ),
				'mode'      => 'manual',
				'badge'     => __( 'گجت‌های پوشیدنی', 'jaamstore' ),
				'promo'     => __( 'ساعت هوشمند', 'jaamstore' ),
				'promo_cta' => __( 'مشاهده مدل‌ها', 'jaamstore' ),
				'image'     => 'store/ultra.webp',
				'style'     => 'promo-gear',
				'target'    => $url( '/product-category/watch/' ),
				'columns'   => array(
					array(
						'title' => __( 'صدا و موسیقی', 'jaamstore' ),
						'links' => array(
							array(
								'title' => __( 'هدفون و هندزفری', 'jaamstore' ),
								'url'   => $url( '/product-category/handsf/' ),
							),
							array(
								'title' => __( 'ایرپاد اپل', 'jaamstore' ),
								'url'   => $url( '/product-category/handsf/?q=' . rawurlencode( 'ایرپاد' ) ),
							),
							array(
								'title' => __( 'گلکسی بادز', 'jaamstore' ),
								'url'   => $url( '/product-category/handsf/?q=' . rawurlencode( 'بادز' ) ),
							),
							array(
								'title' => __( 'اسپیکر', 'jaamstore' ),
								'url'   => $url( '/product-category/speaker/' ),
							),
						),
					),
					array(
						'title' => __( 'ساعت هوشمند', 'jaamstore' ),
						'links' => array(
							array(
								'title' => __( 'تمام ساعت‌ها', 'jaamstore' ),
								'url'   => $url( '/product-category/watch/' ),
							),
							array(
								'title' => __( 'اپل واچ', 'jaamstore' ),
								'url'   => $url( '/product-category/watch/?brand=' . rawurlencode( 'اپل' ) ),
							),
							array(
								'title' => __( 'گلکسی واچ', 'jaamstore' ),
								'url'   => $url( '/product-category/watch/?brand=' . rawurlencode( 'سامسونگ' ) ),
							),
							array(
								'title' => __( 'ساعت هواوی', 'jaamstore' ),
								'url'   => $url( '/product-category/watch/?brand=' . rawurlencode( 'هواوی' ) ),
							),
							array(
								'title' => __( 'ساعت موبو', 'jaamstore' ),
								'url'   => $url( '/product-category/watch/?brand=' . rawurlencode( 'موبو' ) ),
							),
						),
					),
					array(
						'title' => __( 'تجهیزات موبایل', 'jaamstore' ),
						'links' => array(
							array(
								'title' => __( 'کابل و شارژر', 'jaamstore' ),
								'url'   => $url( '/product-category/kabl/' ),
							),
							array(
								'title' => __( 'پاوربانک', 'jaamstore' ),
								'url'   => $url( '/product-category/janebi/?q=' . rawurlencode( 'پاوربانک' ) ),
							),
							array(
								'title' => __( 'گارد و گلس', 'jaamstore' ),
								'url'   => $url( '/product-category/guard/' ),
							),
							array(
								'title' => __( 'فلش و مموری', 'jaamstore' ),
								'url'   => $url( '/product-category/ramm/' ),
							),
						),
					),
				),
			),
			array(
				'title'     => __( 'مک‌بوک اپل', 'jaamstore' ),
				'icon'      => 'laptop',
				'in_bar'    => false,
				'heading'   => __( 'همه مک‌بوک‌ها', 'jaamstore' ),
				'url'       => $url( '/product-category/apple-macbook/' ),
				'mode'      => 'manual',
				'badge'     => __( 'سبک و قدرتمند', 'jaamstore' ),
				'promo'     => __( 'مک‌بوک ایر', 'jaamstore' ),
				'promo_cta' => __( 'مشاهده مدل‌ها', 'jaamstore' ),
				'image'     => 'store/air.webp',
				'style'     => 'promo-mac',
				'target'    => $url( '/product-category/apple-macbook/?q=' . rawurlencode( 'مک‌بوک ایر' ) ),
				'columns'   => array(
					array(
						'title' => __( 'خانواده مک‌بوک', 'jaamstore' ),
						'links' => array(
							array(
								'title' => __( 'مک‌بوک ایر', 'jaamstore' ),
								'url'   => $url( '/product-category/apple-macbook/?q=' . rawurlencode( 'مک‌بوک ایر' ) ),
							),
							array(
								'title' => __( 'مک‌بوک پرو', 'jaamstore' ),
								'url'   => $url( '/product-category/apple-macbook/?q=' . rawurlencode( 'مک‌بوک پرو' ) ),
							),
							array(
								'title' => __( 'تمام مک‌بوک‌ها', 'jaamstore' ),
								'url'   => $url( '/product-category/apple-macbook/' ),
							),
						),
					),
					array(
						'title' => __( 'حافظه داخلی', 'jaamstore' ),
						'links' => array(
							array(
								'title' => __( '۲۵۶ گیگابایت', 'jaamstore' ),
								'url'   => $url( '/product-category/apple-macbook/?storage=256' ),
							),
							array(
								'title' => __( '۵۱۲ گیگابایت', 'jaamstore' ),
								'url'   => $url( '/product-category/apple-macbook/?storage=512' ),
							),
						),
					),
					array(
						'title' => __( 'حافظه رم', 'jaamstore' ),
						'links' => array(
							array(
								'title' => __( '۸ گیگابایت', 'jaamstore' ),
								'url'   => $url( '/product-category/apple-macbook/?ram=8' ),
							),
							array(
								'title' => __( '۱۶ گیگابایت', 'jaamstore' ),
								'url'   => $url( '/product-category/apple-macbook/?ram=16' ),
							),
							array(
								'title' => __( '۱۸ گیگابایت', 'jaamstore' ),
								'url'   => $url( '/product-category/apple-macbook/?ram=18' ),
							),
						),
					),
				),
			),
			array(
				'title'     => __( 'گوشی کارکرده', 'jaamstore' ),
				'icon'      => 'refresh-cw',
				'in_bar'    => true,
				'heading'   => __( 'همه گوشی‌های کارکرده', 'jaamstore' ),
				'url'       => $url( '/product-category/stock/' ),
				'mode'      => 'manual',
				'badge'     => __( 'خرید اقتصادی', 'jaamstore' ),
				'promo'     => __( 'آیفون کارکرده', 'jaamstore' ),
				'promo_cta' => __( 'مشاهده مدل‌ها', 'jaamstore' ),
				'image'     => 'store/blue.webp',
				'style'     => 'promo-used',
				'target'    => $url( '/product-category/stock/' ),
				'columns'   => array(
					array(
						'title' => __( 'انتخاب برند', 'jaamstore' ),
						'links' => array(
							array(
								'title' => __( 'آیفون کارکرده', 'jaamstore' ),
								'url'   => $url( '/product-category/stock/?brand=' . rawurlencode( 'اپل' ) ),
							),
							array(
								'title' => __( 'سامسونگ کارکرده', 'jaamstore' ),
								'url'   => $url( '/product-category/stock/?brand=' . rawurlencode( 'سامسونگ' ) ),
							),
							array(
								'title' => __( 'شیائومی کارکرده', 'jaamstore' ),
								'url'   => $url( '/product-category/stock/?brand=' . rawurlencode( 'شیائومی' ) ),
							),
						),
					),
					array(
						'title' => __( 'انتخاب حافظه', 'jaamstore' ),
						'links' => array(
							array(
								'title' => __( '۱۲۸ گیگابایت', 'jaamstore' ),
								'url'   => $url( '/product-category/stock/?storage=128' ),
							),
							array(
								'title' => __( '۲۵۶ گیگابایت', 'jaamstore' ),
								'url'   => $url( '/product-category/stock/?storage=256' ),
							),
							array(
								'title' => __( '۵۱۲ گیگابایت', 'jaamstore' ),
								'url'   => $url( '/product-category/stock/?storage=512' ),
							),
						),
					),
					array(
						'title' => __( 'راهنمای خرید', 'jaamstore' ),
						'links' => array(
							array(
								'title' => __( 'مقایسه محصولات', 'jaamstore' ),
								'url'   => $url( '/compare/' ),
							),
							array(
								'title' => __( 'مشاوره با فروشگاه', 'jaamstore' ),
								'url'   => $url( '/contact/' ),
							),
							array(
								'title' => __( 'سوالات متداول', 'jaamstore' ),
								'url'   => $url( '/faq/' ),
							),
						),
					),
				),
			),
			array(
				'title'     => __( 'مجله جم', 'jaamstore' ),
				'icon'      => 'book-open',
				'in_bar'    => true,
				'heading'   => __( 'همه مقاله‌ها', 'jaamstore' ),
				'url'       => $url( '/blog/' ),
				'mode'      => 'journal',
				'badge'     => __( 'از مجله جم', 'jaamstore' ),
				'promo'     => __( 'بررسی ایرپاد پرو ۲', 'jaamstore' ),
				'promo_cta' => __( 'مشاهده مقاله', 'jaamstore' ),
				'image'     => 'store/buds.webp',
				'style'     => 'promo-journal',
				'target'    => $url( '/blog/' ),
				'columns'   => array(),
			),
			array(
				'title'     => __( 'ارتباط با ما', 'jaamstore' ),
				'icon'      => 'headset',
				'in_bar'    => true,
				'heading'   => __( 'صفحه تماس و ارتباط با ما', 'jaamstore' ),
				'url'       => $url( '/' . rawurlencode( 'ارتباط-با-ما' ) . '/' ),
				'mode'      => 'manual',
				'badge'     => __( 'شعبه اصفهان', 'jaamstore' ),
				'promo'     => __( 'مشاوره خرید و پشتیبانی', 'jaamstore' ),
				'promo_cta' => __( 'مشاهده اطلاعات تماس', 'jaamstore' ),
				'image'     => 'store/gear.webp',
				'style'     => 'promo-support',
				'target'    => $url( '/' . rawurlencode( 'ارتباط-با-ما' ) . '/' ),
				'columns'   => array(
					array(
						'title' => __( 'راه‌های ارتباط مستقیم', 'jaamstore' ),
						'links' => array(
							array(
								'title' => __( 'تماس و ارتباط با ما', 'jaamstore' ),
								'url'   => $url( '/' . rawurlencode( 'ارتباط-با-ما' ) . '/' ),
							),
							array(
								'title' => __( 'پشتیبانی: ۰۹۱۳-۸۰۰۸-۷۶۳', 'jaamstore' ),
								'url'   => 'tel:09138008763',
							),
							array(
								'title' => __( 'دفتر فروش: ۰۳۱۳-۲۲۴۵۵۰۰', 'jaamstore' ),
								'url'   => 'tel:03132245500',
							),
							array(
								'title' => __( 'پشتیبانی دوم: ۰۳۱۳-۲۲۴۵۸۷۳', 'jaamstore' ),
								'url'   => 'tel:03132245873',
							),
							array(
								'title' => 'hamrahjaam@gmail.com',
								'url'   => 'mailto:hamrahjaam@gmail.com',
							),
						),
					),
					array(
						'title' => __( 'خدمات مشتریان', 'jaamstore' ),
						'links' => array(
							array(
								'title' => __( 'پیگیری سفارش', 'jaamstore' ),
								'url'   => $url( '/tracing/' ),
							),
							array(
								'title' => __( 'سوالات متداول', 'jaamstore' ),
								'url'   => $url( '/' . rawurlencode( 'سوالات-متداول' ) . '/' ),
							),
							array(
								'title' => __( 'قوانین و مقررات', 'jaamstore' ),
								'url'   => $url( '/' . rawurlencode( 'قوانین-و-مقررات' ) . '/' ),
							),
							array(
								'title' => __( 'مجوزهای فروشگاه', 'jaamstore' ),
								'url'   => $url( '/licenses/' ),
							),
						),
					),
					array(
						'title' => __( 'شبکه‌های اجتماعی و آدرس', 'jaamstore' ),
						'links' => array(
							array(
								'title' => __( 'اینستاگرام (jaamstore.ir@)', 'jaamstore' ),
								'url'   => 'https://www.instagram.com/jaamstore.ir',
							),
							array(
								'title' => __( 'پیام‌رسان بله (jaamstore@)', 'jaamstore' ),
								'url'   => 'https://ble.ir/jaamstore',
							),
							array(
								'title' => __( 'تلگرام (hamrahjaam@)', 'jaamstore' ),
								'url'   => 'https://t.me/hamrahjaam',
							),
							array(
								'title' => __( 'واتساپ پشتیبانی', 'jaamstore' ),
								'url'   => 'https://api.whatsapp.com/send?phone=989138008763',
							),
							array(
								'title' => __( 'مسیریابی شعبه اصفهان', 'jaamstore' ),
								'url'   => 'https://www.google.com/maps/search/?api=1&query=%D9%81%D8%B1%D9%88%D8%B4%DA%AF%D8%A7%D9%87+%D9%87%D9%85%D8%B1%D8%A7%D9%87+%D8%AC%D9%85+%D8%A7%D8%B5%D9%81%D9%87%D8%A7%D9%86+%D8%AE%DB%8C%D8%A7%D8%A8%D8%A7%D9%86+%D9%81%D8%B1%D8%AF%D9%88%D8%B3%DB%8C',
							),
						),
					),
				),
			),
		);
	}

	/**
	 * Find a product_cat term across ASCII, UTF-8, URL-encoded slugs, or display names.
	 *
	 * @param list<string> $slugs
	 * @param list<string> $names
	 */
	private static function find_cat( array $slugs, array $names = array() ): ?\WP_Term {
		if ( ! taxonomy_exists( 'product_cat' ) ) {
			return null;
		}
		foreach ( $slugs as $slug ) {
			foreach ( array( $slug, rawurlencode( $slug ) ) as $candidate ) {
				$term = get_term_by( 'slug', $candidate, 'product_cat' );
				if ( $term instanceof \WP_Term ) {
					return $term;
				}
			}
		}
		foreach ( $names as $name ) {
			$term = get_term_by( 'name', $name, 'product_cat' );
			if ( $term instanceof \WP_Term ) {
				return $term;
			}
		}
		return null;
	}

	/**
	 * Resolve a category URL or fall back to the storefront route.
	 */
	private static function cat_url( ?\WP_Term $term, string $fallback_key = 'shop' ): string {
		if ( $term instanceof \WP_Term ) {
			$link = get_term_link( $term );
			if ( ! is_wp_error( $link ) ) {
				return (string) $link;
			}
		}
		return MegaMenuResolver::route( $fallback_key );
	}

	/**
	 * Find a published post by slug candidates (handles URL-encoded Persian slugs).
	 *
	 * @param list<string> $slugs
	 */
	private static function find_post( array $slugs ): ?\WP_Post {
		foreach ( $slugs as $slug ) {
			foreach ( array( $slug, rawurlencode( $slug ) ) as $candidate ) {
				$found = get_posts(
					array(
						'name'        => $candidate,
						'post_type'   => 'post',
						'post_status' => 'publish',
						'numberposts' => 1,
					)
				);
				if ( $found && $found[0] instanceof \WP_Post ) {
					return $found[0];
				}
			}
		}
		return null;
	}

	/**
	 * Build a link row pointing to a live product category when available.
	 *
	 * @param array<string,string> $query
	 * @return array<string,mixed>
	 */
	private static function cat_link( string $title, ?\WP_Term $term, array $query = array(), string $fallback = 'shop' ): array {
		if ( $term instanceof \WP_Term && ! $query ) {
			return array(
				'title'    => $title,
				'category' => $term->term_id,
			);
		}
		$base = self::cat_url( $term, $fallback );
		return array(
			'title' => $title,
			'url'   => $query ? add_query_arg( $query, $base ) : $base,
		);
	}

	/**
	 * Build the complete editable header configuration matched to the live WordPress database.
	 *
	 * @return array<string,mixed>
	 */
	public static function build_for_site(): array {
		$current      = jaam_settings( 'header' );
		$shop         = MegaMenuResolver::route( 'shop' );
		$daily        = MegaMenuResolver::route( 'daily-price' );
		$compare      = MegaMenuResolver::route( 'compare' );
		$contact      = MegaMenuResolver::route( 'contact' );
		$faq          = MegaMenuResolver::route( 'faq' );
		$terms        = MegaMenuResolver::route( 'terms' );
		$licenses     = MegaMenuResolver::route( 'licenses' );
		$tracing      = MegaMenuResolver::route( 'tracing' );
		$blog         = MegaMenuResolver::route( 'blog' );
		$contact_info = jaam_settings( 'contact' );

		$mobile  = self::find_cat( array( 'mobile-phone' ), array( 'گوشی موبایل' ) );
		$apple   = self::find_cat( array( 'apple-phone' ), array( 'آیفون | Apple' ) );
		$gear    = self::find_cat( array( 'janebi' ), array( 'لوازم جانبی' ) );
		$handsf  = self::find_cat( array( 'handsf' ), array( 'هندزفری و ایرپاد' ) );
		$speaker = self::find_cat( array( 'speaker' ), array( 'اسپیکر' ) );
		$watch   = self::find_cat( array( 'watch' ), array( 'ساعت هوشمند' ) );
		$kabl    = self::find_cat( array( 'kabl' ), array( 'کابل و شارژر' ) );
		$guard   = self::find_cat( array( 'guard' ), array( 'گارد و گلس' ) );
		$ramm    = self::find_cat( array( 'ramm' ), array( 'فلش و مموری' ) );
		$mac     = self::find_cat( array( 'apple-macbook' ), array( 'مک بوک اپل', 'مک‌بوک اپل' ) );
		$stock   = self::find_cat( array( 'stock' ), array( 'خرید گوشی دست دوم', 'گوشی کارکرده' ) );
		$u_apple = self::find_cat( array( 'used-iphone', 'ایفون-کارکرده', 'آیفون-کارکرده' ), array( 'ایفون کارکرده', 'آیفون کارکرده' ) );
		$u_sam   = self::find_cat( array( 'used-samsung', 'سامسونگ-کارکرده' ), array( 'سامسونگ کارکرده' ) );
		$u_xiao  = self::find_cat( array( 'used-xiaomi', 'شیائومی-کارکرده' ), array( 'شیائومی کارکرده' ) );

		$brand_links = array();
		if ( $mobile instanceof \WP_Term ) {
			$children = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'parent'     => $mobile->term_id,
					'hide_empty' => false,
				)
			);
			if ( is_array( $children ) ) {
				foreach ( $children as $child ) {
					$brand_links[] = array(
						'title'    => trim( str_replace( 'گوشی ', '', $child->name ) ),
						'category' => $child->term_id,
					);
				}
			}
		}
		if ( ! $brand_links ) {
			$defaults    = self::schema_defaults();
			$brand_links = array_merge( $defaults[0]['columns'][0]['links'], $defaults[0]['columns'][1]['links'] );
		}
		$popular_brands = array_slice( $brand_links, 0, 6 );
		$other_brands   = array_slice( $brand_links, 6 );
		$mobile_url     = self::cat_url( $mobile, 'shop' );
		$mobile_cols    = array(
			array(
				'title' => __( 'برندهای محبوب', 'jaamstore' ),
				'links' => $popular_brands,
			),
		);
		if ( $other_brands ) {
			$mobile_cols[] = array(
				'title' => __( 'سایر برندها', 'jaamstore' ),
				'links' => $other_brands,
			);
		}
		$mobile_cols[] = array(
			'title' => __( 'بر اساس قیمت', 'jaamstore' ),
			'links' => array(
				array(
					'title' => __( 'تا ۵۰ میلیون تومان', 'jaamstore' ),
					'url'   => add_query_arg( 'max', '50000000', $mobile_url ),
				),
				array(
					'title' => __( '۵۰ تا ۸۰ میلیون', 'jaamstore' ),
					'url'   => add_query_arg(
						array(
							'min' => '50000000',
							'max' => '80000000',
						),
						$mobile_url
					),
				),
				array(
					'title' => __( '۸۰ تا ۱۲۰ میلیون', 'jaamstore' ),
					'url'   => add_query_arg(
						array(
							'min' => '80000000',
							'max' => '120000000',
						),
						$mobile_url
					),
				),
				array(
					'title' => __( '۱۲۰ تا ۲۰۰ میلیون', 'jaamstore' ),
					'url'   => add_query_arg(
						array(
							'min' => '120000000',
							'max' => '200000000',
						),
						$mobile_url
					),
				),
				array(
					'title' => __( 'بیش از ۲۰۰ میلیون', 'jaamstore' ),
					'url'   => add_query_arg( 'min', '200000001', $mobile_url ),
				),
				array(
					'title' => __( 'لیست قیمت موبایل', 'jaamstore' ),
					'url'   => $daily,
				),
			),
		);

		$review_links = array();
		foreach ( array(
			array( array( 'سامسونگ-گلکسی-a37-5g-بررسی' ), __( 'سامسونگ گلکسی A۳۷', 'jaamstore' ) ),
			array( array( 'samsung-galaxy-a57-review' ), __( 'سامسونگ گلکسی A۵۷', 'jaamstore' ) ),
			array( array( 'samsung-galaxy-s26-ultra-review' ), __( 'گلکسی S۲۶ اولترا', 'jaamstore' ) ),
			array( array( 'samsung-galaxy-a54-review' ), __( 'سامسونگ گلکسی A۵۴', 'jaamstore' ) ),
		) as [$slugs, $short] ) {
			$post = self::find_post( $slugs );
			if ( $post ) {
				$review_links[] = array(
					'title' => $short,
					'post'  => $post->ID,
				);
			}
		}

		$compare_links = array();
		foreach ( array(
			array( array( 'samsung-galaxy-a54-vs-galaxy-a34' ), __( 'گلکسی A۵۴ و A۳۴', 'jaamstore' ) ),
			array( array( 'oled-screen-vs-amoled-screen' ), __( 'نمایشگر اولد و امولد', 'jaamstore' ) ),
			array( array( 'moto-edge40-vs-moto30-fusion' ), __( 'موتورولا اج ۴۰ و اج ۳۰', 'jaamstore' ) ),
			array( array( 'iphone-13-pro-vs-iphone-15-pro' ), __( 'آیفون ۱۵ پرو و ۱۳ پرو', 'jaamstore' ) ),
		) as [$slugs, $short] ) {
			$post = self::find_post( $slugs );
			if ( $post ) {
				$compare_links[] = array(
					'title' => $short,
					'post'  => $post->ID,
				);
			}
		}

		$topic_links = array();
		$post_cats   = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => true,
				'orderby'    => 'count',
				'order'      => 'DESC',
				'number'     => 5,
			)
		);
		if ( is_array( $post_cats ) && $post_cats ) {
			foreach ( $post_cats as $cat ) {
				$cat_url = get_category_link( $cat->term_id );
				if ( is_string( $cat_url ) && '' !== $cat_url ) {
					$topic_links[] = array(
						'title' => $cat->name,
						'url'   => $cat_url,
					);
				}
			}
		}
		if ( ! $topic_links ) {
			foreach ( array(
				__( 'نقد و بررسی', 'jaamstore' ),
				__( 'مقایسه', 'jaamstore' ),
				__( 'راهنمای خرید', 'jaamstore' ),
				__( 'فناوری', 'jaamstore' ),
			) as $topic ) {
				$topic_links[] = array(
					'title' => $topic,
					'url'   => add_query_arg( 'topic', $topic, $blog ),
				);
			}
		}

		$journal_promo_post   = self::find_post( array( 'airpod-pro-2-review' ) );
		$journal_promo_target = $journal_promo_post ? (string) get_permalink( $journal_promo_post ) : $blog;
		$journal_cols         = array(
			array(
				'title' => __( 'موضوعات', 'jaamstore' ),
				'links' => $topic_links,
			),
		);
		if ( $review_links ) {
			$journal_cols[] = array(
				'title' => __( 'بررسی تخصصی', 'jaamstore' ),
				'links' => $review_links,
			);
		}
		if ( $compare_links ) {
			$journal_cols[] = array(
				'title' => __( 'مقایسه‌های خواندنی', 'jaamstore' ),
				'links' => $compare_links,
			);
		}
		$journal_mode = ( $review_links || $compare_links ) ? 'manual' : 'journal';

		$mega = array(
			array(
				'title'     => __( 'گوشی موبایل', 'jaamstore' ),
				'icon'      => 'smartphone',
				'in_bar'    => true,
				'heading'   => __( 'همه گوشی‌های موبایل', 'jaamstore' ),
				'url'       => $mobile_url,
				'mode'      => 'manual',
				'parent'    => $mobile ? $mobile->term_id : 0,
				'badge'     => __( 'خانواده اپل', 'jaamstore' ),
				'promo'     => __( 'سری آیفون ۱۷', 'jaamstore' ),
				'promo_cta' => __( 'مشاهده مدل‌ها', 'jaamstore' ),
				'image'     => 'store/orange.webp',
				'style'     => 'promo-phones',
				'target'    => add_query_arg( 'q', 'آیفون ۱۷', self::cat_url( $apple ? $apple : $mobile, 'shop' ) ),
				'columns'   => $mobile_cols,
			),
			array(
				'title'     => __( 'لوازم جانبی', 'jaamstore' ),
				'icon'      => 'headphones',
				'in_bar'    => true,
				'heading'   => __( 'همه لوازم جانبی', 'jaamstore' ),
				'url'       => self::cat_url( $gear, 'shop' ),
				'mode'      => 'manual',
				'parent'    => $gear ? $gear->term_id : 0,
				'badge'     => __( 'گجت‌های پوشیدنی', 'jaamstore' ),
				'promo'     => __( 'ساعت هوشمند', 'jaamstore' ),
				'promo_cta' => __( 'مشاهده مدل‌ها', 'jaamstore' ),
				'image'     => 'store/ultra.webp',
				'style'     => 'promo-gear',
				'target'    => self::cat_url( $watch ? $watch : $gear, 'shop' ),
				'columns'   => array(
					array(
						'title' => __( 'صدا و موسیقی', 'jaamstore' ),
						'links' => array(
							self::cat_link( __( 'هدفون و هندزفری', 'jaamstore' ), $handsf ),
							self::cat_link( __( 'ایرپاد اپل', 'jaamstore' ), $handsf, array( 'q' => 'ایرپاد' ) ),
							self::cat_link( __( 'گلکسی بادز', 'jaamstore' ), $handsf, array( 'q' => 'بادز' ) ),
							self::cat_link( __( 'اسپیکر', 'jaamstore' ), $speaker ),
						),
					),
					array(
						'title' => __( 'ساعت هوشمند', 'jaamstore' ),
						'links' => array(
							self::cat_link( __( 'تمام ساعت‌ها', 'jaamstore' ), $watch ),
							self::cat_link( __( 'اپل واچ', 'jaamstore' ), $watch, array( 'brand' => 'اپل' ) ),
							self::cat_link( __( 'گلکسی واچ', 'jaamstore' ), $watch, array( 'brand' => 'سامسونگ' ) ),
							self::cat_link( __( 'ساعت هواوی', 'jaamstore' ), $watch, array( 'brand' => 'هواوی' ) ),
							self::cat_link( __( 'ساعت موبو', 'jaamstore' ), $watch, array( 'brand' => 'موبو' ) ),
						),
					),
					array(
						'title' => __( 'تجهیزات موبایل', 'jaamstore' ),
						'links' => array(
							self::cat_link( __( 'کابل و شارژر', 'jaamstore' ), $kabl ),
							self::cat_link( __( 'پاوربانک', 'jaamstore' ), $gear, array( 'q' => 'پاوربانک' ) ),
							self::cat_link( __( 'گارد و گلس', 'jaamstore' ), $guard ),
							self::cat_link( __( 'فلش و مموری', 'jaamstore' ), $ramm ),
						),
					),
				),
			),
			array(
				'title'     => __( 'مک‌بوک اپل', 'jaamstore' ),
				'icon'      => 'laptop',
				'in_bar'    => false,
				'heading'   => __( 'همه مک‌بوک‌ها', 'jaamstore' ),
				'url'       => self::cat_url( $mac, 'shop' ),
				'mode'      => 'manual',
				'parent'    => $mac ? $mac->term_id : 0,
				'badge'     => __( 'سبک و قدرتمند', 'jaamstore' ),
				'promo'     => __( 'مک‌بوک ایر', 'jaamstore' ),
				'promo_cta' => __( 'مشاهده مدل‌ها', 'jaamstore' ),
				'image'     => 'store/air.webp',
				'style'     => 'promo-mac',
				'target'    => add_query_arg( 'q', 'مک‌بوک ایر', self::cat_url( $mac, 'shop' ) ),
				'columns'   => array(
					array(
						'title' => __( 'خانواده مک‌بوک', 'jaamstore' ),
						'links' => array(
							self::cat_link( __( 'مک‌بوک ایر', 'jaamstore' ), $mac, array( 'q' => 'مک‌بوک ایر' ) ),
							self::cat_link( __( 'مک‌بوک پرو', 'jaamstore' ), $mac, array( 'q' => 'مک‌بوک پرو' ) ),
							self::cat_link( __( 'تمام مک‌بوک‌ها', 'jaamstore' ), $mac ),
						),
					),
					array(
						'title' => __( 'حافظه داخلی', 'jaamstore' ),
						'links' => array(
							self::cat_link( __( '۲۵۶ گیگابایت', 'jaamstore' ), $mac, array( 'storage' => '256' ) ),
							self::cat_link( __( '۵۱۲ گیگابایت', 'jaamstore' ), $mac, array( 'storage' => '512' ) ),
						),
					),
					array(
						'title' => __( 'حافظه رم', 'jaamstore' ),
						'links' => array(
							self::cat_link( __( '۸ گیگابایت', 'jaamstore' ), $mac, array( 'ram' => '8' ) ),
							self::cat_link( __( '۱۶ گیگابایت', 'jaamstore' ), $mac, array( 'ram' => '16' ) ),
							self::cat_link( __( '۱۸ گیگابایت', 'jaamstore' ), $mac, array( 'ram' => '18' ) ),
						),
					),
				),
			),
			array(
				'title'     => __( 'گوشی کارکرده', 'jaamstore' ),
				'icon'      => 'refresh-cw',
				'in_bar'    => true,
				'heading'   => __( 'همه گوشی‌های کارکرده', 'jaamstore' ),
				'url'       => self::cat_url( $stock, 'shop' ),
				'mode'      => 'manual',
				'parent'    => $stock ? $stock->term_id : 0,
				'badge'     => __( 'خرید اقتصادی', 'jaamstore' ),
				'promo'     => __( 'آیفون کارکرده', 'jaamstore' ),
				'promo_cta' => __( 'مشاهده مدل‌ها', 'jaamstore' ),
				'image'     => 'store/blue.webp',
				'style'     => 'promo-used',
				'target'    => self::cat_url( $u_apple ? $u_apple : $stock, 'shop' ),
				'columns'   => array(
					array(
						'title' => __( 'انتخاب برند', 'jaamstore' ),
						'links' => array(
							$u_apple ? self::cat_link( __( 'آیفون کارکرده', 'jaamstore' ), $u_apple ) : self::cat_link( __( 'آیفون کارکرده', 'jaamstore' ), $stock, array( 'brand' => 'اپل' ) ),
							$u_sam ? self::cat_link( __( 'سامسونگ کارکرده', 'jaamstore' ), $u_sam ) : self::cat_link( __( 'سامسونگ کارکرده', 'jaamstore' ), $stock, array( 'brand' => 'سامسونگ' ) ),
							$u_xiao ? self::cat_link( __( 'شیائومی کارکرده', 'jaamstore' ), $u_xiao ) : self::cat_link( __( 'شیائومی کارکرده', 'jaamstore' ), $stock, array( 'brand' => 'شیائومی' ) ),
						),
					),
					array(
						'title' => __( 'انتخاب حافظه', 'jaamstore' ),
						'links' => array(
							self::cat_link( __( '۱۲۸ گیگابایت', 'jaamstore' ), $stock, array( 'storage' => '128' ) ),
							self::cat_link( __( '۲۵۶ گیگابایت', 'jaamstore' ), $stock, array( 'storage' => '256' ) ),
							self::cat_link( __( '۵۱۲ گیگابایت', 'jaamstore' ), $stock, array( 'storage' => '512' ) ),
						),
					),
					array(
						'title' => __( 'راهنمای خرید', 'jaamstore' ),
						'links' => array(
							array(
								'title' => __( 'مقایسه محصولات', 'jaamstore' ),
								'url'   => $compare,
							),
							array(
								'title' => __( 'مشاوره با فروشگاه', 'jaamstore' ),
								'url'   => $contact,
							),
							array(
								'title' => __( 'سوالات متداول', 'jaamstore' ),
								'url'   => $faq,
							),
						),
					),
				),
			),
			array(
				'title'     => __( 'مجله جم', 'jaamstore' ),
				'icon'      => 'book-open',
				'in_bar'    => true,
				'heading'   => __( 'همه مقاله‌ها', 'jaamstore' ),
				'url'       => $blog,
				'mode'      => $journal_mode,
				'badge'     => __( 'از مجله جم', 'jaamstore' ),
				'promo'     => __( 'بررسی ایرپاد پرو ۲', 'jaamstore' ),
				'promo_cta' => __( 'مشاهده مقاله', 'jaamstore' ),
				'image'     => 'store/buds.webp',
				'style'     => 'promo-journal',
				'target'    => $journal_promo_target,
				'columns'   => $journal_cols,
			),
		);

		$direct_links = array(
			array(
				'title' => __( 'تماس و ارتباط با ما', 'jaamstore' ),
				'url'   => $contact,
			),
		);
		if ( ! empty( $contact_info['mobile'] ) ) {
			$direct_links[] = array(
				'title' => __( 'پشتیبانی:', 'jaamstore' ) . ' ' . \JaamStore\Catalog\Normalizer::fa( (string) $contact_info['mobile'] ),
				'url'   => 'tel:' . $contact_info['mobile'],
			);
		}
		if ( ! empty( $contact_info['phone'] ) ) {
			$direct_links[] = array(
				'title' => __( 'دفتر فروش:', 'jaamstore' ) . ' ' . \JaamStore\Catalog\Normalizer::fa( (string) $contact_info['phone'] ),
				'url'   => 'tel:' . $contact_info['phone'],
			);
		}
		if ( ! empty( $contact_info['phone_alt'] ) ) {
			$direct_links[] = array(
				'title' => __( 'پشتیبانی دوم:', 'jaamstore' ) . ' ' . \JaamStore\Catalog\Normalizer::fa( (string) $contact_info['phone_alt'] ),
				'url'   => 'tel:' . $contact_info['phone_alt'],
			);
		}
		if ( ! empty( $contact_info['email'] ) ) {
			$direct_links[] = array(
				'title' => (string) $contact_info['email'],
				'url'   => 'mailto:' . $contact_info['email'],
			);
		}
		$social_links = array();
		foreach ( array(
			'instagram' => __( 'اینستاگرام', 'jaamstore' ),
			'bale'      => __( 'پیام‌رسان بله', 'jaamstore' ),
			'telegram'  => __( 'تلگرام', 'jaamstore' ),
			'whatsapp'  => __( 'واتساپ پشتیبانی', 'jaamstore' ),
			'eitaa'     => __( 'ایتا', 'jaamstore' ),
			'rubika'    => __( 'روبیکا', 'jaamstore' ),
		) as $social_key => $social_label ) {
			if ( ! empty( $contact_info[ $social_key ] ) ) {
				$social_links[] = array(
					'title' => $social_label,
					'url'   => (string) $contact_info[ $social_key ],
				);
			}
		}
		if ( ! empty( $contact_info['map'] ) ) {
			$social_links[] = array(
				'title' => __( 'مسیریابی شعبه اصفهان', 'jaamstore' ),
				'url'   => (string) $contact_info['map'],
			);
		}
		$support_cols = array(
			array(
				'title' => __( 'راه‌های ارتباط مستقیم', 'jaamstore' ),
				'links' => $direct_links,
			),
			array(
				'title' => __( 'خدمات مشتریان', 'jaamstore' ),
				'links' => array(
					array(
						'title' => __( 'پیگیری سفارش', 'jaamstore' ),
						'url'   => $tracing,
					),
					array(
						'title' => __( 'سوالات متداول', 'jaamstore' ),
						'url'   => $faq,
					),
					array(
						'title' => __( 'قوانین و مقررات', 'jaamstore' ),
						'url'   => $terms,
					),
					array(
						'title' => __( 'مجوزهای فروشگاه', 'jaamstore' ),
						'url'   => $licenses,
					),
				),
			),
		);
		if ( $social_links ) {
			$support_cols[] = array(
				'title' => __( 'شبکه‌های اجتماعی و آدرس', 'jaamstore' ),
				'links' => $social_links,
			);
		}
		$mega[] = array(
			'title'     => __( 'ارتباط با ما', 'jaamstore' ),
			'icon'      => 'headset',
			'in_bar'    => true,
			'heading'   => __( 'صفحه تماس و ارتباط با ما', 'jaamstore' ),
			'url'       => $contact,
			'mode'      => 'manual',
			'badge'     => __( 'شعبه اصفهان', 'jaamstore' ),
			'promo'     => __( 'مشاوره خرید و پشتیبانی', 'jaamstore' ),
			'promo_cta' => __( 'مشاهده اطلاعات تماس', 'jaamstore' ),
			'image'     => 'store/gear.webp',
			'style'     => 'promo-support',
			'target'    => $contact,
			'columns'   => $support_cols,
		);

		$desktop          = array(
			array(
				'enabled' => true,
				'route'   => 'shop',
				'title'   => __( 'فروشگاه', 'jaamstore' ),
			),
			array(
				'enabled' => true,
				'route'   => 'daily-price',
				'title'   => __( 'لیست قیمت', 'jaamstore' ),
			),
			array(
				'enabled' => true,
				'route'   => 'compare',
				'title'   => __( 'مقایسه محصولات', 'jaamstore' ),
			),
		);
		$mobile_shortcuts = array(
			array(
				'enabled' => true,
				'route'   => 'shop',
				'title'   => __( 'فروشگاه', 'jaamstore' ),
			),
			array(
				'enabled' => true,
				'route'   => 'categories',
				'title'   => __( 'همه دسته‌بندی‌ها', 'jaamstore' ),
			),
			array(
				'enabled' => true,
				'route'   => 'daily-price',
				'title'   => __( 'لیست قیمت', 'jaamstore' ),
			),
			array(
				'enabled' => true,
				'route'   => 'compare',
				'title'   => __( 'مقایسه محصولات', 'jaamstore' ),
			),
		);

		$payload = array(
			'placeholder' => $current['placeholder'] ?? __( 'جستجو در محصولات، برندها و دسته‌بندی‌ها…', 'jaamstore' ),
			'suggestions' => $current['suggestions'] ?? array(),
			'desktop'     => $desktop,
			'mobile'      => $mobile_shortcuts,
			'show_empty'  => true,
			'mega'        => $mega,
		);
		return Fields::clean( OptionsSchema::fields()['header'], $payload );
	}

	/**
	 * Create or refresh dedicated editable WordPress nav menus and assign theme locations.
	 * Leaves any unrelated user-created WordPress menus untouched.
	 */
	public static function import_wp_menus(): void {
		$definitions = array(
			'desktop_bar'      => array(
				'name'  => __( 'منوی اصلی جم استور', 'jaamstore' ),
				'items' => array(
					array( __( 'فروشگاه', 'jaamstore' ), MegaMenuResolver::route( 'shop' ) ),
					array( __( 'لیست قیمت', 'jaamstore' ), MegaMenuResolver::route( 'daily-price' ) ),
					array( __( 'مقایسه محصولات', 'jaamstore' ), MegaMenuResolver::route( 'compare' ) ),
				),
			),
			'mobile_shortcuts' => array(
				'name'  => __( 'میانبرهای موبایل جم استور', 'jaamstore' ),
				'items' => array(
					array( __( 'فروشگاه', 'jaamstore' ), MegaMenuResolver::route( 'shop' ) ),
					array( __( 'همه دسته‌بندی‌ها', 'jaamstore' ), MegaMenuResolver::route( 'categories' ) ),
					array( __( 'لیست قیمت', 'jaamstore' ), MegaMenuResolver::route( 'daily-price' ) ),
					array( __( 'مقایسه محصولات', 'jaamstore' ), MegaMenuResolver::route( 'compare' ) ),
				),
			),
			'footer_service'   => array(
				'name'  => __( 'خدمات مشتریان جم استور', 'jaamstore' ),
				'items' => array(
					array( __( 'پیگیری سفارش', 'jaamstore' ), MegaMenuResolver::route( 'tracing' ) ),
					array( __( 'سوالات متداول', 'jaamstore' ), MegaMenuResolver::route( 'faq' ) ),
					array( __( 'قوانین و مقررات', 'jaamstore' ), MegaMenuResolver::route( 'terms' ) ),
					array( __( 'مجوزها', 'jaamstore' ), MegaMenuResolver::route( 'licenses' ) ),
					array( __( 'ارتباط با ما', 'jaamstore' ), MegaMenuResolver::route( 'contact' ) ),
				),
			),
		);
		$locations   = get_theme_mod( 'nav_menu_locations', array() );
		if ( ! is_array( $locations ) ) {
			$locations = array();
		}
		foreach ( $definitions as $location => $def ) {
			$menu_obj = wp_get_nav_menu_object( $def['name'] );
			$created  = $menu_obj instanceof \WP_Term ? (int) $menu_obj->term_id : wp_create_nav_menu( $def['name'] );
			if ( is_wp_error( $created ) || ! $created ) {
				continue;
			}
			$menu_id  = (int) $created;
			$existing = wp_get_nav_menu_items( $menu_id );
			if ( is_array( $existing ) ) {
				foreach ( $existing as $item ) {
					wp_delete_post( (int) $item->ID, true );
				}
			}
			foreach ( $def['items'] as [$title, $target] ) {
				wp_update_nav_menu_item(
					$menu_id,
					0,
					array(
						'menu-item-title'  => $title,
						'menu-item-url'    => $target,
						'menu-item-status' => 'publish',
					)
				);
			}
			$locations[ $location ] = $menu_id;
		}
		set_theme_mod( 'nav_menu_locations', $locations );
	}
}
