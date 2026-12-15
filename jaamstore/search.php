<?php
/**
 * نتایج جستجوی وردپرس — جستجوی زنده فروشگاه در فاز ۴ (AJAX) و فیلتر فروشگاه در فاز ۵ می‌آید.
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
				'title' => __( 'نتایج جستجو', 'jaamstore' ),
				'description' => sprintf(
					/* translators: %s: عبارت جستجو */
					__( 'نتایج برای «%s»', 'jaamstore' ),
					get_search_query()
				),
			]
		);

		if ( have_posts() ) :
			while ( have_posts() ) :
				the_post();
				?>
				<article>
					<h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
					<?php the_excerpt(); ?>
				</article>
			<?php endwhile; ?>
		<?php else : ?>
			<?php
			get_template_part(
				'template-parts/ui/empty-state',
				null,
				[
					'icon' => 'search-x',
					'title' => __( 'نتیجه‌ای پیدا نشد', 'jaamstore' ),
					'text' => __( 'نام دیگری را امتحان کنید یا به فروشگاه بروید.', 'jaamstore' ),
				]
			);
			?>
		<?php endif; ?>
	</div>
</main>
<?php
get_footer();
