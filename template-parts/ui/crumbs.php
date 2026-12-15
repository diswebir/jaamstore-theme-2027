<?php
/**
 * jaamstore — مسیر راهنمای صفحه (Breadcrumbs)
 *
 * استفادهٔ صریح:
 *   get_template_part( 'template-parts/ui/crumbs', null, array(
 *       'items' => array( 'فروشگاه', array( 'گوشی موبایل', $url ), 'عنوان نهایی' ),
 *   ) );
 *
 * یا بدون پارامتر `items` — در این حالت مسیر سلسله‌مراتبی واقعی به صورت خودکار
 * از روی زمینهٔ جاری صفحه ساخته می‌شود:
 *   - تک‌محصول:  خانه ← فروشگاه ← زنجیرهٔ دسته‌بندی‌های مادر ← عنوان محصول
 *   - آرشیو دسته: خانه ← فروشگاه ← دسته‌های مادر ← دستهٔ جاری
 *   - تک‌مقاله:  خانه ← مجله جم ← دسته‌های مادر ← عنوان مقاله
 *   - آرشیو دسته‌بندی نوشته‌ها: خانه ← مجله جم ← دسته‌های مادر ← دستهٔ جاری
 *   - برگهٔ دارای والد: خانه ← والدها ← عنوان برگه
 *
 * تمام لینک‌ها پویا هستند (wc_get_page_permalink، get_permalink، get_term_link)؛
 * هیچ نامک هاردکدشده‌ای در این فایل وجود ندارد.
 *
 * @package JaamStore
 *
 * @var array $args {
 *     @type array $items آیتم‌ها؛ هر آیتم رشته (بدون لینک) یا آرایه (برچسب, URL) است.
 *                      در صورت عدم ارسال، مسیر خودکار از زمینهٔ جاری ساخته می‌شود.
 * }
 */

use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$items = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : null;

/* ==========================================================================
   تولید خودکار مسیر سلسله‌مراتبی از زمینهٔ جاری
   ========================================================================== */

