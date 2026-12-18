<?php
use JaamStore\Navigation\MegaMenuResolver as Nav;
use JaamStore\UI\Icons;
use JaamStore\Admin\ThemeOptions\StudioPresets as Art;
$slides = $args['hero']['enabled'] ? $args['hero']['slides'] : array();
$side   = $args['banners'];
$shop   = Nav::route( 'shop' ); ?>
<section class="showcase">
<?php
if ( $slides ) :
	?>
	<div class="main-banner" tabindex="0" aria-label="<?php esc_attr_e( 'ویترین', 'jaamstore' ); ?>">
	<?php foreach ( $slides as $i => $slide ) : ?>
<div class="slide-<?php echo esc_attr( sanitize_html_class( pathinfo( $slide['image'], PATHINFO_FILENAME ) ) ); ?>" data-slide
		<?php
		if ( $i ) {
			echo 'hidden';
		}
		?>
style="background:<?php echo esc_attr( $slide['color'] ); ?>">
		<?php
		if ( $slide['image'] ) :
			?>
			<img class="studio" src="<?php echo esc_url( Art::url( $slide['image'] ) ); ?>" alt=""><?php endif; ?>
<div class="hero-copy"><?php echo wp_kses( Icons::get( $slide['icon'], 36 ), \JaamStore\UI\Icons::allowed() ); ?><h1><?php echo esc_html( $slide['title'] ); ?></h1><p><?php echo esc_html( $slide['subtitle'] ); ?></p>
<a class="button dark" href="<?php echo esc_url( \JaamStore\Meta::populated( $slide['url'] ) ?? ( 'arrow-right-left' === $slide['icon'] ? Nav::route( 'compare' ) : $shop ) ); ?>"><?php echo esc_html( $slide['button'] ), wp_kses( Icons::get( 'arrow-left' ), \JaamStore\UI\Icons::allowed() ); ?></a></div></div>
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
		'top'    => 'audio',
		'bottom' => 'watch',
	) as $key => $style ) :
		$ad = $side[ $key ];
		?>
<a class="ad ad-<?php echo esc_attr( $style ); ?>" href="<?php echo esc_url( \JaamStore\Meta::populated( $ad['url'] ) ?? $shop ); ?>" style="background:<?php echo esc_attr( $ad['color'] ); ?>"><div class="ad-text"><h2><span class="jaam-wide"><?php echo esc_html( $ad['title'] ); ?></span><span class="jaam-small"><?php echo esc_html( \JaamStore\Meta::populated( $ad['mobile'] ) ?? $ad['title'] ); ?></span></h2><span><?php esc_html_e( 'مشاهده', 'jaamstore' ); ?> <?php echo wp_kses( Icons::get( 'arrow-left' ), \JaamStore\UI\Icons::allowed() ); ?></span></div>
		<?php
		if ( $ad['image'] ) :
			?>
		<div class="ad-image"><img src="<?php echo esc_url( Art::url( $ad['image'] ) ); ?>" alt=""></div><?php endif; ?></a>
		<?php endforeach; ?></div><?php endif; ?></section>
