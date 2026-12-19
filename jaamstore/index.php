<?php
/**
 * قالب پشتیبان اصلی — آرشیو عمومی (قالب‌های اختصاصی فروشگاه، مجله و خدمات در فایل‌های هم‌نام خودشان‌اند).
 *
 * @package JaamStore
 */

get_header();
?>
<main id="main-content">
	<div class="wrap inner-page">
		<?php if ( have_posts() ) : ?>
			<?php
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
				array(
					'icon'  => 'search-x',
					'title' => __( 'محتوایی برای نمایش نیست', 'jaamstore' ),
					'text'  => __( 'هنوز محصول یا مقاله‌ای منتشر نشده است. پس از افزودن محتوا از پیشخوان کلاسیک، قالب به‌صورت خودکار آن را نمایش می‌دهد.', 'jaamstore' ),
				)
			);
			?>
		<?php endif; ?>
	</div>
</main>
<?php
get_footer();
