<?php
/**
 * jaamstore — قالب پشتیبان اصلی (Fallback)
 *
 * در فازهای بعدی، صفحات اصلی توسط front-page.php، قالب‌های برگه و
 * قالب‌های ووکامرس ارائه می‌شوند؛ این فایل صرفاً پشتیبان استاندارد وردپرس است.
 * (header.php و footer.php پوسته سراسری در فاز ۴ اضافه می‌شوند.)
 *
 * @package JaamStore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>

<a class="skip" href="#content"><?php esc_html_e( 'رفتن به محتوای اصلی', 'jaamstore' ); ?></a>

<main id="content" class="wrap inner-page">
	<?php if ( have_posts() ) : ?>
		<?php while ( have_posts() ) : ?>
			<?php the_post(); ?>
			<article <?php post_class(); ?>>
				<div class="page-head">
					<h1><?php the_title(); ?></h1>
				</div>
				<?php the_content(); ?>
			</article>
		<?php endwhile; ?>
	<?php else : ?>
		<?php
		get_template_part(
			'template-parts/ui/empty-state',
			null,
			array(
				'icon'  => 'SearchX',
				'title' => __( 'محتوایی پیدا نشد', 'jaamstore' ),
				'text'  => __( 'صفحه‌ای که به دنبال آن بودید وجود ندارد یا هنوز محتوایی ثبت نشده است.', 'jaamstore' ),
			)
		);
		?>
	<?php endif; ?>
</main>

<?php wp_footer(); ?>
</body>
</html>
