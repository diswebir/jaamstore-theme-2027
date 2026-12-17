<?php
use JaamStore\Navigation\MegaMenuResolver as Nav;
use JaamStore\UI\Icons;
get_header(); ?>
<main class="wrap inner-page service-page" id="main">
    <?php while (have_posts()) : the_post();
    get_template_part('template-parts/ui/crumbs'); ?>
    <div class="service-layout">
        <aside class="service-navigation">
            <h2><?php esc_html_e( 'خدمات مشتریان', 'jaamstore' ); ?></h2>
            <?php foreach(['tracing'=>esc_html__( 'پیگیری سفارش', 'jaamstore' ),'faq'=>esc_html__( 'سوالات متداول', 'jaamstore' ),'terms'=>esc_html__( 'قوانین و مقررات', 'jaamstore' ),'licenses'=>esc_html__( 'مجوزهای فروشگاه', 'jaamstore' ),'contact'=>esc_html__( 'ارتباط با ما', 'jaamstore' )] as $key=>$label): ?>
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
                <?php echo Icons::get('headset'); ?><span><?php esc_html_e( 'نیاز به راهنمایی دارید؟ ارتباط با پشتیبانی', 'jaamstore' ); ?></span><?php echo Icons::get('chevron-left'); ?>
            </a>
        </div>
    </div>
    <?php endwhile; ?>
</main>
<?php get_footer(); ?>
