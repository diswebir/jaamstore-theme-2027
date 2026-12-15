<!doctype html>
<html <?php language_attributes(); ?><?php if (!is_rtl()) { echo ' dir="rtl"'; } ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body id="jaam-top" <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip-link" href="#main"><?php esc_html_e('پرش به محتوا','jaamstore'); ?></a>
<header class="site-header"><div class="wrap masthead">
<?php get_template_part('template-parts/ui/brand'); ?>
<?php wp_nav_menu(['theme_location' => 'desktop_bar', 'fallback_cb' => false]); ?>
</div></header>
