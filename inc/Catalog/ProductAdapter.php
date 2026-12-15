<?php
/**
 * jaamstore — تبدیل WC_Product به DTO استاندارد قالب + ایندکس خودکار
 *
 * پشتیبانی از محصول ساده و متغیر، منطق وضعیت خرید (canOrder)، نام کوتاه،
 * رنگ‌ها و به‌روزرسانی متاهای کمکی ایندکس‌شده هنگام ذخیره محصول توسط ادمین.
 *
 * @package JaamStore
 */

namespace JaamStore\Catalog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ProductAdapter {

	/**
	 * ثبت هوک‌ها: همگام‌سازی خودکار ایندکس سریع هنگام ذخیره/ویرایش محصول.
	 */
	public static function register(): void {
		add_action( 'woocommerce_update_product', array( __CLASS__, 'hook_index' ), 20, 1 );
		add_action( 'woocommerce_new_product', array( __CLASS__, 'hook_index' ), 20, 1 );
		add_action( 'save_post_product', array( __CLASS__, 'hook_index' ), 30, 1 );
		// تغییر وضعیت موجودی بدون ذخیره کامل محصول هم رخ می‌دهد؛ ایندکس به‌روز بماند.
		add_action( 'woocommerce_product_set_stock_status', array( __CLASS__, 'hook_index' ), 20, 1 );
		add_action( 'delete_post', array( __CLASS__, 'cleanup' ) );
	}

	/**
	 * هوک به‌روزرسانی ایندکس.
	 *
	 * @param int $post_id شناسه محصول.
	 */
	public static function hook_index( $post_id ): void {
		if ( is_int( $post_id ) && get_post_type( $post_id ) === 'product' ) {
			self::index_product( $post_id );
		}
	}

	/**
	 * حذف متاهای کمکی هنگام حذف محصول.
	 *
	 * @param int $post_id شناسه پست.
	 */
	public static function cleanup( $post_id ): void {
		foreach ( array( '_jaam_brand', '_jaam_storage', '_jaam_ram', '_jaam_can_order', '_jaam_has_image', '_jaam_search_index' ) as $key ) {
			delete_post_meta( (int) $post_id, $key );
		}
	}

	/* ==========================================================================
	   ایندکس سریع (متاهای کمکی)
	   ========================================================================== */

	/**
	 * به‌روزرسانی متاهای کمکی ایندکس‌شده یک محصول (کسری از ثانیه).
	 *
	 * @param int $post_id شناسه محصول.
	 * @return bool
	 */
	public static function index_product( int $post_id ): bool {
		$product = wc_get_product( $post_id );

		if ( ! $product ) {
			return false;
		}

		$map      = AttributeMapper::map_product( $product );
		$can_order = self::can_order( $product ) === 'buy';

		update_post_meta( $post_id, '_jaam_brand', $map['brand'] );
		update_post_meta( $post_id, '_jaam_storage', $map['storage'] );
		update_post_meta( $post_id, '_jaam_ram', $map['ram'] );
		update_post_meta( $post_id, '_jaam_can_order', $can_order ? '1' : '0' );
		update_post_meta( $post_id, '_jaam_has_image', has_post_thumbnail( $post_id ) ? '1' : '0' );

		$specs = AttributeMapper::merged_specs( $product );
		$short = self::display_name( $product );

		update_post_meta(
			$post_id,
			'_jaam_search_index',
			Normalizer::build_index( array(
				$product->get_name(),
				$short,
				$map['brand'],
				$product->get_slug(),
				implode( ' ', (array) wp_get_post_terms( $post_id, 'product_cat', array( 'fields' => 'names' ) ) ),
				$specs['تراشه'] ?? '',
				$specs['پردازنده'] ?? '',
				$specs['حافظه داخلی'] ?? '',
				$specs['حافظه رم'] ?? '',
				$specs['رنگ بندی'] ?? ( $specs['رنگ‌بندی'] ?? '' ),
			) )
		);

		// پاک‌سازی کش شمارنده‌ها.
		delete_transient( 'jaam_category_counts' );

		return true;
	}

