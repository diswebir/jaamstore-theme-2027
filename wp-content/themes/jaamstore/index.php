<?php
get_header();
$title = match (true) {
    is_404() => 'صفحه پیدا نشد',
    is_search() => 'نتایج جستجو برای «' . get_search_query(false) . '»',
    is_archive() => wp_strip_all_tags(get_the_archive_title()),
    is_singular() => get_the_title(),
    is_home() && !is_front_page() => get_the_title(get_queried_object_id()),
    default => get_bloginfo('name'),
};
?>
<main class="wrap inner-page">
    <?php
    if (!is_front_page()) get_template_part('template-parts/ui/crumbs', null, ['title' => $title]);
    get_template_part('template-parts/ui/page-head', null, ['title' => $title]);
    if (!have_posts()) {
        $shop = jaam_page_url('shop');
        get_template_part('template-parts/ui/empty-state', null, [
            'title' => is_404() ? 'این نشانی در دسترس نیست' : 'نتیجه‌ای یافت نشد',
            'description' => is_search() ? 'عبارت کوتاه‌تری را جستجو کنید.' : '',
            'url' => $shop ?: (is_front_page() ? '' : home_url('/')),
            'label' => $shop ? 'رفتن به فروشگاه' : 'بازگشت به خانه',
        ]);
    }
    while (have_posts()): the_post(); ?>
        <article <?php post_class('jaam-rich'); ?>>
            <?php if (is_singular()): ?>
                <?php
                $template = get_page_template_slug();
                if (str_starts_with((string) $template, 'page-templates/template-') && trim(get_the_content()) === '' && !post_password_required()) {
                    $shortcode = [
                        'page-templates/template-cart.php' => 'woocommerce_cart',
                        'page-templates/template-checkout.php' => 'woocommerce_checkout',
                        'page-templates/template-account.php' => 'woocommerce_my_account',
                        'page-templates/template-tracing.php' => 'woocommerce_order_tracking',
                    ][$template] ?? '';
                    if ($shortcode && shortcode_exists($shortcode)) {
                        echo do_shortcode('[' . $shortcode . ']');
                    } else {
                        get_template_part('template-parts/ui/empty-state', null, [
                            'title' => 'هنوز محتوایی برای این بخش ثبت نشده است.',
                            'url' => home_url('/'), 'label' => 'بازگشت به خانه',
                        ]);
                    }
                } else {
                    the_content();
                    wp_link_pages();
                }
                ?>
            <?php else: ?>
                <h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
                <?php the_excerpt(); ?>
            <?php endif; ?>
        </article>
    <?php endwhile; ?>
    <?php the_posts_navigation(); ?>
</main>
<?php get_footer(); ?>
