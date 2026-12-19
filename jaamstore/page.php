<?php
/**
 * قالب پیش‌فرض برگه‌های عمومی کلاسیک (فاز ۷ گام ۲).
 *
 * هر برگه تازه‌ای (درباره ما، شرایط اقساط و…) بدون قالب اختصاصی با مسیر
 * راهنما، سرتیتر استاندارد و تایپوگرافی .article-body رندر می‌شود.
 *
 * @package JaamStore
 */

get_header();
?>
<main id="main-content">
	<div class="wrap inner-page">
		<?php
		while ( have_posts() ) :
			the_post();
			get_template_part(
				'template-parts/ui/crumbs',
				null,
				array( 'items' => array( get_the_title() ) )
			);
			get_template_part(
				'template-parts/ui/page-head',
				null,
				array( 'title' => get_the_title() )
			);
			?>
			<?php if ( has_post_thumbnail() ) : ?>
				<?php
				the_post_thumbnail(
					'jaam-article-cover',
					array(
						'class' => 'article-cover',
						'alt'   => esc_attr( get_the_title() ),
					)
				);
				?>
			<?php endif; ?>
			<div class="article-body">
				<?php the_content(); ?>
			</div>
		<?php endwhile; ?>
	</div>
</main>
<?php
get_footer();
