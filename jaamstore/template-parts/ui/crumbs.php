<?php
/**
 * کامپوننت مسیر راهنما (Crumbs رفرنس — ui.tsx).
 *
 * $args:
 *  - items: آرایه‌ای از string (آیتم پایانی، aria-current) یا [label, url].
 *           اگر ارسال نشود/خالی باشد، مسیر به‌صورت خودکار از روی بافت (context)
 *           صفحه ساخته می‌شود (پلن فاز ۱ گام ۳): زنجیره دسته‌های مادر محصول،
 *           دسته موضوعی مقاله، اجداد برگه و عنوان جاری.
 *  - current: برچسب آیتم پایانی در حالت خودکار (پیش‌فرض: عنوان/نام جاری صفحه).
 *  - auto: ساخت خودکار وقتی items خالی است (پیش‌فرض: true).
 *  - home_label: متن لینک اول (پیش‌فرض «خانه»)
 *  - home_url: آدرس لینک اول (پیش‌فرض home_url('/'))
 *
 * اگر در پایان هیچ آیتمی نباشد، چیزی رندر نمی‌شود (مثلاً صفحه اصلی).
 *
 * @package JaamStore
 */

use JaamStore\UI\Icons;

$items      = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
$current    = isset( $args['current'] ) ? (string) $args['current'] : '';
$auto       = ! isset( $args['auto'] ) || (bool) $args['auto'];
$home_label = isset( $args['home_label'] ) ? (string) $args['home_label'] : __( 'خانه', 'jaamstore' );
$home_url   = isset( $args['home_url'] ) ? (string) $args['home_url'] : home_url( '/' );

