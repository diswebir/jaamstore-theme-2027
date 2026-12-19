<?php
/**
 * چیدمان مشترک صفحات خدمات مشتریان (ServicePage رفرنس — service.tsx).
 *
 * $args:
 *  - kind: faq|terms|licenses|contact (برای aria-current و بنر تماس)
 *  - content_html: محتوای اصلی صفحه (HTML تولیدشده توسط قالب فراخواننده)
 *
 * سایدبار «خدمات مشتریان» با همان helpLinks رفرنس؛ لینک‌ها از URLهای
 * سیستمی قالب ساخته می‌شوند تا نامک‌های فارسی/alias هم کار کنند.
 *
 * @package JaamStore
 */

use JaamStore\UI\Icons;

$kind         = isset( $args['kind'] ) ? (string) $args['kind'] : '';
$content_html = isset( $args['content_html'] ) ? (string) $args['content_html'] : '';

$links = array(
	array(
		'kind'  => 'tracing',
		'label' => __( 'پیگیری سفارش', 'jaamstore' ),
		'url'   => jaam_page_url( 'tracing', '/tracing' ),
	),
	array(
		'kind'  => 'faq',
		'label' => __( 'سوالات متداول', 'jaamstore' ),
		'url'   => jaam_page_url( 'faq', '/faq' ),
	),
	array(
		'kind'  => 'terms',
		'label' => __( 'قوانین و مقررات', 'jaamstore' ),
		'url'   => jaam_page_url( 'terms', '/terms' ),
	),
	array(
		'kind'  => 'licenses',
		'label' => __( 'مجوزهای فروشگاه', 'jaamstore' ),
		'url'   => jaam_page_url( 'licenses', '/licenses' ),
	),
	array(
		'kind'  => 'contact',
		'label' => __( 'ارتباط با ما', 'jaamstore' ),
		'url'   => jaam_page_url( 'contact', '/contact' ),
	),
);
?>
<div class="service-layout">
	<aside class="service-navigation">
		<h2><?php esc_html_e( 'خدمات مشتریان', 'jaamstore' ); ?></h2>
		<?php foreach ( $links as $service_link ) : ?>
			<a href="<?php echo esc_url( $service_link['url'] ); ?>"<?php echo $service_link['kind'] === $kind ? ' aria-current="page"' : ''; ?>>
				<?php echo esc_html( $service_link['label'] ); ?>
				<?php echo Icons::get( 'chevron-left', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			</a>
		<?php endforeach; ?>
	</aside>

	<div class="service-main">
		<?php if ( '' !== $content_html ) : // phpcs:ignore WordPress.Security.EscapeOutput -- HTML تولیدشده توسط قالب فراخواننده. ?>
			<?php echo $content_html; // phpcs:ignore WordPress.Security.EscapeOutput -- HTML تولیدشده توسط قالب فراخواننده. ?>
		<?php endif; ?>

		<?php if ( 'contact' !== $kind ) : ?>
			<a class="contact-line" href="<?php echo esc_url( jaam_page_url( 'contact', '/contact' ) ); ?>">
				<?php echo Icons::get( 'headset', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				<div>
					<strong><?php esc_html_e( 'نیاز به راهنمایی دارید؟', 'jaamstore' ); ?></strong>
					<p><?php esc_html_e( 'با کارشناسان جم استور در ارتباط باشید.', 'jaamstore' ); ?></p>
				</div>
				<?php echo Icons::get( 'arrow-left', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
			</a>
		<?php endif; ?>
	</div>
</div>
