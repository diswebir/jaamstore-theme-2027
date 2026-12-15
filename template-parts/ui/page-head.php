<?php
/**
 * jaamstore — سرتیتر صفحات داخلی (PageHead)
 *
 * استفاده:
 *   get_template_part( 'template-parts/ui/page-head', null, array(
 *       'title'       => 'همه دسته‌بندی‌ها',
 *       'description' => 'توضیح اختیاری…',
 *       'actions'     => '<span class="count">۲۴ محصول</span>', // اسلات اکشن سمت چپ
 *   ) );
 *
 * @package JaamStore
 *
 * @var array $args {
 *     @type string $title       عنوان H1 (الزامی).
 *     @type string $description توضیح اختیاری.
 *     @type string $actions     HTML اسلات اکشن (شمارنده محصولات، دکمه استعلام، باکس جستجو…).
 * }
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$title       = isset( $args['title'] ) ? (string) $args['title'] : '';
$description = isset( $args['description'] ) ? (string) $args['description'] : '';
$actions     = isset( $args['actions'] ) ? (string) $args['actions'] : '';

if ( '' === $title ) {
	return;
}
?>
<div class="page-head">
	<div>
		<h1><?php echo esc_html( $title ); ?></h1>
		<?php if ( '' !== $description ) : ?>
			<p><?php echo esc_html( $description ); ?></p>
		<?php endif; ?>
	</div>
	<?php if ( '' !== $actions ) : ?>
		<div class="page-head-actions"><?php echo $actions; // phpcs:ignore -- اسلات HTML امن ?> </div>
	<?php endif; ?>
</div>
