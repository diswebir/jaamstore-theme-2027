<?php
/**
 * jaamstore — ردیف گوی‌های دسته‌بندی سریع (بخش category_row).
 *
 * @package JaamStore
 *
 * @var array $args {
 *     @type array $items آیتم‌های ساخته‌شده توسط HomeBuilder::orbs().
 * }
 */

use JaamStore\Storefront\HomeBuilder;
use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$items = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : HomeBuilder::orbs();

if ( ! $items ) {
	return;
}
?>
<nav class="quick-categories" aria-label="<?php esc_attr_e( 'دسته‌بندی‌های پرطرفدار', 'jaamstore' ); ?>">
	<?php foreach ( $items as $item ) : ?>
		<a href="<?php echo esc_url( $item['url'] ); ?>">
			<span class="category-orb orb-<?php echo esc_attr( $item['style'] ); ?>">
				<?php if ( $item['image'] ) : ?>
					<img src="<?php echo esc_url( $item['image'] ); ?>" alt="" loading="lazy">
				<?php else : ?>
					<?php echo Icons::get( 'LayoutGrid', 30, array( 'stroke-width' => '1.75' ) ); // phpcs:ignore ?>
				<?php endif; ?>
				<?php if ( ! empty( $item['cord'] ) ) : ?>
					<img class="cord" src="<?php echo esc_url( \JaamStore\Admin\ThemeOptions\StudioPresets::url( 'store/cord.webp' ) ); ?>" alt="" loading="lazy">
				<?php endif; ?>
			</span>
			<b><?php echo esc_html( $item['title'] ); ?></b>
		</a>
	<?php endforeach; ?>
	<a href="<?php echo esc_url( HomeBuilder::url( '/categories' ) ); ?>" class="all-cats">
		<span class="category-orb"><?php echo Icons::get( 'LayoutGrid', 38, array( 'stroke-width' => '1.75' ) ); // phpcs:ignore ?></span>
		<b><?php esc_html_e( 'همه دسته‌ها', 'jaamstore' ); ?></b>
	</a>
</nav>
