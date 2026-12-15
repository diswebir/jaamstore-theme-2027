<?php
/**
 * صفحه ۴۰۴ اختصاصی جم استور (وضعیت خالی استاندارد).
 *
 * @package JaamStore
 */

get_header();
?>
<main id="main-content">
	<div class="wrap inner-page">
		<?php
		get_template_part(
			'template-parts/ui/crumbs',
			null,
			[ 'items' => [ __( 'صفحه یافت نشد', 'jaamstore' ) ] ]
		);
		get_template_part(
			'template-parts/ui/empty-state',
			null,
			[
				'icon' => 'search-x',
				'title' => __( 'این صفحه پیدا نشد', 'jaamstore' ),
				'text' => __( 'ممکن است آدرس را اشتباه وارد کرده باشید یا محصول/مقاله حذف شده باشد. از فروشگاه ادامه دهید.', 'jaamstore' ),
			]
		);
		?>
	</div>
</main>
<?php
get_footer();