if ( null === $items ) {
	$items = array();

	// افزودن یک آیتم (رشته = بدون لینک، آرایه = با لینک).
	$push = static function ( string $label, string $url = '' ) use ( &$items ): void {
		if ( '' === $url ) {
			$items[] = $label;
		} else {
			$items[] = array( $label, $url );
		}
	};

	// زنجیرهٔ کامل یک تاکسونومی: از ریشه تا خودِ تاکسونومی جاری.
	$term_chain = static function ( int $term_id, string $taxonomy ): array {
		$chain = array();

		foreach ( array_reverse( get_ancestors( $term_id, $taxonomy, 'taxonomy' ) ) as $ancestor_id ) {
			$ancestor = get_term( (int) $ancestor_id, $taxonomy );
			if ( $ancestor && ! is_wp_error( $ancestor ) ) {
				$chain[] = $ancestor;
			}
		}

		$current = get_term( $term_id, $taxonomy );
		if ( $current && ! is_wp_error( $current ) ) {
			$chain[] = $current;
		}

		return $chain;
	};

	// لینک پویای برگهٔ فروشگاه ووکامرس (خالی در صورت تنظیم نبودن).
	$shop_url = function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'shop' ) : '';

	// لینک پویای برگهٔ نوشته‌های مجله جم (خالی در صورت انتخاب نشدن).
	$blog_id   = (int) get_option( 'page_for_posts' );
	$blog_url  = $blog_id ? (string) get_permalink( $blog_id ) : '';
	$blog_name = $blog_id ? (string) get_the_title( $blog_id ) : __( 'مجله جم', 'jaamstore' );

	if ( function_exists( 'is_shop' ) && is_shop() ) {
		// فروشگاه: فقط خودِ برگه به عنوان آیتم جاری.
		$push( __( 'فروشگاه', 'jaamstore' ) );
	} elseif ( is_singular( 'product' ) ) {
		// تک‌محصول: فروشگاه ← زنجیرهٔ دسته‌ها ← عنوان محصول.
		if ( '' !== $shop_url ) {
			$push( __( 'فروشگاه', 'jaamstore' ), $shop_url );
		}

		$terms = wp_get_post_terms( get_queried_object_id(), 'product_cat', array( 'fields' => 'all' ) );

		if ( is_array( $terms ) && $terms && ! is_wp_error( $terms ) ) {
			foreach ( $term_chain( (int) $terms[0]->term_id, 'product_cat' ) as $term ) {
				$link = get_term_link( $term );
				$push( (string) $term->name, is_wp_error( $link ) ? '' : (string) $link );
			}
		}

		$push( (string) get_the_title() );
	} elseif ( function_exists( 'is_product_cat' ) && is_product_cat() ) {
		// آرشیو دسته‌بندی محصول: فروشگاه ← مادرها ← دستهٔ جاری.
		if ( '' !== $shop_url ) {
			$push( __( 'فروشگاه', 'jaamstore' ), $shop_url );
		}

		$term = get_queried_object();

		if ( $term instanceof \WP_Term ) {
			$chain = $term_chain( (int) $term->term_id, 'product_cat' );
			$last  = count( $chain ) - 1;

			foreach ( $chain as $i => $item ) {
				$link = get_term_link( $item );
				// آخرین عنصر (دستهٔ جاری) بدون لینک و با aria-current.
				$push( (string) $item->name, $i === $last || is_wp_error( $link ) ? '' : (string) $link );
			}
		}
	} elseif ( is_singular( 'post' ) ) {
		// تک‌مقاله: مجله جم ← دسته‌های مادر ← عنوان مقاله.
		if ( '' !== $blog_url ) {
			$push( $blog_name, $blog_url );
		}

		$terms = wp_get_post_terms( get_queried_object_id(), 'category', array( 'fields' => 'all' ) );

		if ( is_array( $terms ) && $terms && ! is_wp_error( $terms ) ) {
			foreach ( $term_chain( (int) $terms[0]->term_id, 'category' ) as $term ) {
				$link = get_term_link( $term );
				$push( (string) $term->name, is_wp_error( $link ) ? '' : (string) $link );
			}
		}

		$push( (string) get_the_title() );
	} elseif ( is_category() ) {
		// آرشیو دسته‌بندی نوشته‌ها: مجله جم ← مادرها ← دستهٔ جاری.
		if ( '' !== $blog_url ) {
			$push( $blog_name, $blog_url );
		}

		$term = get_queried_object();

		if ( $term instanceof \WP_Term ) {
			$chain = $term_chain( (int) $term->term_id, 'category' );
			$last  = count( $chain ) - 1;

			foreach ( $chain as $i => $item ) {
				$link = get_term_link( $item );
				$push( (string) $item->name, $i === $last || is_wp_error( $link ) ? '' : (string) $link );
			}
		}
	} elseif ( is_singular( 'page' ) ) {
		// برگهٔ دارای والد: زنجیرهٔ والدها ← عنوان برگه.
		foreach ( array_reverse( get_post_ancestors( get_queried_object_id() ) ) as $parent_id ) {
			$push( (string) get_the_title( $parent_id ), (string) get_permalink( $parent_id ) );
		}

		$push( (string) get_the_title() );
	}
}

if ( empty( $items ) ) {
	return;
}
?>
<nav class="crumbs" aria-label="<?php esc_attr_e( 'مسیر صفحه', 'jaamstore' ); ?>">
	<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'خانه', 'jaamstore' ); ?></a>
	<?php foreach ( $items as $item ) : ?>
		<span>
			<?php echo Icons::get( 'ChevronLeft', 14 ); // phpcs:ignore -- خروجی SVG امن ?>
			<?php if ( is_array( $item ) && isset( $item[0], $item[1] ) ) : ?>
				<a href="<?php echo esc_url( $item[1] ); ?>"><?php echo esc_html( $item[0] ); ?></a>
			<?php else : ?>
				<span aria-current="page"><?php echo esc_html( (string) $item ); ?></span>
			<?php endif; ?>
		</span>
	<?php endforeach; ?>
</nav>