if ( ! $items && $auto && function_exists( 'is_singular' ) ) {
	// زنجیره [label, url] از ریشه تا نزدیک‌ترین والد (بدون آیتم جاری).
	$chain  = static function ( array $term_ids, string $taxonomy ) use ( &$chain ): array {
		$pairs = array();
		foreach ( $term_ids as $term_id ) {
			$crumb_term = function_exists( 'get_term' ) ? get_term( (int) $term_id, $taxonomy ) : null;
			if ( ! $crumb_term || ( function_exists( 'is_wp_error' ) && is_wp_error( $crumb_term ) ) ) {
				continue;
			}
			$crumb_link = function_exists( 'get_term_link' ) ? get_term_link( $crumb_term ) : '';
			if ( function_exists( 'is_wp_error' ) && is_wp_error( $crumb_link ) ) {
				$crumb_link = '';
			}
			$pairs[] = '' !== (string) $crumb_link ? array( (string) $crumb_term->name, (string) $crumb_link ) : (string) $crumb_term->name;
		}
		return $pairs;
	};

	$ancestor_pairs = static function ( int $term_id, string $taxonomy ) use ( $chain ): array {
		if ( ! function_exists( 'get_ancestors' ) ) {
			return array();
		}
		// get_ancestors نزدیک‌ترین والد را اول می‌دهد؛ مسیر راهنما ریشه-محور است.
		return $chain( array_reverse( array_map( 'intval', (array) get_ancestors( $term_id, $taxonomy, 'taxonomy' ) ) ), $taxonomy );
	};

	if ( function_exists( 'is_product' ) && is_product() && function_exists( 'get_the_terms' ) && function_exists( 'get_the_ID' ) ) {
		$terms = get_the_terms( get_the_ID(), 'product_cat' );
		if ( is_array( $terms ) && $terms ) {
			$crumb_term = $terms[0];
			$items      = $ancestor_pairs( (int) $crumb_term->term_id, 'product_cat' );
			$crumb_link = function_exists( 'get_term_link' ) ? get_term_link( $crumb_term ) : '';
			if ( '' !== (string) $crumb_link && ! ( function_exists( 'is_wp_error' ) && is_wp_error( $crumb_link ) ) ) {
				$items[] = array( (string) $crumb_term->name, (string) $crumb_link );
			} else {
				$items[] = (string) $crumb_term->name;
			}
		}
		$items[] = '' !== $current ? $current : ( function_exists( 'get_the_title' ) ? (string) get_the_title() : '' );
	} elseif ( function_exists( 'is_product_category' ) && is_product_category() ) {
		$crumb_term = function_exists( 'get_queried_object' ) ? get_queried_object() : null;
		if ( $crumb_term && isset( $crumb_term->term_id ) ) {
			$items   = $ancestor_pairs( (int) $crumb_term->term_id, 'product_cat' );
			$items[] = '' !== $current ? $current : (string) $crumb_term->name;
		}
	} elseif ( function_exists( 'is_single' ) && is_single() ) {
		if ( function_exists( 'get_the_terms' ) && function_exists( 'get_the_ID' ) ) {
			$terms = get_the_terms( get_the_ID(), 'category' );
			if ( is_array( $terms ) && $terms ) {
				$crumb_term = $terms[0];
				$items      = $ancestor_pairs( (int) $crumb_term->term_id, 'category' );
				$crumb_link = function_exists( 'get_term_link' ) ? get_term_link( $crumb_term ) : '';
				if ( '' !== (string) $crumb_link && ! ( function_exists( 'is_wp_error' ) && is_wp_error( $crumb_link ) ) ) {
					$items[] = array( (string) $crumb_term->name, (string) $crumb_link );
				} else {
					$items[] = (string) $crumb_term->name;
				}
			}
		}
		$items[] = '' !== $current ? $current : ( function_exists( 'get_the_title' ) ? (string) get_the_title() : '' );
	} elseif ( function_exists( 'is_page' ) && is_page() && function_exists( 'get_post_ancestors' ) && function_exists( 'get_the_ID' ) ) {
		$ancestors = array_map( 'intval', (array) get_post_ancestors( get_the_ID() ) );
		// get_post_ancestors والد مستقیم را اول می‌دهد؛ برعکسش مسیر ریشه‌محور است.
		foreach ( array_reverse( $ancestors ) as $ancestor_id ) {
			$ancestor_title = function_exists( 'get_the_title' ) ? (string) get_the_title( $ancestor_id ) : '';
			$ancestor_url   = function_exists( 'get_permalink' ) ? (string) get_permalink( $ancestor_id ) : '';
			if ( '' !== $ancestor_title ) {
				$items[] = '' !== $ancestor_url ? array( $ancestor_title, $ancestor_url ) : $ancestor_title;
			}
		}
		$items[] = '' !== $current ? $current : ( function_exists( 'get_the_title' ) ? (string) get_the_title() : '' );
	} elseif ( '' !== $current ) {
		$items[] = $current;
	}

	// آیتم‌های خالی انتهایی/میانی را حذف کن تا aria-current همیشه روی آخرین مورد واقعی باشد.
	$items = array_values(
		array_filter(
			$items,
			static function ( $item ): bool {
				if ( is_array( $item ) ) {
					return isset( $item[0] ) && '' !== trim( (string) $item[0] );
				}
				return '' !== trim( (string) $item );
			}
		)
	);
}

if ( ! $items ) {
	return;
}
?>
<nav class="crumbs" aria-label="<?php esc_attr_e( 'مسیر صفحه', 'jaamstore' ); ?>">
	<a href="<?php echo esc_url( $home_url ); ?>"><?php echo esc_html( $home_label ); ?></a>
	<?php $crumbs_total = count( $items ); ?>
	<?php foreach ( $items as $crumb_index => $item ) : ?>
		<span>
			<?php echo Icons::get( 'chevron-left', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			<?php if ( $crumb_index === $crumbs_total - 1 ) : ?>
				<?php // آیتم پایانی همیشه «جاری» است — حتی اگر به شکل [برچسب، لینک] پاس داده شده باشد. ?>
				<span aria-current="page"><?php echo esc_html( is_array( $item ) ? (string) ( $item[0] ?? '' ) : (string) $item ); ?></span>
			<?php elseif ( is_array( $item ) && isset( $item[0], $item[1] ) ) : ?>
				<a href="<?php echo esc_url( $item[1] ); ?>"><?php echo esc_html( $item[0] ); ?></a>
			<?php else : ?>
				<span><?php echo esc_html( (string) $item ); ?></span>
			<?php endif; ?>
		</span>
	<?php endforeach; ?>
</nav>
