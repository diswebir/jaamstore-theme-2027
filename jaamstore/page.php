<?php
/**
 * قالب پیش‌فرض برگه‌های عمومی کلاسیک (قالب‌های اختصاصی در page-templates/ در فازهای ۵ تا ۷ می‌آیند).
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
				[ 'items' => [ get_the_title() ] ]
			);
			get_template_part(
				'template-parts/ui/page-head',
				null,
				[ 'title' => get_the_title() ]
			);
			?>
			<div class="article-body">
				<?php the_content(); ?>
			</div>
		<?php endwhile; ?>
	</div>
</main>
<?php
get_footer();