	/**
	 * بازسازی کامل ایندکس همه محصولات منتشرشده.
	 *
	 * @return int تعداد محصولات ایندکس‌شده.
	 */
	public static function rebuild_index(): int {
		$count = 0;
		$ids   = get_posts( array(
			'post_type'      => 'product',
			'post_status'    => array( 'publish', 'private' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
		) );

		foreach ( $ids as $id ) {
			if ( self::index_product( (int) $id ) ) {
				++$count;
			}
		}

		delete_transient( 'jaam_category_counts' );

		return $count;
	}

	/* ==========================================================================
	   DTO محصول
	   ========================================================================== */

	/**
	 * تبدیل محصول ووکامرس به آرایه استاندارد قالب.
	 *
	 * @param \WC_Product $product محصول (ساده یا متغیر).
	 * @return array<string, mixed>
	 */
	public static function adapt( \WC_Product $product ): array {
		$id       = $product->get_id();
		$map      = AttributeMapper::map_product( $product );
		$specs    = AttributeMapper::merged_specs( $product );
		$status   = self::can_order( $product );
		$price    = self::display_price( $product );
		$colors   = $map['colors'];
		$short    = self::display_name( $product );
		$caption  = self::display_caption( $product, $map );

		return array(
			'id'           => $id,
			'name'         => $product->get_name(),
			'short_name'   => $short,
			'caption'      => $caption,
			'brand'        => $map['brand'],
			'storage'      => $map['storage'],
			'ram'          => $map['ram'],
			'price'        => $price,
			'regular'      => (float) $product->get_regular_price(),
			'on_sale'      => $product->is_on_sale(),
			'in_stock'     => $product->is_in_stock(),
			'status'       => $status, // buy | inquiry | out
			'can_order'    => 'buy' === $status,
			'image'        => self::image( $product ),
			'gallery'      => self::gallery( $product ),
			'colors'       => $colors,
			'specs'        => $specs,
			'spec_groups'  => AttributeMapper::group_specs( $specs ),
			'url'          => get_permalink( $id ) ?: '',
			'categories'   => (array) wp_get_post_terms( $id, 'product_cat', array( 'fields' => 'all' ) ),
			'featured'     => $product->is_featured(),
			'date'         => $product->get_date_created() ? $product->get_date_created()->getTimestamp() : 0,
			'manual_query' => (bool) get_post_meta( $id, '_jaam_price_mode', true ) && 'inquiry' === get_post_meta( $id, '_jaam_price_mode', true ),
		);
	}

	/**
	 * نام نمایشی کارت/صفحه محصول (نام کوتاه دستی یا تولید خودکار).
	 *
	 * @param \WC_Product $product محصول.
	 * @return string
	 */
	public static function display_name( \WC_Product $product ): string {
		$manual = get_post_meta( $product->get_id(), '_jaam_short_name', true );

		if ( is_string( $manual ) && '' !== trim( $manual ) ) {
			return trim( $manual );
		}

		$categories = wp_get_post_terms( $product->get_id(), 'product_cat', array( 'fields' => 'slugs' ) );
		$slug       = is_array( $categories ) && $categories ? (string) $categories[0] : '';

		return Normalizer::short_name( $product->get_name(), $slug );
	}

	/**
	 * زیرعنوان کوتاه کارت (دستی یا تولید خودکار از حافظه/رم).
	 *
	 * @param \WC_Product $product محصول.
	 * @param array|null  $map     خروجی AttributeMapper::map_product (اختیاری).
	 * @return string
	 */
	public static function display_caption( \WC_Product $product, ?array $map = null ): string {
		$manual = get_post_meta( $product->get_id(), '_jaam_caption', true );

		if ( is_string( $manual ) && '' !== trim( $manual ) ) {
			return trim( $manual );
		}

		$map    = $map ?? AttributeMapper::map_product( $product );
		$parts  = array();

		if ( '' !== $map['storage'] ) {
			$parts[] = '1' === $map['storage'] ? '۱ ترابایت' : Normalizer::fa( $map['storage'] ) . ' گیگابایت';
		}
		if ( '' !== $map['ram'] ) {
			$parts[] = 'رم ' . Normalizer::fa( $map['ram'] ) . ' گیگابایت';
		}

		return implode( '  |  ', $parts );
	}

	/**
	 * منطق وضعیت خرید (canOrder).
	 *
	 *  - ناموجود                ← out
	 *  - حالت استعلامی متاباکس   ← inquiry
	 *  - موجود بدون قیمت/۰      ← inquiry
	 *  - موجود و دارای قیمت     ← buy
	 *
	 * @param \WC_Product $product محصول.
	 * @return string buy | inquiry | out
	 */
	public static function can_order( \WC_Product $product ): string {
		if ( ! $product->is_in_stock() ) {
			return 'out';
		}

		$mode = get_post_meta( $product->get_id(), '_jaam_price_mode', true );
		if ( 'inquiry' === $mode ) {
			return 'inquiry';
		}

		$price = (float) $product->get_price();

		if ( $price <= 0 ) {
			return 'inquiry';
		}

		return 'buy';
	}

	/**
	 * قیمت قابل نمایش (کمترین قیمت متغیرهای موجود به عنوان قیمت پایه).
	 *
	 * @param \WC_Product $product محصول.
	 * @return float
	 */
	public static function display_price( \WC_Product $product ): float {
		if ( $product instanceof \WC_Product_Variable ) {
			$prices = $product->get_variation_prices( true );
			if ( ! empty( $prices['price'] ) ) {
				return (float) min( array_map( 'floatval', $prices['price'] ) );
			}
		}

		return (float) $product->get_price();
	}

	/**
	 * تصویر شاخص (با بازگشت به تصویر پیش‌فرض دسته).
	 *
	 * @param \WC_Product $product محصول.
	 * @return array{url: string, original: bool}
	 */
	public static function image( \WC_Product $product ): array {
		$id  = $product->get_id();
		$src = '';

		if ( has_post_thumbnail( $id ) ) {
			$src = (string) wp_get_attachment_image_url( get_post_thumbnail_id( $id ), 'jaam-product-card' );
		}

		if ( $src ) {
			return array(
				'url'      => $src,
				'original' => true,
			);
		}

		return array(
			'url'      => self::fallback_image( $id ),
			'original' => false,
		);
	}

	/**
	 * گالری تصاویر محصول.
	 *
	 * @param \WC_Product $product محصول.
	 * @return string[]
	 */
	public static function gallery( \WC_Product $product ): array {
		$urls = array();

		foreach ( $product->get_gallery_image_ids() as $att_id ) {
			$url = wp_get_attachment_image_url( $att_id, 'large' );
			if ( $url ) {
				$urls[] = $url;
			}
		}

		return $urls;
	}

	/**
	 * تصویر پیش‌فرض محصولات بدون عکس (مخصوص دسته → عمومی → آیکون قالب).
	 *
	 * @param int $post_id شناسه محصول.
	 * @return string
	 */
	public static function fallback_image( int $post_id ): string {
		// ۱) انتخاب دسته (دسته‌های نزدیک‌تر اول).
		$terms = wp_get_post_terms( $post_id, 'product_cat', array( 'fields' => 'all' ) );

		if ( is_array( $terms ) ) {
			// دسته‌های عمیق‌تر (نزدیک‌تر به محصول) اول بررسی شوند: والد = 0 در انتها.
			usort(
				$terms,
				static fn( $a, $b ) => (int) $b->parent <=> (int) $a->parent
			);

			foreach ( $terms as $term ) {
				$fallback = get_term_meta( $term->term_id, '_jaam_fallback_img', true );
				if ( $fallback ) {
					return self::resolve_image_url( (string) $fallback );
				}
			}
		}

		// ۲) تصویر پیش‌فرض عمومی قالب.
		return JAAMSTORE_URI . '/assets/images/fallbacks/product-iphone.png';
	}

	/**
	 * تبدیل مسیر نسبی ذخیره‌شده به URL کامل.
	 */
	public static function resolve_image_url( string $value ): string {
		if ( str_starts_with( $value, 'http' ) || str_starts_with( $value, '/' ) ) {
			return $value;
		}

		return JAAMSTORE_URI . '/assets/images/' . ltrim( $value, '/' );
	}

	/**
	 * آیا محصولی وجود دارد؟ (کمکی برای وضعیت‌های خالی)
	 */
	public static function has_products( string $category = '' ): bool {
		$args = array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		);

		if ( $category ) {
			$args['tax_query'] = array(
				array(
					'taxonomy'         => 'product_cat',
					'field'            => 'slug',
					'terms'            => $category,
					'include_children' => true,
				),
			);
		}

		$ids = get_posts( $args );

		return ! empty( $ids );
	}
}
