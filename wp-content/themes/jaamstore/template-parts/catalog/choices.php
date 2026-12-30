<?php
use JaamStore\Catalog\Storefront;
use JaamStore\Meta;
use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\Navigation\MegaMenuResolver;
use JaamStore\UI\Icons;
$orbs  = $args['orbs'];
$items = $args['items'];
if ( 'auto' === $args['mode'] ) {
	if ( $orbs ) {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'meta_key'   => '_jaam_show_orb',
				'meta_value' => '1',
			)
		);
		if ( is_array( $terms ) && $terms ) {
			$items = array();
			foreach ( $terms as $term ) {
				$id      = $term->term_id;
				$items[] = array(
					'category' => $id,
					'cord'     => get_term_meta( $id, '_jaam_cord', true ) === '1',
					'order'    => (int) Meta::text( get_term_meta( $id, '_jaam_orb_order', true ) ),
					'style'    => Meta::populated( Meta::text( get_term_meta( $id, '_jaam_orb_style', true ) ) ) ?? 'orange',
				);
			}
			usort( $items, static fn( $a, $b ) => $a['order'] <=> $b['order'] );
		} else {
			// Mirror the reference quick-category strip when no term meta overrides exist.
			$presets = array(
				array( 'mobile-phone', __( 'گوشی موبایل', 'jaamstore' ), 'orange', false, '' ),
				array( 'stock', __( 'گوشی کارکرده', 'jaamstore' ), 'blue', false, '' ),
				array( 'kabl', __( 'کابل و شارژر', 'jaamstore' ), 'plug', true, '' ),
				array( 'watch', __( 'ساعت هوشمند', 'jaamstore' ), 'graphite', false, '' ),
				array( 'handsf', __( 'هندزفری', 'jaamstore' ), 'buds', false, '' ),
				array( 'speaker', __( 'اسپیکر', 'jaamstore' ), 'speaker', false, '' ),
				array( 'janebi', __( 'پاوربانک', 'jaamstore' ), 'battery', false, 'پاوربانک' ),
				array( 'apple-macbook', __( 'مک‌بوک', 'jaamstore' ), 'air', false, '' ),
			);
			$items   = array();
			foreach ( $presets as [$slug, $label, $style, $cord, $search_q] ) {
				$term = get_term_by( 'slug', $slug, 'product_cat' );
				if ( ! ( $term instanceof \WP_Term ) ) {
					continue;
				}
				$term_url = get_term_link( $term );
				if ( is_wp_error( $term_url ) ) {
					continue;
				}
				$custom_art = Meta::populated( Meta::text( get_term_meta( $term->term_id, '_jaam_cat_art', true ) ) );
				$items[]    = array(
					'category'   => $term->term_id,
					'title'      => $label,
					'wide_intro' => 'buds' === $style ? __( 'ایرپاد و ', 'jaamstore' ) : '',
					'url'        => '' !== $search_q ? add_query_arg( 'q', $search_q, $term_url ) : $term_url,
					'image'      => $custom_art ?? ( 'store/' . $style . '.webp' ),
					'style'      => $style,
					'cord'       => $cord,
				);
			}
			if ( ! $items ) {
				$terms = get_terms(
					array(
						'taxonomy'   => 'product_cat',
						'hide_empty' => true,
						'exclude'    => array( (int) get_option( 'default_product_cat' ) ),
						'orderby'    => 'count',
						'order'      => 'DESC',
						'number'     => 8,
						'meta_query' => array(
							array(
								'key'     => '_jaam_show_orb',
								'compare' => 'NOT EXISTS',
							),
						),
					)
				);
				if ( ! is_array( $terms ) ) {
					return;
				}
				$items = array();
				foreach ( $terms as $term ) {
					$id      = $term->term_id;
					$items[] = array(
						'category' => $id,
						'cord'     => get_term_meta( $id, '_jaam_cord', true ) === '1',
						'order'    => (int) Meta::text( get_term_meta( $id, '_jaam_orb_order', true ) ),
						'style'    => Meta::populated( Meta::text( get_term_meta( $id, '_jaam_orb_style', true ) ) ) ?? 'orange',
					);
				}
			}
		}
	} else {
		$parent_id = (int) $args['parent'];
		if ( ! $parent_id ) {
			$mobile_root = get_term_by( 'slug', 'mobile-phone', 'product_cat' );
			if ( ! ( $mobile_root instanceof \WP_Term ) ) {
				return;
			}
			$parent_id = $mobile_root->term_id;
		}
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'parent'     => $parent_id,
				'hide_empty' => false,
				'orderby'    => 'count',
				'order'      => 'DESC',
			)
		);
		if ( ! is_array( $terms ) || ! $terms ) {
			return;
		}
		$terms = array_slice( Storefront::sort_brand_terms( $terms ), 0, 6 );
		$items = array();
		foreach ( $terms as $term ) {
			$items[] = array( 'category' => $term->term_id );
		}
	}
}
if ( ! $items && ! $orbs ) {
	return;
}
if ( ! $orbs ) {
	echo '<section class="brand-choices">';
	get_template_part(
		'template-parts/ui/section-title',
		null,
		array(
			'title' => __( 'خرید بر اساس برند', 'jaamstore' ),
			'url'   => MegaMenuResolver::route( 'categories' ),
		)
	);
}
?>
<?php if ( $orbs ) : ?>
<nav class="quick-categories" aria-label="<?php esc_attr_e( 'دسته‌بندی‌های پرطرفدار', 'jaamstore' ); ?>">
<?php else : ?>
<div class="brand-links">
<?php endif; ?>
<?php
foreach ( $items as $row ) :
	$id   = $row['category'];
	$term = $id ? get_term( $id, 'product_cat' ) : null;
	if ( is_wp_error( $term ) ) {
		continue;
	}
	$url = Meta::populated( $row['url'] ?? '' ) ?? ( $term ? get_term_link( $term ) : '' );
	if ( ! $url || is_wp_error( $url ) ) {
		continue;
	}
	$raw_title = Meta::populated( $row['title'] ?? '' ) ?? ( Meta::populated( Meta::text( get_term_meta( $id, '_jaam_short_label', true ) ) ) ?? ( $term->name ?? '' ) );
	$title     = $orbs ? $raw_title : trim( (string) preg_replace( array( '/\s*\|.*$/u', '/^گوشی\s+/u' ), '', $raw_title ) );
	if ( '' === $title ) {
		$title = $raw_title;
	}
	$image     = Meta::populated( StudioPresets::url( $row['image'] ?? '' ) ) ?? Storefront::art( $id );
	$brand_key = $orbs ? '' : Storefront::brand_mark_key( ( $term instanceof \WP_Term ? $term->slug . ' ' . $term->name : '' ) . ' ' . $raw_title );
	$brand_svg = '' !== $brand_key ? Icons::brand_mark( $brand_key ) : '';
	?>
