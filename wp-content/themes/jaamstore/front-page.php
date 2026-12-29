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
	elseif ( 'offers' === $section ) :
		get_template_part( 'template-parts/catalog/special-offers', null, $config );
	elseif ( 'first' === $section || 'second' === $section ) :
		$janebi_term = taxonomy_exists( 'product_cat' ) ? get_term_by( 'slug', 'janebi', 'product_cat' ) : false;
		if ( 'second' === $section && 0 === (int) $config['category'] && 'manual' !== $config['source'] && empty( $config['products'] ) && $janebi_term instanceof \WP_Term ) {
			$config['category'] = $janebi_term->term_id;
			$janebi_link        = get_term_link( $janebi_term );
			if ( ! is_wp_error( $janebi_link ) ) {
				$config['url'] = \JaamStore\Meta::populated( $config['url'] ) ?? $janebi_link;
			}
		} elseif ( 'first' === $section ) {
			$config['url'] = \JaamStore\Meta::populated( $config['url'] ) ?? add_query_arg( 'available', '1', $shop );
			if ( 'manual' !== $config['source'] && 0 === (int) $config['category'] ) {
				$config['brand_priority'] = true;
			}
			if ( 'featured' === $config['source'] && 0 === (int) $config['category'] && ! empty( $home['second']['enabled'] ) && $janebi_term instanceof \WP_Term && ( 0 === (int) $home['second']['category'] || (int) $home['second']['category'] === $janebi_term->term_id ) ) {
				$config['exclude_category'] = $janebi_term->term_id;
			}
		}
		$config['url']        = \JaamStore\Meta::populated( $config['url'] ) ?? $shop;
		$config['card_style'] = \JaamStore\Catalog\Storefront::card_style( 'first' === $section ? 'home_first' : 'home_second' );
		$rail_items           = \JaamStore\Catalog\Storefront::products( $config, $config['exclude'] ?? 0 );
		$config['items']      = $rail_items;
		get_template_part( 'template-parts/catalog/product-rail', null, $config );
		if ( 'first' === $section && $rail_items && $brand['show_note'] && $brand['note'] && post_type_exists( 'product' ) && wp_count_posts( 'product' )->publish ) :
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
			foreach ( array( $row['image'], $row['pair'] ?? '' ) as $pair_index => $image ) {
				if ( 'compare' === $name && 1 === $pair_index ) {
					echo '<span>', wp_kses( Icons::get( 'arrow-right-left', 21 ), \JaamStore\UI\Icons::allowed() ), '</span>';
				}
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
				'label' => __( 'همه مقاله‌ها', 'jaamstore' ),
			)
		);
		?>
	<div class="article-grid">
		<?php
		foreach ( $articles as $article ) :
			get_template_part(
				'template-parts/magazine/card',
				null,
				array(
					'item' => $article,
				)
			);
		endforeach;
		?>
	</div></section>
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
