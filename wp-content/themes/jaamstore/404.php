<?php
// The reference not-found: cream symbol box and one yellow way back home.
get_header();
?>
<main class="wrap inner-page">
    <?php get_template_part('template-parts/ui/empty-state', null, [
        'icon' => 'search-x',
        'title' => 'صفحه پیدا نشد',
        'description' => 'این نشانی معتبر نیست یا محتوای آن جابه‌جا شده است.',
        'url' => home_url('/'),
        'label' => 'بازگشت به خانه',
    ]); ?>
</main>
<?php get_footer(); ?>
