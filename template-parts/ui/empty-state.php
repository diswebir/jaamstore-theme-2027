<?php
/**
 * jaamstore — وضعیت خالی استاندارد (.empty-state)
 *
 * برای دسته‌بندی‌های تازه‌ساخته بدون محصول، نتایج جستجوی خالی، سبد خرید
 * خالی، علاقه‌مندی خالی و صفحه ۴۰۴.
 *
 * استفاده:
 *   get_template_part( 'template-parts/ui/empty-state', null, array(
 *       'icon'   => 'ShoppingCart',
 *       'title'  => 'سبد خرید شما خالی است',
 *       'text'   => 'هنوز محصولی به سبد اضافه نکرده‌اید.',
 *       'href'   => home_url( '/shop/' ),
 *       'action' => 'رفتن به فروشگاه',
 *   ) );
 *
 * @package JaamStore
 *
 * @var array $args {
 *     @type string $icon   نام آیکون Lucide (پیش‌فرض: SearchX).
 *     @type string $title  عنوان (الزامی).
 *     @type string $text   متن توضیح.
 *     @type string $href   لینک دکمه اقدام (پیش‌فرض: فروشگاه).
 *     @type string $action متن دکمه اقدام.
 * }
 */

use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$icon   = isset( $args['icon'] ) ? (string) $args['icon'] : 'SearchX';
$title  = isset( $args['title'] ) ? (string) $args['title'] : __( 'محتوایی پیدا نشد', 'jaamstore' );
$text   = isset( $args['text'] ) ? (string) $args['text'] : '';
$href   = isset( $args['href'] ) ? (string) $args['href'] : home_url( '/shop/' );
$action = isset( $args['action'] ) ? (string) $args['action'] : __( 'رفتن به فروشگاه', 'jaamstore' );
?>
<div class="empty-state">
	<div class="empty-symbol">
		<?php echo Icons::get( $icon, 33 ); // phpcs:ignore -- خروجی SVG امن ?>
	</div>
	<h2><?php echo esc_html( $title ); ?></h2>
	<?php if ( '' !== $text ) : ?>
		<p><?php echo esc_html( $text ); ?></p>
	<?php endif; ?>
	<a href="<?php echo esc_url( $href ); ?>" class="button yellow">
		<?php echo esc_html( $action ); ?>
		<?php echo Icons::get( 'ArrowLeft', 18 ); // phpcs:ignore -- خروجی SVG امن ?>
	</a>
</div>
