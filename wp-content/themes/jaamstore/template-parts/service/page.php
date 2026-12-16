<?php
use JaamStore\Navigation\MegaMenuResolver as Nav;
use JaamStore\UI\Icons;
get_header(); ?>
<main class="wrap inner-page service-page" id="main">
    <?php while (have_posts()) : the_post();
    get_template_part('template-parts/ui/crumbs'); ?>
    <div class="service-layout">
        <aside class="service-navigation">
            <h2>خدمات مشتریان</h2>
            <?php foreach(['tracing'=>'پیگیری سفارش','faq'=>'سوالات متداول','terms'=>'قوانین و مقررات','licenses'=>'مجوزهای فروشگاه','contact'=>'ارتباط با ما'] as $key=>$label): ?>
            <a href="<?php echo esc_url(Nav::route($key)); ?>" <?php if($args['service']===$key)echo 'aria-current="page"'; ?>><?php echo esc_html($label),Icons::get('chevron-left',16); ?></a>
            <?php endforeach; ?>
        </aside>
        <div class="service-main">
            <?php get_template_part('template-parts/ui/page-head');
            if(post_password_required())echo get_the_password_form();
            else {
                get_template_part('template-parts/service/'.$args['service']);
                if(in_array($args['service'],['contact','licenses'],true)): ?>
                    <div class="jaam-entry"><?php the_content(); ?></div>
                <?php endif;
            }
            $contact=jaam_settings('contact');
            $number=$contact['mobile'] ?: $contact['phone']; ?>
            <a class="contact-line" href="<?php echo esc_url($args['service']==='contact' && $number?'tel:'.$number:Nav::route('contact')); ?>">
                <?php echo Icons::get('headset'); ?><span>نیاز به راهنمایی دارید؟ ارتباط با پشتیبانی</span><?php echo Icons::get('chevron-left'); ?>
            </a>
        </div>
    </div>
    <?php endwhile; ?>
</main>
<?php get_footer(); ?>
