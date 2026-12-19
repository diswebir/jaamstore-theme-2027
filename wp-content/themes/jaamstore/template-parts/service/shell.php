<?php
use JaamStore\UI\Icons;
// Shared two-column shell for the four customer-service pages: right sidebar
// with the sibling links, main column from the closure, call-to-action at the
// end (the contact page itself never advertises itself).
// $args: role (faq|terms|licenses|contact), content (Closure).
$role = (string) $args['role'];
$titles = [
    'faq' => 'سوالات متداول',
    'terms' => 'قوانین و مقررات',
    'licenses' => 'مجوزهای فروشگاه',
    'contact' => 'ارتباط با ما',
];
$title = $titles[$role] ?? 'خدمات مشتریان';
?>
<div class="wrap inner-page service-page">
    <?php get_template_part('template-parts/ui/crumbs', null, ['items' => [$title]]); ?>
    <?php get_template_part('template-parts/ui/page-head', null, ['title' => $title]); ?>
    <div class="service-layout">
        <aside class="service-navigation">
            <h2>خدمات مشتریان</h2>
            <?php foreach ($titles as $key => $label): ?>
                <a href="<?php echo esc_url(jaam_page_url($key)); ?>"<?php echo $key === $role ? ' aria-current="page"' : ''; ?>>
                    <?php echo esc_html($label), Icons::get('chevron-left', 16); ?>
                </a>
            <?php endforeach; ?>
        </aside>
        <div class="service-main">
            <?php ($args['content'])(); ?>
            <?php if ($role !== 'contact'): ?>
                <a class="contact-line" href="<?php echo esc_url(jaam_page_url('contact')); ?>">
                    <?php echo Icons::get('headset', 24); ?>
                    <div>
                        <strong>نیاز به راهنمایی دارید؟</strong>
                        <p>با کارشناسان جم استور در ارتباط باشید.</p>
                    </div>
                    <?php echo Icons::get('arrow-left', 20); ?>
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>
