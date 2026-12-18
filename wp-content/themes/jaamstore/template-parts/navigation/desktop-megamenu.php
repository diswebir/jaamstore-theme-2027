<?php
use JaamStore\Navigation\{MegaMenuResolver as Nav, Shell};
use JaamStore\UI\Icons;
use JaamStore\Admin\ThemeOptions\StudioPresets;
$groups = $args['groups'];
?>
<nav class="desktop-nav"><div class="wrap nav-inner"><div class="nav-row">
<?php if ( $groups ) : ?>
<button class="nav-choice category-trigger" data-group="0" aria-controls="mega-menu" aria-expanded="false"><?php echo wp_kses( Icons::get( 'menu' ), \JaamStore\UI\Icons::allowed() ); ?><?php esc_html_e( 'دسته‌بندی کالاها', 'jaamstore' ); ?><?php echo wp_kses( Icons::get( 'chevron-down', 16 ), \JaamStore\UI\Icons::allowed() ); ?></button>
	<?php
else :
	?>
	<a href="<?php echo esc_url( Nav::route( 'categories' ) ); ?>"><?php esc_html_e( 'دسته‌بندی کالاها', 'jaamstore' ); ?></a>
	<?php
endif;
Shell::menu( 'desktop_bar', $groups );
foreach ( $groups as $i => $group ) :
	?>
<button class="nav-choice" data-group="<?php echo (int) $i; ?>" aria-controls="mega-menu" aria-expanded="false"><?php echo esc_html( $group['title'] ), wp_kses( Icons::get( 'chevron-down', 16 ), \JaamStore\UI\Icons::allowed() ); ?></button>
<?php endforeach; ?></div><?php Shell::support(); ?></div>
<div class="wrap mega-container" hidden><div class="mega-menu" id="mega-menu">
<div class="mega-rail">
<?php foreach ( $groups as $i => $group ) : ?>
<button data-group="<?php echo (int) $i; ?>"><?php echo wp_kses( Icons::get( $group['icon'] ), \JaamStore\UI\Icons::allowed() ), esc_html( $group['title'] ), wp_kses( Icons::get( 'chevron-left', 16 ), \JaamStore\UI\Icons::allowed() ); ?></button>
<?php endforeach; ?>
<a href="<?php echo esc_url( Nav::route( 'categories' ) ); ?>"><?php esc_html_e( 'همه دسته‌بندی‌ها', 'jaamstore' ); ?></a></div>
<?php foreach ( $groups as $group ) : ?>
<section class="mega-content" hidden><div class="mega-heading">
<a href="<?php echo esc_url( $group['url'] ); ?>"><?php esc_html_e( 'مشاهده همه', 'jaamstore' ); ?> <?php echo esc_html( $group['title'] ), wp_kses( Icons::get( 'chevron-left' ), \JaamStore\UI\Icons::allowed() ); ?></a>
<button aria-label="<?php esc_attr_e( 'بستن', 'jaamstore' ); ?>"><?php echo wp_kses( Icons::get( 'x' ), \JaamStore\UI\Icons::allowed() ); ?></button></div>
<div class="mega-groups">
	<?php
	get_template_part( 'template-parts/navigation/columns', null, $group );
	$image = StudioPresets::url( $group['image'] ); if ( $image && $group['promo'] ) :
		?>
<a class="menu-promo <?php echo esc_attr( $group['style'] ); ?>" href="<?php echo esc_url( \JaamStore\Meta::populated( $group['target'] ) ?? $group['url'] ); ?>"><span><?php echo esc_html( $group['badge'] ); ?></span><b><?php echo esc_html( $group['promo'] ); ?></b><img loading="lazy" src="<?php echo esc_url( $image ); ?>" alt=""><span><?php esc_html_e( 'مشاهده', 'jaamstore' ); ?><?php echo wp_kses( Icons::get( 'arrow-left' ), \JaamStore\UI\Icons::allowed() ); ?></span></a>
	<?php endif; ?></div></section>
<?php endforeach; ?></div></div></nav>
