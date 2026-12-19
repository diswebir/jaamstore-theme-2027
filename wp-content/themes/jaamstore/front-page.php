<?php
use JaamStore\Navigation\MegaMenuResolver as Nav;
use JaamStore\UI\Icons;
use JaamStore\Admin\ThemeOptions\StudioPresets as Art;
// WordPress prioritizes front-page.php over the selected page template.
if ( is_page_template( 'page-templates/template-builder.php' ) ) {
	get_template_part( 'page-templates/template-builder' );
	return;
}
get_header();
$home          = jaam_settings( 'home' );
$brand         = jaam_settings( 'brand' );
$shop          = Nav::route( 'shop' );
$hero_rendered = false;
?>
<main class="wrap home-wrap" id="main">
<?php
foreach ( $home as $section => $config ) :
	if ( ! $config['enabled'] ) {
		continue;
	}
	if ( in_array( $section, array( 'hero', 'banners' ), true ) ) :
		if ( $hero_rendered ) {
			continue;
		}
		$hero_rendered = true;
		get_template_part( 'template-parts/catalog/showcase', null, $home );
	elseif ( 'first' === $section || 'second' === $section ) :
		$config['url'] = \JaamStore\Meta::populated( $config['url'] ) ?? $shop;
		get_template_part( 'template-parts/catalog/product-rail', null, $config );
		if ( 'first' === $section && $brand['show_note'] && $brand['note'] && post_type_exists( 'product' ) && wp_count_posts( 'product' )->publish ) :
			echo '<p class="catalog-note">', esc_html( $brand['note'] ), '</p>';
		endif;
	elseif ( 'orbs' === $section || 'brands' === $section ) :
		get_template_part( 'template-parts/catalog/choices', null, $config + array( 'orbs' => 'orbs' === $section ) );
	elseif ( 'decisions' === $section ) :
		?>
	<section class="decision-links">
		<?php
		foreach ( array(
			'compare' => 'compare',
			'daily'   => 'daily-price',
		) as $name => $page ) :
			$row = $config[ $name ];
			?>
	<a class="decision-<?php echo 'daily' === $name ? 'price' : 'compare'; ?>" href="<?php echo esc_url( \JaamStore\Meta::populated( $row['url'] ) ?? Nav::route( $page ) ); ?>">
	<div><h2><?php echo esc_html( $row['title'] ); ?></h2><p><?php echo esc_html( $row['subtitle'] ); ?></p><b><?php echo esc_html( \JaamStore\Meta::populated( $row['button'] ) ?? esc_html__( 'مشاهده', 'jaamstore' ) ), wp_kses( Icons::get( 'arrow-left' ), \JaamStore\UI\Icons::allowed() ); ?></b></div>
			<?php
			if ( 'compare' === $name ) {
				echo '<div class="decision-art">';
			}
			foreach ( array( $row['image'], $row['pair'] ?? '' ) as $image ) {
				if ( $image ) {
							printf( '<img loading="lazy" src="%s" alt="">', esc_url( Art::url( $image ) ) );
				}
			}
			if ( 'compare' === $name ) {
				echo '</div>';
			}
			?>
		</a>
		<?php endforeach; ?></section>
		<?php
	elseif ( 'magazine' === $section ) :
		$articles = get_posts(
			array(
				'numberposts'  => $config['count'],
				'cat'          => $config['category'],
				'post_status'  => 'publish',
				'has_password' => false,
			)
		);
		if ( ! $articles ) {
			continue;
		}
		?>
	<section class="mag-tease">
		<?php
		get_template_part(
			'template-parts/ui/section-title',
			null,
			array(
				'title' => $config['title'],
				'icon'  => 'book-open',
				'url'   => Nav::route( 'blog' ),
			)
		);
		?>
	<div class="jaam-posts"><?php foreach ( $articles as $article ) : ?>
	<a href="<?php echo esc_url( get_permalink( $article ) ); ?>"><?php echo get_the_post_thumbnail( $article, 'jaam-article-card' ); ?><h3><?php echo esc_html( $article->post_title ); ?></h3></a>
	<?php endforeach; ?></div></section>
	<?php elseif ( 'benefits' === $section && $config['items'] ) : ?>
	<section class="benefits"><?php foreach ( $config['items'] as $position => $row ) : ?>
	<a href="<?php echo esc_url( \JaamStore\Meta::populated( $row['url'] ) ?? Nav::route( array( 'faq', 'terms', 'contact', 'tracing' )[ $position ] ?? 'contact' ) ); ?>"><?php echo wp_kses( Icons::get( $row['icon'], 32 ), \JaamStore\UI\Icons::allowed() ); ?><div><strong><?php echo esc_html( $row['title'] ); ?></strong><small><?php echo esc_html( $row['description'] ); ?></small></div></a>
	<?php endforeach; ?></section>
		<?php
	endif;
endforeach;
?>
</main>
<?php get_footer(); ?>
