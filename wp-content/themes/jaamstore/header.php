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
<header class="site-header">
    <div class="wrap jaam-brand-row">
        <a class="brand" href="<?php echo esc_url(home_url('/')); ?>">
            <?php echo JaamStore\UI\Icons::get('brand', 52); ?>
            <strong><?php echo esc_html(JaamStore\Bootstrap::settings('identity')['name'] ?: get_bloginfo('name')); ?></strong>
        </a>
        <div class="header-actions">
            <a class="counter-link" href="<?php echo esc_url(jaam_page_url('wishlist')); ?>" aria-label="لیست علاقه‌مندی‌ها">
                <?php echo JaamStore\UI\Icons::get('heart', 22); ?>
                <i data-count="favorites" hidden>0</i>
            </a>
            <a class="counter-link" href="<?php echo esc_url(jaam_page_url('cart')); ?>" aria-label="سبد خرید">
                <?php echo JaamStore\UI\Icons::get('shopping-cart', 22); ?>
                <i data-count="cart" hidden>0</i>
            </a>
        </div>
    </div>
</header>
<div id="jaam-content" tabindex="-1">
