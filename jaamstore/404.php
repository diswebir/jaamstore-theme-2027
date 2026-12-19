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
			array( 'items' => array( __( 'صفحه یافت نشد', 'jaamstore' ) ) )
		);
		get_template_part(
			'template-parts/ui/empty-state',
			null,
			array(
				'icon'   => 'search-x',
				'title'  => __( 'صفحه پیدا نشد', 'jaamstore' ),
				'text'   => __( 'این نشانی معتبر نیست یا محتوای آن جابه‌جا شده است.', 'jaamstore' ),
				'href'   => home_url( '/' ),
				'action' => __( 'بازگشت به خانه', 'jaamstore' ),
			)
		);
		?>
	</div>
</main>
<?php
get_footer();