<a href="<?php echo esc_url( $url ); ?>"<?php echo '' !== $brand_svg ? ' data-brand="' . esc_attr( $brand_key ) . '"' : ''; ?>>
	<?php
	if ( $orbs ) :
		?>
	<span class="category-orb orb-<?php echo esc_attr( sanitize_html_class( $row['style'] ?? 'orange' ) ); ?>">
		<?php
		if ( $image ) :
			?>
	<img loading="lazy" src="<?php echo esc_url( $image ); ?>" alt="">
			<?php
		else :
			echo wp_kses( Icons::get( 'layout-grid', 32 ), Icons::allowed() );
		endif; if ( ! empty( $row['cord'] ) ) :
			?>
	<img class="cord" src="<?php echo esc_url( StudioPresets::url( 'store/cord.webp' ) ); ?>" alt=""><?php endif; ?></span><b>
		<?php
		if ( ! empty( $row['wide_intro'] ) ) :
			?>
			<span class="wide-label"><?php echo esc_html( $row['wide_intro'] ); ?></span><?php endif; ?><?php echo esc_html( $title ); ?></b>
		<?php
	else :
		?>
	<strong><?php echo esc_html( $title ); ?></strong>
		<?php if ( '' !== $brand_svg ) : ?>
	<span class="brand-mark"><?php echo wp_kses( $brand_svg, Icons::allowed() ); ?></span>
		<?php else : ?>
			<?php echo wp_kses( Icons::get( 'chevron-left', 18 ), Icons::allowed() ); ?>
		<?php endif; ?>
	<?php endif; ?></a>
	<?php
endforeach;
if ( $orbs ) :
	?>
	<a class="all-cats" href="<?php echo esc_url( MegaMenuResolver::route( 'categories' ) ); ?>"><span class="category-orb"><?php echo wp_kses( Icons::get( 'layout-grid', 38 ), Icons::allowed() ); ?></span><b><?php echo esc_html( jaam_label( 'general', 'categories' ) ); ?></b></a></nav>
	<?php
else :
	?>
</div></section>
	<?php
endif;
?>
