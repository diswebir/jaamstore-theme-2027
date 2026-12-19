<?php
/**
 * ردیف گوی دسته‌بندی سریع (CategoryRow رفرنس — home.tsx).
 *
 * $args:
 *  - items: خروجی HomepageResolver::categories()
 *  - categories_url: نشانی صفحه «همه دسته‌بندی‌ها» (لینک پایانی «همه دسته‌ها»)
 *
 * @package JaamStore
 */

use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\UI\Icons;

$items          = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
$categories_url = isset( $args['categories_url'] ) ? (string) $args['categories_url'] : home_url( '/categories' );
if ( ! $items ) {
	return;
}

$cord_url = StudioPresets::store_url( 'cord' );
?>
<nav class="quick-categories" aria-label="<?php esc_attr_e( 'دسته‌بندی‌های پرطرفدار', 'jaamstore' ); ?>">
	<?php foreach ( $items as $item ) : ?>
	<a href="<?php echo esc_url( $item['url'] ); ?>">
		<span class="category-orb<?php echo '' !== $item['art'] ? ' orb-' . esc_attr( $item['art'] ) : ''; ?>">
			<?php if ( '' !== $item['image_url'] ) : ?>
			<img src="<?php echo esc_url( $item['image_url'] ); ?>" alt="" loading="lazy">
			<?php endif; ?>
			<?php if ( ! empty( $item['cord'] ) && '' !== $cord_url ) : ?>
			<img class="cord" src="<?php echo esc_url( $cord_url ); ?>" alt="" loading="lazy">
			<?php endif; ?>
		</span>
		<b><?php echo esc_html( $item['label'] ); ?></b>
	</a>
	<?php endforeach; ?>
	<a href="<?php echo esc_url( $categories_url ); ?>" class="all-cats">
		<span class="category-orb">
			<?php echo Icons::get( 'layout-grid', 38 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		</span>
		<b><?php esc_html_e( 'همه دسته‌ها', 'jaamstore' ); ?></b>
	</a>
</nav>
