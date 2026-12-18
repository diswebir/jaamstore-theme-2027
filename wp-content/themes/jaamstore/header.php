<?php
use JaamStore\UI\Icons;
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a href="#jaam-content" class="skip">پرش به محتوای اصلی</a>
<div class="mega-shade" data-mega-shade hidden aria-hidden="true"></div>
<header class="site-header">
    <div class="wrap masthead">
        <button class="icon-button mobile-menu-button" type="button" data-drawer-open aria-label="باز کردن منو">
            <?php echo Icons::get('menu', 25); ?>
        </button>
        <?php get_template_part('template-parts/navigation/brand'); ?>
        <?php get_template_part('template-parts/navigation/search-bar'); ?>
        <div class="header-actions">
            <a class="account-link" href="<?php echo esc_url(jaam_page_url('my_account')); ?>">
                <?php echo Icons::get('user-round', 21); ?>
                حساب کاربری
            </a>
            <span class="action-divider"></span>
            <a class="counter-link" href="<?php echo esc_url(jaam_page_url('wishlist')); ?>" aria-label="علاقه‌مندی‌ها" title="علاقه‌مندی‌ها">
                <?php echo Icons::get('heart', 24); ?>
                <i data-count="favorites" hidden>۰</i>
            </a>
            <a class="counter-link" href="<?php echo esc_url(jaam_page_url('cart')); ?>" aria-label="سبد خرید" title="سبد خرید">
                <?php echo Icons::get('shopping-cart', 24); ?>
                <i data-count="cart">۰</i>
            </a>
        </div>
    </div>
    <?php get_template_part('template-parts/navigation/desktop-megamenu'); ?>
</header>
<?php get_template_part('template-parts/navigation/mobile-drawer'); ?>
<?php get_template_part('template-parts/navigation/mobile-bottom'); ?>
<div id="jaam-content" tabindex="-1">
