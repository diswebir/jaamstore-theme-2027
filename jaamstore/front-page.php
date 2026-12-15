<?php
/**
 * صفحه اصلی — در فاز ۵ به «صفحه اصلی ساز کلاسیک» (تب ۴ پنل) وصل می‌شود.
 * تا آن زمان placeholder شکیل وضعیت خالی نمایش داده می‌شود.
 *
 * @package JaamStore
 */

get_header();
?>
<main id="main-content">
	<div class="wrap inner-page">
		<?php
		get_template_part(
			'template-parts/ui/page-head',
			null,
			[
				'title' => (string) get_bloginfo( 'name' ),
				'description' => (string) get_bloginfo( 'description' ),
			]
		);

		if ( have_posts() ) :
			while ( have_posts() ) :
				the_post();
				if ( '' !== trim( (string) get_the_content() ) ) :
					?>
					<div class="article-body"><?php the_content(); ?></div>
					<?php
				endif;
			endwhile;
		endif;

		get_template_part(
			'template-parts/ui/empty-state',
			null,
			[
				'icon' => 'layout-grid',
				'title' => __( 'صفحه اصلی فروشگاه در فاز ۵ ساخته می‌شود', 'jaamstore' ),
				'text' => __( 'تنظیمات اسلایدر، بنرها، ریل‌های محصول و بخش‌های دیگر را همین حالا از «جم استور ← صفحه اصلی ساز» می‌توانید بچینید؛ چیدمان نهایی پس از تکمیل فاز ۵ روی سایت نمایش داده می‌شود.', 'jaamstore' ),
			]
		);
		?>
	</div>
</main>
<?php
get_footer();
