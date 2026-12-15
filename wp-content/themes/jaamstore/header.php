<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="brand" href="<?php echo esc_url(home_url('/')); ?>">
    <?php echo JaamStore\UI\Icons::get('brand', 52); ?>
    <?php echo esc_html(JaamStore\Bootstrap::settings('identity')['name']); ?>
</a>
