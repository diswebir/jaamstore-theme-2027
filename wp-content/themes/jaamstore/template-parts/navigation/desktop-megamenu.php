<?php
use JaamStore\Navigation\{MegaMenuResolver as Nav, Shell};
use JaamStore\UI\Icons;
use JaamStore\Admin\ThemeOptions\StudioPresets;
$groups = $args['groups'];
?>
<nav class="desktop-nav" aria-label="<?php esc_attr_e( 'منوی اصلی', 'jaamstore' ); ?>"><div class="wrap nav-inner"><div class="nav-row">
<?php if ( $groups ) : ?>
<button class="nav-choice category-trigger" data-group="0" aria-controls="mega-menu" aria-expanded="false"><?php echo wp_kses( Icons::get( 'menu' ), \JaamStore\UI\Icons::allowed() ); ?><?php esc_html_e( 'دسته‌بندی کالاها', 'jaamstore' ); ?><?php echo wp_kses( Icons::get( 'chevron-down', 16 ), \JaamStore\UI\Icons::allowed() ); ?></button>
	<?php
else :
	?>
	<a href="<?php echo esc_url( Nav::route( 'categories' ) ); ?>"><?php esc_html_e( 'دسته‌بندی کالاها', 'jaamstore' ); ?></a>
	<?php
endif;
Shell::desktop_items( $groups );
?>
</div><?php Shell::support(); ?></div>
<div class="wrap mega-container" hidden><div class="mega-menu" id="mega-menu">
<div class="mega-rail">
<?php foreach ( $groups as $i => $group ) : ?>
<button data-group="<?php echo (int) $i; ?>"><?php echo wp_kses( Icons::get( $group['icon'] ), \JaamStore\UI\Icons::allowed() ), esc_html( $group['title'] ), wp_kses( Icons::get( 'chevron-left', 16 ), \JaamStore\UI\Icons::allowed() ); ?></button>
<?php endforeach; ?>
<a class="mega-rail-price" href="<?php echo esc_url( Nav::route( 'daily-price' ) ); ?>"><span class="mega-rail-price-ico"><?php echo wp_kses( Icons::get( 'list', 14 ), \JaamStore\UI\Icons::allowed() ); ?></span><strong><?php esc_html_e( 'لیست قیمت روز', 'jaamstore' ); ?></strong><?php echo wp_kses( Icons::get( 'chevron-left', 15 ), \JaamStore\UI\Icons::allowed() ); ?></a></div>
<?php foreach ( $groups as $group ) : ?>
<section class="mega-content" hidden><div class="mega-heading">
<a href="<?php echo esc_url( $group['url'] ); ?>"><?php echo esc_html( \JaamStore\Meta::populated( $group['heading'] ?? '' ) ?? ( __( 'مشاهده همه', 'jaamstore' ) . ' ' . $group['title'] ) ), wp_kses( Icons::get( 'chevron-left' ), \JaamStore\UI\Icons::allowed() ); ?></a>
<button aria-label="<?php esc_attr_e( 'بستن', 'jaamstore' ); ?>"><?php echo wp_kses( Icons::get( 'x' ), \JaamStore\UI\Icons::allowed() ); ?></button></div>
<div class="mega-groups">
	<?php
	get_template_part( 'template-parts/navigation/columns', null, $group );
	$image = StudioPresets::url( $group['image'] ); if ( $image && $group['promo'] ) :
		?>
<a class="menu-promo <?php echo esc_attr( $group['style'] ); ?>" href="<?php echo esc_url( \JaamStore\Meta::populated( $group['target'] ) ?? $group['url'] ); ?>"><span><?php echo esc_html( $group['badge'] ); ?></span><b><?php echo esc_html( $group['promo'] ); ?></b><img loading="lazy" src="<?php echo esc_url( $image ); ?>" alt=""><span><?php echo esc_html( \JaamStore\Meta::populated( $group['promo_cta'] ?? '' ) ?? __( 'مشاهده', 'jaamstore' ) ); ?><?php echo wp_kses( Icons::get( 'arrow-left' ), \JaamStore\UI\Icons::allowed() ); ?></span></a>
	<?php endif; ?></div></section>
<?php endforeach; ?></div></div></nav>
