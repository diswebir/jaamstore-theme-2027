<?php
/**
 * jaamstore — سرتیتر بخش‌ها (SectionTitle)
 *
 * استفاده:
 *   get_template_part( 'template-parts/ui/section-title', null, array(
 *       'title'  => 'پیشنهادهای ویژه جم',
 *       'icon'   => 'Zap',
 *       'href'   => home_url( '/shop/' ),
 *       'label'  => 'مشاهده همه',
 *       'actions'=> '<button class="icon-button">…</button>', // کنترل‌های اسلایدر
 *   ) );
 *
 * @package JaamStore
 *
 * @var array $args {
 *     @type string $title   عنوان بخش (الزامی).
 *     @type string $icon    نام آیکون Lucide اختیاری.
 *     @type string $href    لینک «مشاهده همه» اختیاری.
 *     @type string $label   برچسب لینک همه (پیش‌فرض: مشاهده همه).
 *     @type string $actions HTML اسلات کنترل‌های اسلایدر.
 *     @type int    $icon_size اندازه آیکون (پیش‌فرض ۲۲).
 * }
 */

use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$title     = isset( $args['title'] ) ? (string) $args['title'] : '';
$icon      = isset( $args['icon'] ) ? (string) $args['icon'] : '';
$href      = isset( $args['href'] ) ? (string) $args['href'] : '';
$label     = isset( $args['label'] ) ? (string) $args['label'] : __( 'مشاهده همه', 'jaamstore' );
$actions   = isset( $args['actions'] ) ? (string) $args['actions'] : '';
$icon_size = isset( $args['icon_size'] ) ? (int) $args['icon_size'] : 22;

if ( '' === $title ) {
	return;
}
?>
<div class="section-heading">
	<h2>
		<?php if ( $icon ) : ?>
			<?php echo Icons::get( $icon, $icon_size ); // phpcs:ignore -- خروجی SVG امن ?>
		<?php endif; ?>
		<?php echo esc_html( $title ); ?>
	</h2>
	<div class="section-actions">
		<?php if ( $actions ) : ?>
			<?php echo $actions; // phpcs:ignore -- اسلات HTML امن ?>
		<?php endif; ?>
		<?php if ( $href ) : ?>
			<a class="all-link" href="<?php echo esc_url( $href ); ?>">
				<?php echo esc_html( $label ); ?>
				<?php echo Icons::get( 'ArrowLeft', 18 ); // phpcs:ignore -- خروجی SVG امن ?>
			</a>
		<?php endif; ?>
	</div>
</div>
