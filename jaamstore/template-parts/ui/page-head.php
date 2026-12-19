<?php
/**
 * سرتیتر صفحات داخلی (PageHead رفرنس — ui.tsx).
 *
 * $args:
 *  - title: عنوان h1
 *  - description: توضیح اختیاری زیر عنوان
 *  - actions_html: HTML از پیش رندرشده اکشن‌های سمت چپ (شمارنده، دکمه و...)
 *    — چون get_template_part اسلات ندارد، محتوای اکشن به صورت رشته HTML
 *    بافرشده از قالب فراخواننده پاس داده می‌شود (کد خود قالب، نه ورودی کاربر).
 *
 * @package JaamStore
 */

$head_title   = isset( $args['title'] ) ? (string) $args['title'] : '';
$description  = isset( $args['description'] ) ? (string) $args['description'] : '';
$actions_html = isset( $args['actions_html'] ) ? (string) $args['actions_html'] : '';
?>
<div class="page-head">
	<div>
		<h1><?php echo esc_html( $head_title ); ?></h1>
		<?php if ( '' !== $description ) : ?>
			<p><?php echo esc_html( $description ); ?></p>
		<?php endif; ?>
	</div>
	<?php if ( '' !== $actions_html ) : ?>
		<?php echo $actions_html; // phpcs:ignore WordPress.Security.EscapeOutput -- HTML تولیدشده توسط خود قالب. ?>
	<?php endif; ?>
</div>
