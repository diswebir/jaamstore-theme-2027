<?php
use JaamStore\Navigation\MegaMenuResolver as Nav;
use JaamStore\UI\Icons;
use JaamStore\Admin\ThemeOptions\StudioPresets as Art;
$slides          = $args['hero']['enabled'] ? $args['hero']['slides'] : array();
$side            = $args['banners'];
$shop            = Nav::route( 'shop' );
$category_target = static function ( string $slug, array $query = array() ) use ( $shop ): string {
	$term = get_term_by( 'slug', $slug, 'product_cat' );
	$link = $term instanceof \WP_Term ? get_term_link( $term ) : '';
	if ( ! $link || is_wp_error( $link ) ) {
		return $shop;
	}
	return $query ? add_query_arg( $query, $link ) : $link;
};
$slide_targets   = array(
	'studio' => static fn(): string => $category_target( 'apple-phone', array( 'q' => 'آیفون ۱۷' ) ),
	'air'    => static fn(): string => $category_target( 'apple-macbook', array( 'q' => 'مک‌بوک ایر' ) ),
	'galaxy' => static fn(): string => $category_target( 'samsung-phone' ),
	'phones' => static fn(): string => Nav::route( 'compare' ),
);
?>
<section class="showcase">
<?php
if ( $slides ) :
	?>
	<div class="main-banner" role="region" aria-roledescription="<?php esc_attr_e( 'اسلایدر', 'jaamstore' ); ?>" tabindex="0" aria-label="<?php esc_attr_e( 'ویترین', 'jaamstore' ); ?>">
	<?php
	foreach ( $slides as $i => $slide ) :
		$variant     = sanitize_html_class( pathinfo( $slide['image'], PATHINFO_FILENAME ) );
		$slide_style = '' !== $slide['color'] ? ' style="background:' . esc_attr( $slide['color'] ) . '"' : '';
		$slide_url   = \JaamStore\Meta::populated( $slide['url'] );
		if ( ! $slide_url ) {
			if ( isset( $slide_targets[ $variant ] ) ) {
				$slide_url = $slide_targets[ $variant ]();
			} elseif ( 'arrow-right-left' === $slide['icon'] ) {
				$slide_url = Nav::route( 'compare' );
			} else {
				$slide_url = $shop;
			}
		}
		?>
<div class="slide-<?php echo esc_attr( $variant ); ?>" data-slide <?php echo $i ? 'hidden' : ''; ?><?php echo $slide_style; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped when built above. ?>>
		<?php
		if ( $slide['image'] ) :
			?>
			<img class="studio"<?php echo 0 === $i ? ' fetchpriority="high"' : ''; ?> src="<?php echo esc_url( Art::url( $slide['image'] ) ); ?>" alt=""><?php endif; ?>
<div class="hero-copy">
		<?php
		echo wp_kses( Icons::get( $slide['icon'], 36, array( 'class' => 'apple-mark' ) ), \JaamStore\UI\Icons::allowed() );
		$heading = 0 === $i ? 'h1' : 'h2';
		printf( '<%1$s>%2$s</%1$s>', $heading, esc_html( $slide['title'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal tag name.
		?>
	<p><?php echo esc_html( $slide['subtitle'] ); ?></p>
<a class="button dark" href="<?php echo esc_url( $slide_url ); ?>"><?php echo esc_html( $slide['button'] ), wp_kses( Icons::get( 'arrow-left' ), \JaamStore\UI\Icons::allowed() ); ?></a></div></div>
	<?php endforeach; if ( count( $slides ) > 1 ) : ?>
<div class="slide-dots">
		<?php
		foreach ( $slides as $i => $slide ) :
			?>
	<button aria-current="<?php echo $i ? 'false' : 'true'; ?>" aria-label="<?php echo esc_attr( $slide['title'] ); ?>"><span></span></button><?php endforeach; ?></div>
<div class="slide-arrows"><button aria-label="<?php esc_attr_e( 'قبلی', 'jaamstore' ); ?>"><?php echo wp_kses( Icons::get( 'chevron-right' ), \JaamStore\UI\Icons::allowed() ); ?></button><button aria-label="<?php esc_attr_e( 'بعدی', 'jaamstore' ); ?>"><?php echo wp_kses( Icons::get( 'chevron-left' ), \JaamStore\UI\Icons::allowed() ); ?></button></div>
	<?php endif; ?></div><?php endif; if ( $side['enabled'] ) : ?>
<div class="side-banners">
	<?php
	foreach ( array(
		'top'    => array( 'audio', 'handsf' ),
		'bottom' => array( 'watch', 'watch' ),
	) as $key => [$style, $default_cat] ) :
		$ad       = $side[ $key ];
		$ad_style = '' !== $ad['color'] ? ' style="background:' . esc_attr( $ad['color'] ) . '"' : '';
		$ad_url   = \JaamStore\Meta::populated( $ad['url'] ) ?? $category_target( $default_cat );
		?>
<a class="ad ad-<?php echo esc_attr( $style ); ?>" href="<?php echo esc_url( $ad_url ); ?>"<?php echo $ad_style; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped when built above. ?>><div class="ad-text"><h2><span class="jaam-wide"><?php echo esc_html( $ad['title'] ); ?></span><span class="jaam-small"><?php echo esc_html( \JaamStore\Meta::populated( $ad['mobile'] ) ?? $ad['title'] ); ?></span></h2><span><?php esc_html_e( 'مشاهده همه', 'jaamstore' ); ?> <?php echo wp_kses( Icons::get( 'arrow-left', 16 ), \JaamStore\UI\Icons::allowed() ); ?></span></div>
		<?php
		if ( $ad['image'] ) :
			?>
		<div class="ad-image"><img src="<?php echo esc_url( Art::url( $ad['image'] ) ); ?>" alt=""></div><?php endif; ?></a>
		<?php endforeach; ?></div><?php endif; ?></section>
